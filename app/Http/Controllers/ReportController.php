<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SupplierDelivery;
use App\Services\InventoryReportXlsxExporter;
use App\Services\SupplierDeliveryPendingSummary;
use App\Services\WorkspaceAlerts;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        // Default to the most recent 30 calendar days, including today.
        $request->merge([
            'from' => $request->query('from') ?: now()->subDays(29)->toDateString(),
            'to' => $request->query('to') ?: now()->toDateString(),
        ]);

        $filters = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $periodDays = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;

        $inventorySummary = Product::query()
            ->selectRaw(
                'COUNT(*) AS total_products,
                COALESCE(SUM(stock), 0) AS total_units,
                COALESCE(SUM(CASE WHEN stock <= minimum_stock THEN 1 ELSE 0 END), 0) AS low_stock_count,
                COALESCE(SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END), 0) AS empty_stock_count,
                COALESCE(SUM(stock * buy_price), 0) AS inventory_cost,
                COALESCE(SUM(stock * sale_price), 0) AS potential_sales_value,
                COALESCE(SUM(CASE WHEN minimum_stock > stock THEN minimum_stock - stock ELSE 0 END), 0) AS replenishment_units,
                COALESCE(SUM(CASE WHEN minimum_stock > stock THEN (minimum_stock - stock) * buy_price ELSE 0 END), 0) AS replenishment_cost'
            )
            ->first();

        $lowStockCount = (int) $inventorySummary->low_stock_count;

        $categories = Product::query()
            ->selectRaw(
                'category,
                COUNT(*) AS product_count,
                COALESCE(SUM(stock), 0) AS units,
                COALESCE(SUM(stock * buy_price), 0) AS inventory_cost,
                COALESCE(SUM(stock * sale_price), 0) AS potential_sales_value,
                ROUND(AVG(sale_price), 2) AS average_price'
            )
            ->groupBy('category')
            ->orderBy('category')
            ->get();

        // A stock update may have removed the last page since the user opened it.
        $perPage = 20;
        $lastPage = max(1, (int) ceil($lowStockCount / $perPage));
        $page = max(1, min($request->integer('replenishment_page', 1), $lastPage));
        $replenishment = Product::query()
            ->with('supplier:id,name')
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->select([
                'id',
                'sku',
                'name',
                'category',
                'supplier_id',
                'stock',
                'minimum_stock',
                'buy_price',
            ])
            ->selectRaw('CASE WHEN minimum_stock > stock THEN minimum_stock - stock ELSE 0 END AS suggested_quantity')
            ->selectRaw('CASE WHEN minimum_stock > stock THEN (minimum_stock - stock) * buy_price ELSE 0 END AS estimated_cost')
            ->orderByRaw('(minimum_stock - stock) DESC')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'replenishment_page', $page, total: $lowStockCount)
            ->withQueryString()
            ->fragment('reposicion');

        // Aggregate movements once for the selected interval. The left join keeps
        // products with zero movements visible in the low-rotation ranking.
        $periodMovements = InventoryMovement::query()
            ->select('product_id')
            ->selectRaw("SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END) AS entries")
            ->selectRaw("SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END) AS exits")
            // Window totals reuse the same grouped scan for the report KPIs.
            ->selectRaw("SUM(SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END)) OVER () AS total_entries")
            ->selectRaw("SUM(SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END)) OVER () AS total_exits")
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('product_id');

        $rotation = Product::query()
            ->leftJoinSub($periodMovements, 'period_movements', function ($join): void {
                $join->on('products.id', '=', 'period_movements.product_id');
            })
            ->select([
                'products.id',
                'products.sku',
                'products.name',
                'products.category',
                'products.stock',
                'products.minimum_stock',
            ])
            ->selectRaw('COALESCE(period_movements.entries, 0) AS entries')
            ->selectRaw('COALESCE(period_movements.exits, 0) AS exits')
            ->selectRaw(
                'CASE WHEN COALESCE(period_movements.exits, 0) > 0 THEN ROUND((products.stock * ? * 1.0) / period_movements.exits, 1) ELSE NULL END AS estimated_coverage_days',
                [$periodDays]
            )
            // The first product in the rotation may have no movements. MAX()
            // preserves the period totals across all joined products.
            ->selectRaw('COALESCE(MAX(period_movements.total_entries) OVER (), 0) AS total_entries')
            ->selectRaw('COALESCE(MAX(period_movements.total_exits) OVER (), 0) AS total_exits')
            ->orderBy('exits')
            ->orderBy('products.name')
            ->limit(20)
            ->get();

        $firstRotationProduct = $rotation->first();
        $movementTotals = (object) [
            'entries' => (int) ($firstRotationProduct?->total_entries ?? 0),
            'exits' => (int) ($firstRotationProduct?->total_exits ?? 0),
        ];

        // Aggregate receipt totals and supplier performance in one scan.
        // Window functions preserve the period-wide totals before the top-ten limit.
        $purchaseSuppliers = DB::table('purchase_order_receipts as receipts')
            ->join('purchase_order_receipt_items as receipt_items', 'receipt_items.purchase_order_receipt_id', '=', 'receipts.id')
            ->join('purchase_orders as orders', 'orders.id', '=', 'receipts.purchase_order_id')
            ->join('suppliers', 'suppliers.id', '=', 'orders.supplier_id')
            ->whereBetween('receipts.received_at', [$from, $to])
            ->select('suppliers.id as supplier_id', 'suppliers.name')
            ->selectRaw(
                'COUNT(DISTINCT receipts.id) AS receipt_count,
                COALESCE(SUM(receipt_items.quantity), 0) AS received_units,
                COALESCE(SUM(receipt_items.quantity * receipt_items.unit_cost), 0) AS received_value,
                MAX(receipts.received_at) AS last_received_at,
                SUM(COUNT(DISTINCT receipts.id)) OVER () AS total_receipt_count,
                SUM(COALESCE(SUM(receipt_items.quantity), 0)) OVER () AS total_received_units,
                SUM(COALESCE(SUM(receipt_items.quantity * receipt_items.unit_cost), 0)) OVER () AS total_received_value'
            )
            ->groupBy('suppliers.id', 'suppliers.name')
            ->orderByDesc('received_value')
            ->orderBy('suppliers.name')
            ->limit(10)
            ->get();

        $firstPurchaseSupplier = $purchaseSuppliers->first();
        $purchaseReceiptSummary = (object) [
            'receipt_count' => (int) ($firstPurchaseSupplier?->total_receipt_count ?? 0),
            'received_units' => (int) ($firstPurchaseSupplier?->total_received_units ?? 0),
            'received_value' => (float) ($firstPurchaseSupplier?->total_received_value ?? 0),
        ];

        $purchaseOrdersCreated = PurchaseOrder::query()
            ->whereBetween('created_at', [$from, $to])
            ->count();

        // Open commitments are a current snapshot, intentionally independent
        // of the selected date range.
        $pendingByOrder = DB::table('purchase_orders as orders')
            ->join('purchase_order_items as order_items', 'order_items.purchase_order_id', '=', 'orders.id')
            ->join('suppliers', 'suppliers.id', '=', 'orders.supplier_id')
            ->whereNull('orders.cancelled_at')
            ->whereColumn('order_items.quantity_received', '<', 'order_items.quantity')
            ->select([
                'orders.id',
                'orders.reference',
                'orders.status',
                'orders.created_at',
                'suppliers.name as supplier_name',
            ])
            ->selectRaw(
                'COALESCE(SUM(order_items.quantity - order_items.quantity_received), 0) AS pending_units,
                COALESCE(SUM((order_items.quantity - order_items.quantity_received) * order_items.unit_cost), 0) AS pending_value'
            )
            ->groupBy('orders.id', 'orders.reference', 'orders.status', 'orders.created_at', 'suppliers.name');

        // Count orders, not lines, before limiting the table to the ten oldest.
        $pendingPurchaseOrders = DB::query()
            ->fromSub($pendingByOrder, 'pending')
            ->select('pending.*')
            ->selectRaw(
                'COUNT(*) OVER () AS total_order_count,
                SUM(pending_units) OVER () AS total_pending_units,
                SUM(pending_value) OVER () AS total_pending_value'
            )
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(10)
            ->get();
        $pendingPurchaseSummary = $pendingPurchaseOrders->first();

        $canReviewSupplierDeliveries = session('inventory_role') === 'admin'
            || (bool) session('admin_authenticated');

        $supplierDeliveryEvents = (object) [
            'submitted_lines' => 0,
            'approval_decisions' => 0,
            'approved_units' => 0,
            'returned_lines' => 0,
            'closed_missing_units' => 0,
            'approved_product_proposals' => 0,
        ];
        $supplierDeliveriesSubmitted = 0;
        $pendingSupplierSummary = (object) [
            'pending_delivery_count' => 0,
            'pending_line_count' => 0,
            'pending_proposal_count' => 0,
            'units_awaiting_approval' => 0,
            'returned_line_count' => 0,
        ];
        $supplierDeliveryPerformance = collect();
        $pendingSupplierDeliveries = collect();

        if ($canReviewSupplierDeliveries) {
            // Supplier delivery activity follows the event timestamp, so approvals,
            // returns and shortage closures are attributed to the period in which
            // the administrator actually recorded each decision.
            $supplierDeliveryEvents = DB::table('supplier_delivery_events')
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw(
                    "SUM(CASE WHEN action IN ('submitted', 'resubmitted') THEN 1 ELSE 0 END) AS submitted_lines,
                    SUM(CASE WHEN action = 'quantity_approved' THEN 1 ELSE 0 END) AS approval_decisions,
                    COALESCE(SUM(CASE WHEN action = 'quantity_approved' THEN quantity ELSE 0 END), 0) AS approved_units,
                    SUM(CASE WHEN action = 'returned_for_correction' THEN 1 ELSE 0 END) AS returned_lines,
                    COALESCE(SUM(CASE WHEN action = 'shortage_closed' THEN quantity ELSE 0 END), 0) AS closed_missing_units,
                    SUM(CASE WHEN action = 'product_proposal_approved' THEN 1 ELSE 0 END) AS approved_product_proposals"
                )
                ->first();

            $supplierDeliveriesSubmitted = DB::table('supplier_deliveries')
                ->whereBetween('submitted_at', [$from, $to])
                ->count();

            $pendingSupplierSummary = app(SupplierDeliveryPendingSummary::class)->build();

            $supplierDeliveryPerformance = DB::table('supplier_delivery_events as events')
                ->join('supplier_deliveries as deliveries', 'deliveries.id', '=', 'events.supplier_delivery_id')
                ->join('suppliers', 'suppliers.id', '=', 'deliveries.supplier_id')
                ->where('events.action', 'quantity_approved')
                ->whereBetween('events.created_at', [$from, $to])
                ->select('suppliers.id as supplier_id', 'suppliers.name')
                ->selectRaw(
                    'COUNT(*) AS approval_decisions,
                    COALESCE(SUM(events.quantity), 0) AS approved_units,
                    MAX(events.created_at) AS last_approval_at'
                )
                ->groupBy('suppliers.id', 'suppliers.name')
                ->orderByDesc('approved_units')
                ->orderBy('suppliers.name')
                ->limit(10)
                ->get();

            $pendingSupplierDeliveries = SupplierDelivery::query()
                ->whereIn('status', ['pending', 'partially_approved', 'returned'])
                ->with('supplier:id,name')
                ->withCount([
                    'items as pending_items_count' => fn ($query) => $query->whereIn('status', ['pending', 'partially_approved']),
                    'items as returned_items_count' => fn ($query) => $query->where('status', 'returned'),
                ])
                ->latest('submitted_at')
                ->limit(10)
                ->get();

        }

        return view('reports.index', [
            'company' => DB::table('workspace_settings')->find(1),
            'initialAlerts' => WorkspaceAlerts::fromCounts(
                $lowStockCount,
                (int) $inventorySummary->empty_stock_count,
                (int) $pendingSupplierSummary->pending_delivery_count,
            ),
            'categories' => $categories,
            'replenishment' => $replenishment,
            'replenishmentProductCount' => $lowStockCount,
            'replenishmentUnits' => (int) $inventorySummary->replenishment_units,
            'replenishmentCost' => (float) $inventorySummary->replenishment_cost,
            'rotation' => $rotation,
            'totalProducts' => (int) $inventorySummary->total_products,
            'totalUnits' => (int) $inventorySummary->total_units,
            'lowStockCount' => $lowStockCount,
            'inventoryCost' => (float) $inventorySummary->inventory_cost,
            'potentialSalesValue' => (float) $inventorySummary->potential_sales_value,
            'totalEntries' => (int) $movementTotals->entries,
            'totalExits' => (int) $movementTotals->exits,
            'purchaseReceiptCount' => (int) $purchaseReceiptSummary->receipt_count,
            'purchaseReceivedUnits' => (int) $purchaseReceiptSummary->received_units,
            'purchaseReceivedValue' => (float) $purchaseReceiptSummary->received_value,
            'purchaseOrdersCreated' => $purchaseOrdersCreated,
            'pendingPurchaseOrderCount' => (int) ($pendingPurchaseSummary?->total_order_count ?? 0),
            'pendingPurchaseUnits' => (int) ($pendingPurchaseSummary?->total_pending_units ?? 0),
            'pendingPurchaseValue' => (float) ($pendingPurchaseSummary?->total_pending_value ?? 0),
            'purchaseSuppliers' => $purchaseSuppliers,
            'pendingPurchaseOrders' => $pendingPurchaseOrders,
            'canReviewSupplierDeliveries' => $canReviewSupplierDeliveries,
            'supplierDeliveriesSubmitted' => $supplierDeliveriesSubmitted,
            'supplierLinesSubmitted' => (int) $supplierDeliveryEvents->submitted_lines,
            'supplierApprovalDecisions' => (int) $supplierDeliveryEvents->approval_decisions,
            'supplierApprovedUnits' => (int) $supplierDeliveryEvents->approved_units,
            'supplierReturnedLines' => (int) $supplierDeliveryEvents->returned_lines,
            'supplierClosedMissingUnits' => (int) $supplierDeliveryEvents->closed_missing_units,
            'supplierApprovedProductProposals' => (int) $supplierDeliveryEvents->approved_product_proposals,
            'pendingSupplierDeliveryCount' => (int) $pendingSupplierSummary->pending_delivery_count,
            'pendingSupplierLineCount' => (int) $pendingSupplierSummary->pending_line_count,
            'pendingSupplierProposalCount' => (int) $pendingSupplierSummary->pending_proposal_count,
            'supplierUnitsAwaitingApproval' => (int) $pendingSupplierSummary->units_awaiting_approval,
            'returnedSupplierLineCount' => (int) $pendingSupplierSummary->returned_line_count,
            'supplierDeliveryPerformance' => $supplierDeliveryPerformance,
            'pendingSupplierDeliveries' => $pendingSupplierDeliveries,
            'fromDate' => $from->toDateString(),
            'toDate' => $to->toDateString(),
        ]);
    }

    /**
     * Download the formatted inventory workbook.
     */
    public function excel(InventoryReportXlsxExporter $exporter): Response
    {
        $products = Product::with('supplier:id,name')
            ->orderBy('category')
            ->orderBy('name')
            ->get(['sku', 'name', 'category', 'supplier_id', 'stock', 'minimum_stock', 'buy_price', 'sale_price']);

        $xlsx = $exporter->build($products, DB::table('workspace_settings')->where('id', 1)->value('company'));

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="inventario-wm.xlsx"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
