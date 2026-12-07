<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\Supplier;
use App\Models\SupplierDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class ProductController extends Controller
{
    public function lookup(Request $request): JsonResponse
    {
        $request->merge(['q' => trim((string) $request->query('q', ''))]);

        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $term = $data['q'];

        $products = Product::query()
            ->where(function ($query) use ($term) {
                $query->where('name', 'like', $term.'%')
                    ->orWhere('sku', 'like', $term.'%');
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'sku', 'stock']);

        return response()->json(['data' => $products]);
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $products = Product::query()
            ->with(['supplier:id,name', 'categoryRecord:id,name'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($supplierQuery) => $supplierQuery->where('name', 'like', "%{$search}%"));
            }))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        // Consolidate dashboard KPIs into one aggregate query instead of four
        // independent table scans on every dashboard request.
        $inventorySummary = Product::query()
            ->selectRaw(
                'COUNT(*) AS total_products,
                COALESCE(SUM(stock), 0) AS total_units,
                COALESCE(SUM(CASE WHEN stock <= minimum_stock THEN 1 ELSE 0 END), 0) AS low_stock_count,
                COALESCE(SUM(stock * buy_price), 0) AS inventory_value'
            )
            ->first();

        // Restore only the previously selected product after a validation error.
        // The movement form no longer loads the entire catalog into the dashboard HTML.
        $selectedProductId = old('product_id');
        $selectedMovementProduct = is_scalar($selectedProductId)
            && is_numeric($selectedProductId)
            && (int) $selectedProductId > 0
                ? Product::query()->select(['id', 'name', 'sku', 'stock'])->find((int) $selectedProductId)
                : null;

        $canReviewSupplierDeliveries = session('inventory_role') === 'admin'
            || (bool) session('admin_authenticated');

        $supplierReviewSummary = (object) [
            'pending_delivery_count' => 0,
            'pending_line_count' => 0,
            'pending_proposal_count' => 0,
            'units_awaiting_approval' => 0,
            'returned_line_count' => 0,
        ];
        $supplierDeliveriesNeedingAttention = collect();

        if ($canReviewSupplierDeliveries) {
            $supplierReviewSummary = DB::table('supplier_delivery_items as items')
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

            $supplierReviewSummary->returned_line_count = DB::table('supplier_delivery_items')
                ->where('status', 'returned')
                ->count();

            $supplierDeliveriesNeedingAttention = SupplierDelivery::query()
                ->whereIn('status', ['pending', 'partially_approved', 'returned'])
                ->with('supplier:id,name')
                ->withCount([
                    'items as pending_items_count' => fn ($query) => $query->whereIn('status', ['pending', 'partially_approved']),
                    'items as returned_items_count' => fn ($query) => $query->where('status', 'returned'),
                ])
                ->latest('submitted_at')
                ->limit(5)
                ->get();
        }

        return view('dashboard', [
            'products' => $products,
            'selectedMovementProduct' => $selectedMovementProduct,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'recentMovements' => InventoryMovement::with('product')->latest()->limit(8)->get(),
            'totalProducts' => (int) $inventorySummary->total_products,
            'totalUnits' => (int) $inventorySummary->total_units,
            'lowStockCount' => (int) $inventorySummary->low_stock_count,
            'inventoryValue' => (float) $inventorySummary->inventory_value,
            'canReviewSupplierDeliveries' => $canReviewSupplierDeliveries,
            'supplierReviewSummary' => $supplierReviewSummary,
            'supplierDeliveriesNeedingAttention' => $supplierDeliveriesNeedingAttention,
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'sku' => Str::upper(trim((string) $request->input('sku'))),
            'name' => trim((string) $request->input('name')),
        ]);

        $data = $request->validate([
            'sku' => ['required', 'alpha_dash', 'max:64', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'buy_price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
        ]);
        $data['category'] = Category::findOrFail($data['category_id'])->name;

        $sku = DB::transaction(function () use ($data): string {
            $product = new Product($data);

            if (! $product->save()) {
                throw new RuntimeException('No se pudo registrar el producto.');
            }

            if ($product->stock > 0) {
                $movement = new InventoryMovement([
                    'product_id' => $product->id,
                    'type' => 'entry',
                    'quantity' => $product->stock,
                    'stock_before' => 0,
                    'stock_after' => (int) $product->stock,
                    'notes' => 'Existencia inicial del producto',
                    'created_by' => $this->currentActor(),
                ]);

                if (! $movement->save()) {
                    throw new RuntimeException('No se pudo registrar la existencia inicial.');
                }
            }

            $this->recordProductAudit(
                $product,
                'created',
                $this->buildAuditChanges([], $this->auditSnapshot($product))
            );

            return (string) $product->sku;
        });

        return redirect()->route('dashboard')->with('status', "Producto registrado correctamente. Código: {$sku}.");
    }

    public function edit(Product $product): View
    {
        return view('products.edit', [
            'product' => $product,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $request->merge([
            'sku' => Str::upper(trim((string) $request->input('sku'))),
            'name' => trim((string) $request->input('name')),
        ]);

        $data = $request->validate([
            'sku' => ['required', 'alpha_dash', 'max:64', Rule::unique('products', 'sku')->ignore($product->id)],
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'buy_price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
        ]);
        $data['category'] = Category::findOrFail($data['category_id'])->name;

        DB::transaction(function () use ($product, $data): void {
            $lockedProduct = Product::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $before = $this->auditSnapshot($lockedProduct);
            $lockedProduct->fill($data);

            if (! $lockedProduct->save()) {
                throw new RuntimeException('No se pudo actualizar el producto.');
            }

            $after = $this->auditSnapshot($lockedProduct);
            $changes = $this->buildAuditChanges($before, $after);

            if ($changes !== []) {
                $this->recordProductAudit($lockedProduct, 'updated', $changes);
            }
        });

        return redirect()->route('dashboard')->with('status', 'Producto actualizado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($product): bool {
            $lockedProduct = Product::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedProduct->movements()->exists()
                || $lockedProduct->purchaseOrderItems()->exists()
                || $lockedProduct->supplierDeliveryItems()->exists()
                || $lockedProduct->inventoryCounts()->where('status', 'pending')->exists()
            ) {
                return false;
            }

            $before = $this->auditSnapshot($lockedProduct);
            $this->recordProductAudit(
                $lockedProduct,
                'deleted',
                $this->buildAuditChanges($before, [])
            );

            if (! $lockedProduct->delete()) {
                throw new RuntimeException('No se pudo eliminar el producto.');
            }

            return true;
        });

        if (! $deleted) {
            return back()->withErrors(['product' => 'No se puede eliminar un producto con movimientos, órdenes de compra, entregas de proveedores o conteos físicos pendientes.']);
        }

        return redirect()->route('dashboard')->with('status', 'Producto eliminado.');
    }

    private function currentActor(): string
    {
        return (string) session('inventory_username', config('inventory.admin_username', 'admin'));
    }

    /**
     * Capture stable, human-readable values. Stock is deliberately excluded:
     * stock changes already have their own movement ledger.
     */
    private function auditSnapshot(Product $product): array
    {
        $product->load('supplier:id,name');

        return [
            'sku' => (string) $product->sku,
            'name' => (string) $product->name,
            'category' => (string) $product->category,
            'supplier' => $product->supplier?->name,
            'minimum_stock' => (int) $product->minimum_stock,
            'buy_price' => number_format((float) $product->buy_price, 2, '.', ''),
            'sale_price' => number_format((float) $product->sale_price, 2, '.', ''),
        ];
    }

    private function buildAuditChanges(array $before, array $after): array
    {
        $changes = [];
        $fields = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($fields as $field) {
            $oldValue = $before[$field] ?? null;
            $newValue = $after[$field] ?? null;

            if ($oldValue !== $newValue) {
                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue,
                ];
            }
        }

        return $changes;
    }

    private function recordProductAudit(Product $product, string $action, array $changes): void
    {
        ProductAudit::create([
            'product_id' => $product->getKey(),
            'sku' => (string) $product->sku,
            'product_name' => (string) $product->name,
            'action' => $action,
            'changes' => $changes,
            'changed_by' => $this->currentActor(),
        ]);
    }
}
