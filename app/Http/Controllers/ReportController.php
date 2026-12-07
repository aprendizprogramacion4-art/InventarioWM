<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SupplierDelivery;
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

        $inventorySummary = Product::query()
            ->selectRaw(
                'COUNT(*) AS total_products,
                COALESCE(SUM(stock), 0) AS total_units,
                COALESCE(SUM(CASE WHEN stock <= minimum_stock THEN 1 ELSE 0 END), 0) AS low_stock_count,
                COALESCE(SUM(stock * buy_price), 0) AS inventory_cost,
                COALESCE(SUM(stock * sale_price), 0) AS potential_sales_value'
            )
            ->first();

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

        // Suggest only the exact number of units needed to recover the configured
        // minimum stock. This is an informational estimate, not a purchase order.
        $replenishmentSummary = Product::query()
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->selectRaw(
                'COUNT(*) AS product_count,
                COALESCE(SUM(CASE WHEN minimum_stock > stock THEN minimum_stock - stock ELSE 0 END), 0) AS suggested_units,
                COALESCE(SUM(CASE WHEN minimum_stock > stock THEN (minimum_stock - stock) * buy_price ELSE 0 END), 0) AS estimated_cost'
            )
            ->first();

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
            ->paginate(20, ['*'], 'replenishment_page')
            ->withQueryString();

        // Aggregate movements once for the selected interval. The left join keeps
        // products with zero movements visible in the low-rotation ranking.
        $periodMovements = InventoryMovement::query()
            ->select('product_id')
            ->selectRaw("SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END) AS entries")
            ->selectRaw("SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END) AS exits")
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
            ->orderBy('exits')
            ->orderBy('products.name')
            ->limit(20)
            ->get();

        $movementTotals = InventoryMovement::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END), 0) AS entries,
                COALESCE(SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END), 0) AS exits"
            )
            ->first();

        // Purchase receipts are reported by the date the goods actually
        // arrived, not by the date the purchase order was originally created.
        $purchaseReceiptSummary = DB::table('purchase_order_receipts as receipts')
            ->join('purchase_order_receipt_items as receipt_items', 'receipt_items.purchase_order_receipt_id', '=', 'receipts.id')
            ->join('purchase_orders as orders', 'orders.id', '=', 'receipts.purchase_order_id')
            ->whereBetween('receipts.received_at', [$from, $to])
            ->selectRaw(
                'COUNT(DISTINCT receipts.id) AS receipt_count,
                COALESCE(SUM(receipt_items.quantity), 0) AS received_units,
                COALESCE(SUM(receipt_items.quantity * receipt_items.unit_cost), 0) AS received_value'
            )
            ->first();

        $purchaseOrdersCreated = PurchaseOrder::query()
            ->whereBetween('created_at', [$from, $to])
            ->count();

        // Open commitments are a current snapshot, intentionally independent
        // of the selected date range.
        $pendingPurchaseSummary = DB::table('purchase_order_items as order_items')
            ->join('purchase_orders as orders', 'orders.id', '=', 'order_items.purchase_order_id')
            ->whereColumn('order_items.quantity_received', '<', 'order_items.quantity')
            ->selectRaw(
                'COUNT(DISTINCT orders.id) AS order_count,
                COALESCE(SUM(order_items.quantity - order_items.quantity_received), 0) AS pending_units,
                COALESCE(SUM((order_items.quantity - order_items.quantity_received) * order_items.unit_cost), 0) AS pending_value'
            )
            ->first();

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
                MAX(receipts.received_at) AS last_received_at'
            )
            ->groupBy('suppliers.id', 'suppliers.name')
            ->orderByDesc('received_value')
            ->orderBy('suppliers.name')
            ->limit(10)
            ->get();

        $pendingPurchaseOrders = DB::table('purchase_orders as orders')
            ->join('purchase_order_items as order_items', 'order_items.purchase_order_id', '=', 'orders.id')
            ->join('suppliers', 'suppliers.id', '=', 'orders.supplier_id')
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
            ->groupBy('orders.id', 'orders.reference', 'orders.status', 'orders.created_at', 'suppliers.name')
            ->orderBy('orders.created_at')
            ->orderBy('orders.id')
            ->limit(10)
            ->get();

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
        ];
        $returnedSupplierLineCount = 0;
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
    
            $pendingSupplierSummary = DB::table('supplier_delivery_items as items')
                ->join('supplier_deliveries as deliveries', 'deliveries.id', '=', 'items.supplier_delivery_id')
                ->whereIn('items.status', ['pending', 'partially_approved'])
                ->selectRaw(
                    "COUNT(*) AS pending_line_count,
                    COUNT(DISTINCT deliveries.id) AS pending_delivery_count,
                    COALESCE(SUM(CASE WHEN items.product_id IS NULL AND items.proposal_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_proposal_count,
                    COALESCE(SUM(
                        CASE WHEN items.product_id IS NOT NULL THEN
                            CASE WHEN items.quantity_delivered - items.quantity_approved - items.quantity_closed_missing
                                - COALESCE((
                                    SELECT SUM(complements.quantity_delivered)
                                    FROM supplier_delivery_items AS complements
                                    WHERE complements.complements_item_id = items.id
                                        AND complements.status <> 'returned'
                                ), 0) > 0
                            THEN items.quantity_delivered - items.quantity_approved - items.quantity_closed_missing
                                - COALESCE((
                                    SELECT SUM(complements.quantity_delivered)
                                    FROM supplier_delivery_items AS complements
                                    WHERE complements.complements_item_id = items.id
                                        AND complements.status <> 'returned'
                                ), 0)
                            ELSE 0 END
                        ELSE 0 END
                    ), 0) AS units_awaiting_approval"
                )
                ->first();
    
            $returnedSupplierLineCount = DB::table('supplier_delivery_items')
                ->where('status', 'returned')
                ->count();
    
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
            'categories' => $categories,
            'replenishment' => $replenishment,
            'replenishmentProductCount' => (int) $replenishmentSummary->product_count,
            'replenishmentUnits' => (int) $replenishmentSummary->suggested_units,
            'replenishmentCost' => (float) $replenishmentSummary->estimated_cost,
            'rotation' => $rotation,
            'totalProducts' => (int) $inventorySummary->total_products,
            'totalUnits' => (int) $inventorySummary->total_units,
            'lowStockCount' => (int) $inventorySummary->low_stock_count,
            'inventoryCost' => (float) $inventorySummary->inventory_cost,
            'potentialSalesValue' => (float) $inventorySummary->potential_sales_value,
            'totalEntries' => (int) $movementTotals->entries,
            'totalExits' => (int) $movementTotals->exits,
            'purchaseReceiptCount' => (int) $purchaseReceiptSummary->receipt_count,
            'purchaseReceivedUnits' => (int) $purchaseReceiptSummary->received_units,
            'purchaseReceivedValue' => (float) $purchaseReceiptSummary->received_value,
            'purchaseOrdersCreated' => $purchaseOrdersCreated,
            'pendingPurchaseOrderCount' => (int) $pendingPurchaseSummary->order_count,
            'pendingPurchaseUnits' => (int) $pendingPurchaseSummary->pending_units,
            'pendingPurchaseValue' => (float) $pendingPurchaseSummary->pending_value,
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
            'returnedSupplierLineCount' => $returnedSupplierLineCount,
            'supplierDeliveryPerformance' => $supplierDeliveryPerformance,
            'pendingSupplierDeliveries' => $pendingSupplierDeliveries,
            'fromDate' => $from->toDateString(),
            'toDate' => $to->toDateString(),
        ]);
    }

    /**
     * Download a genuine XLSX workbook with corporate styling.
     * The small ZIP writer below avoids extra Composer packages and PHP extensions.
     */
    public function excel(): Response
    {
        $products = Product::with('supplier:id,name')
            ->orderBy('category')
            ->orderBy('name')
            ->get(['sku', 'name', 'category', 'supplier_id', 'stock', 'minimum_stock', 'buy_price', 'sale_price']);

        $totalStock = 0;
        $totalInventoryValue = 0.0;
        $totalSalesValue = 0.0;
        $productRows = '';

        foreach ($products as $index => $product) {
            $stock = (int) $product->stock;
            $minimumStock = (int) $product->minimum_stock;
            $buyPrice = (float) $product->buy_price;
            $salePrice = (float) $product->sale_price;
            $inventoryValue = $stock * $buyPrice;
            $potentialSalesValue = $stock * $salePrice;

            $totalStock += $stock;
            $totalInventoryValue += $inventoryValue;
            $totalSalesValue += $potentialSalesValue;

            [$status, $statusStyle] = match (true) {
                $stock <= 0 => ['Agotado', 15],
                $stock <= $minimumStock => ['Stock bajo', 14],
                default => ['Disponible', 13],
            };

            $baseStyle = $index % 2 === 0 ? 7 : 8;
            $numberStyle = $index % 2 === 0 ? 9 : 10;
            $currencyStyle = $index % 2 === 0 ? 11 : 12;
            $rowNumber = 7 + $index;

            $productRows .= '<row r="'.$rowNumber.'" ht="22" customHeight="1">'
                .$this->xlsxTextCell('A'.$rowNumber, (string) ($product->sku ?? ''), $baseStyle)
                .$this->xlsxTextCell('B'.$rowNumber, (string) $product->name, $baseStyle)
                .$this->xlsxTextCell('C'.$rowNumber, (string) $product->category, $baseStyle)
                .$this->xlsxTextCell('D'.$rowNumber, (string) ($product->supplier?->name ?? 'Sin proveedor'), $baseStyle)
                .$this->xlsxNumberCell('E'.$rowNumber, $stock, $numberStyle)
                .$this->xlsxNumberCell('F'.$rowNumber, $minimumStock, $numberStyle)
                .$this->xlsxNumberCell('G'.$rowNumber, $buyPrice, $currencyStyle)
                .$this->xlsxNumberCell('H'.$rowNumber, $salePrice, $currencyStyle)
                .$this->xlsxNumberCell('I'.$rowNumber, $inventoryValue, $currencyStyle)
                .$this->xlsxNumberCell('J'.$rowNumber, $potentialSalesValue, $currencyStyle)
                .$this->xlsxTextCell('K'.$rowNumber, $status, $statusStyle)
                .'</row>';
        }

        $productCount = $products->count();
        $lastDataRow = 6 + $productCount;
        $totalRow = 7 + $productCount;
        $lastRow = $totalRow;
        $generatedAt = now()->format('d/m/Y H:i');
        $sheetRows = '';

        $sheetRows .= '<row r="1" ht="34" customHeight="1">'
            .$this->xlsxTextCell('A1', 'INVENTARIO WM | REPORTE GENERAL', 1)
            .'</row>';
        $sheetRows .= '<row r="2" ht="23" customHeight="1">'
            .$this->xlsxTextCell('A2', 'Control de existencias, costos, valoración comercial y alertas de stock', 2)
            .'</row>';
        $sheetRows .= '<row r="3" ht="10" customHeight="1"/>';
        $sheetRows .= '<row r="4" ht="27" customHeight="1">'
            .$this->xlsxTextCell('A4', 'Generado', 3)
            .$this->xlsxTextCell('B4', $generatedAt, 4)
            .$this->xlsxTextCell('D4', 'Productos', 3)
            .$this->xlsxNumberCell('E4', $productCount, 4)
            .$this->xlsxTextCell('G4', 'Unidades', 3)
            .$this->xlsxNumberCell('H4', $totalStock, 4)
            .$this->xlsxTextCell('J4', 'Costo del inventario', 3)
            .$this->xlsxNumberCell('K4', $totalInventoryValue, 5)
            .'</row>';
        $sheetRows .= '<row r="5" ht="10" customHeight="1"/>';
        $sheetRows .= '<row r="6" ht="38" customHeight="1">';
        foreach ([
            'SKU',
            'Producto',
            'Categoría',
            'Proveedor',
            'Existencias actuales',
            'Stock mínimo',
            'Costo unitario (COP)',
            'Precio de venta (COP)',
            'Valor del inventario (COP)',
            'Valor potencial de venta (COP)',
            'Estado del stock',
        ] as $index => $header) {
            $column = chr(65 + $index);
            $sheetRows .= $this->xlsxTextCell($column.'6', $header, 6);
        }
        $sheetRows .= '</row>';

        $sheetRows .= $productRows;
        $sheetRows .= '<row r="'.$totalRow.'" ht="27" customHeight="1">'
            .$this->xlsxTextCell('A'.$totalRow, 'TOTALES DEL INVENTARIO', 16)
            .$this->xlsxNumberCell('E'.$totalRow, $totalStock, 17)
            .$this->xlsxTextCell('F'.$totalRow, '—', 16)
            .$this->xlsxTextCell('G'.$totalRow, '—', 16)
            .$this->xlsxTextCell('H'.$totalRow, '—', 16)
            .$this->xlsxNumberCell('I'.$totalRow, $totalInventoryValue, 18)
            .$this->xlsxNumberCell('J'.$totalRow, $totalSalesValue, 18)
            .$this->xlsxTextCell('K'.$totalRow, $productCount.' productos', 16)
            .'</row>';

        $widths = [14, 30, 18, 24, 17, 15, 20, 21, 23, 26, 19];
        $columns = '';
        foreach ($widths as $index => $width) {
            $columnNumber = $index + 1;
            $columns .= '<col min="'.$columnNumber.'" max="'.$columnNumber.'" width="'.$width.'" customWidth="1"/>';
        }

        $autoFilter = $productCount > 0
            ? '<autoFilter ref="A6:K'.$lastDataRow.'"/>'
            : '';

        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<dimension ref="A1:K'.$lastRow.'"/>'
            .'<sheetViews><sheetView showGridLines="0" workbookViewId="0">'
            .'<pane ySplit="6" topLeftCell="A7" activePane="bottomLeft" state="frozen"/>'
            .'<selection pane="bottomLeft" activeCell="A7" sqref="A7"/>'
            .'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="19"/>'
            .'<cols>'.$columns.'</cols>'
            .'<sheetData>'.$sheetRows.'</sheetData>'
            .$autoFilter
            .'<mergeCells count="3"><mergeCell ref="A1:K1"/><mergeCell ref="A2:K2"/>'
            .'<mergeCell ref="A'.$totalRow.':D'.$totalRow.'"/></mergeCells>'
            .'<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            .'<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            .'</worksheet>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
                .'</Relationships>',
            'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
                .'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
                .'xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
                .'<dc:title>Inventario WM - Reporte general</dc:title><dc:creator>Inventario WM</dc:creator>'
                .'<dc:description>Existencias, costos, valoración comercial y alertas de stock</dc:description>'
                .'<dcterms:created xsi:type="dcterms:W3CDTF">'.now()->toIso8601String().'</dcterms:created>'
                .'</cp:coreProperties>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Inventario" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'xl/styles.xml' => $this->xlsxStyles(),
            'xl/worksheets/sheet1.xml' => $worksheet,
        ];

        $xlsx = $this->createStoredZip($files);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="inventario-wm.xlsx"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private function xlsxStyles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;$&quot; #,##0.00"/></numFmts>'
            .'<fonts count="12">'
            .'<font><sz val="10"/><name val="Aptos"/><color rgb="FF20262E"/></font>'
            .'<font><b/><sz val="18"/><name val="Aptos Display"/><color rgb="FFFFFFFF"/></font>'
            .'<font><i/><sz val="10"/><name val="Aptos"/><color rgb="FFD1D5DB"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF6B7280"/></font>'
            .'<font><b/><sz val="10"/><name val="Aptos"/><color rgb="FF252A31"/></font>'
            .'<font><b/><sz val="10"/><name val="Aptos"/><color rgb="FFF97316"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FFFFFFFF"/></font>'
            .'<font><sz val="10"/><name val="Aptos"/><color rgb="FF252A31"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF166534"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF92400E"/></font>'
            .'<font><b/><sz val="9"/><name val="Aptos"/><color rgb="FF991B1B"/></font>'
            .'<font><b/><sz val="10"/><name val="Aptos"/><color rgb="FFFFFFFF"/></font>'
            .'</fonts>'
            .'<fills count="10">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF252A31"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF343B45"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF3F4F6"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF7F8FA"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FFE5E7EB"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="medium"><color rgb="FFF97316"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="19">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="5" fillId="4" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" horizontal="right"/></xf>'
            .'<xf numFmtId="0" fontId="6" fillId="3" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="7" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="7" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="7" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="8" fillId="7" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="9" fillId="8" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="10" fillId="9" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="11" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="0" fontId="11" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="11" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private function xlsxTextCell(string $address, string $value, int $style): string
    {
        return '<c r="'.$address.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'
            .$this->escapeXml($value).'</t></is></c>';
    }

    private function xlsxNumberCell(string $address, int|float $value, int $style): string
    {
        return '<c r="'.$address.'" s="'.$style.'"><v>'.number_format((float) $value, 2, '.', '').'</v></c>';
    }

    private function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * Create a standards-compliant ZIP package using the ZIP "store" method.
     * XLSX is an Open XML package, so no compression extension is required.
     *
     * @param  array<string, string>  $files
     */
    private function createStoredZip(array $files): string
    {
        $archive = '';
        $centralDirectory = '';
        $fileCount = count($files);

        $time = ((int) date('H') << 11) | ((int) date('i') << 5) | (int) floor(((int) date('s')) / 2);
        $date = (((int) date('Y') - 1980) << 9) | ((int) date('m') << 5) | (int) date('d');

        foreach ($files as $name => $contents) {
            $nameLength = strlen($name);
            $size = strlen($contents);
            $crc = (int) hexdec(hash('crc32b', $contents));
            $offset = strlen($archive);

            $archive .= pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0,
                0,
                $time,
                $date,
                $crc,
                $size,
                $size,
                $nameLength,
                0
            ).$name.$contents;

            $centralDirectory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0,
                0,
                $time,
                $date,
                $crc,
                $size,
                $size,
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $offset
            ).$name;
        }

        $centralOffset = strlen($archive);
        $centralSize = strlen($centralDirectory);

        return $archive.$centralDirectory.pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $fileCount,
            $fileCount,
            $centralSize,
            $centralOffset,
            0
        );
    }


}
