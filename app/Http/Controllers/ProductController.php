<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\Supplier;
use App\Models\SupplierDelivery;
use App\Services\InventoryCatalog;
use App\Services\InventoryReportXlsxExporter;
use App\Services\LossReport;
use App\Services\LotBalances;
use App\Services\ProductSheet;
use App\Services\ProductWorkbook;
use App\Services\StockReservations;
use App\Services\SupplierDeliveryPendingSummary;
use App\Services\WorkspaceAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class ProductController extends Controller
{
    public function scan(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:100']]);
        $code = Str::upper(trim($data['code']));
        $id = preg_match('/^WM:([1-9][0-9]{0,17})$/D', $code, $matches)
            ? Product::whereKey($matches[1])->value('id')
            : Product::where('sku', $code)->value('id');

        if ($id === null) {
            return redirect()->route('dashboard')->withErrors(['code' => 'Código no encontrado. Comprueba la etiqueta o busca el producto por nombre.']);
        }

        return redirect()->route('products.show', $id);
    }

    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $term = $data['q'];
        $prefix = InventoryCatalog::literalPattern($term).'%';

        $products = Product::query()
            ->where(function ($query) use ($prefix) {
                $query->whereRaw("name LIKE ? ESCAPE '!'", [$prefix])
                    ->orWhereRaw("sku LIKE ? ESCAPE '!'", [$prefix]);
            })
            ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [Str::upper($term)])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'name', 'sku', 'stock', 'minimum_stock']);

        $held = StockReservations::active()->whereIn('product_id', $products->modelKeys())->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity - delivered) AS units')->pluck('units', 'product_id');
        foreach ($products as $product) {
            if (isset($held[$product->id])) {
                $product->available = $product->stock - $held[$product->id];
            }
        }

        return response()->json(['data' => $products]);
    }

    private function catalogFilters(Request $request): array
    {
        $filters = validator($request->query(), [
            'search' => ['nullable', 'string', 'max:150'],
            'availability' => ['nullable', 'string', 'in:low,warning,empty,available'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000000'],
        ], [
            'search.string' => 'Escribe un nombre, código, categoría o proveedor.',
            'search.max' => 'La búsqueda admite hasta 150 caracteres.',
            'page.*' => 'Selecciona una página válida.',
            'availability.*' => 'Selecciona un filtro de existencias válido.',
        ])->validate();

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    public function index(Request $request, InventoryCatalog $catalog): View|RedirectResponse
    {
        $filters = $this->catalogFilters($request);
        $search = trim($filters['search'] ?? '');
        $availability = $filters['availability'] ?? '';
        $inventorySummary = $catalog->summary();
        [$products, $filterTotals] = $catalog->page($filters, $inventorySummary);

        // An edit or deletion may remove the last match on this page.
        if ($products->currentPage() > $products->lastPage()) {
            $filters['page'] = $products->lastPage();
            $request->session()->keep(['status', 'errors', '_old_input']);

            return redirect()->route('dashboard', $filters);
        }

        // Restore only the previously selected product after a validation error.
        // The movement form no longer loads the entire catalog into the dashboard HTML.
        $selectedProductId = old('product_id');
        $selectedMovementProduct = is_scalar($selectedProductId)
            && is_numeric($selectedProductId)
            && (int) $selectedProductId > 0
                ? Product::query()->select(['id', 'name', 'sku', 'stock', 'minimum_stock'])->find((int) $selectedProductId)
                : null;

        $admin = session('inventory_role') === 'admin' || session('admin_authenticated');
        $categories = collect();
        $suppliers = collect();
        $supplierReviewSummary = (object) [
            'pending_delivery_count' => 0,
            'pending_line_count' => 0,
            'pending_proposal_count' => 0,
            'units_awaiting_approval' => 0,
            'returned_line_count' => 0,
        ];
        $supplierDeliveriesNeedingAttention = collect();

        if ($admin) {
            $categories = Category::query()->orderBy('name')->get(['id', 'name']);
            if ($categories->isNotEmpty()) {
                $suppliers = Supplier::query()->orderBy('name')->get(['id', 'name']);
            }

            $supplierReviewSummary = app(SupplierDeliveryPendingSummary::class)->build();

            if ($supplierReviewSummary->pending_line_count || $supplierReviewSummary->returned_line_count) {
                $supplierDeliveriesNeedingAttention = SupplierDelivery::query()
                    ->select(['id', 'supplier_id', 'reference', 'submitted_at'])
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
        }

        $lotAlerts = $admin ? LotBalances::alerts() : [];

        $reservations = $admin ? StockReservations::totals() : null;
        $held = StockReservations::active()->whereIn('product_id', $products->pluck('id'))->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity - delivered) AS units')->pluck('units', 'product_id');

        return view('dashboard', [
            'reservations' => $reservations, 'held' => $held,
            'lossMonths' => $admin ? LossReport::months() : [],
            'lotAlerts' => $lotAlerts,
            'products' => $products,
            'catalogFilters' => $filters,
            'filterTotals' => $filterTotals,
            'selectedMovementProduct' => $selectedMovementProduct,
            'categories' => $categories,
            'suppliers' => $suppliers,
            'canManageCatalog' => $admin,
            'recentMovements' => InventoryMovement::with('product:id,name')->latest()->orderByDesc('id')->limit(8)
                ->get(['id', 'product_id', 'created_at', 'type', 'quantity', 'reason', 'lot', 'expires_on', 'notes', 'created_by']),
            'totalProducts' => (int) $inventorySummary->total_products,
            'totalUnits' => (int) $inventorySummary->total_units,
            'lowStockCount' => (int) $inventorySummary->low_stock_count,
            'emptyStockCount' => (int) $inventorySummary->empty_stock_count,
            'potentialValue' => (float) $inventorySummary->potential_value,
            'idleCapital' => $admin ? Product::query()->where('stock', '>', 0)
                ->where('created_at', '<', today()->subDays(89))
                ->whereDoesntHave('movements', fn ($query) => $query->where('created_at', '>=', today()->subDays(89)))
                ->selectRaw('COUNT(*) AS items_count, COALESCE(SUM(stock * buy_price), 0) AS amount')->first() : null,
            'inventoryValue' => (float) $inventorySummary->inventory_value,
            'initialAlerts' => array_merge(WorkspaceAlerts::fromCounts(
                (int) $inventorySummary->low_stock_count,
                (int) $inventorySummary->empty_stock_count,
                (int) $supplierReviewSummary->pending_delivery_count,
            ), $lotAlerts, $admin ? StockReservations::notices($reservations) : []),
            'canReviewSupplierDeliveries' => $admin,
            'supplierReviewSummary' => $supplierReviewSummary,
            'supplierDeliveriesNeedingAttention' => $supplierDeliveriesNeedingAttention,
            'search' => $search,
            'availability' => $availability,
        ]);
    }

    private function productData(Request $request, ?Product $product = null): array
    {
        $sku = $request->input('sku');
        $name = $request->input('name');
        $request->merge([
            'sku' => is_string($sku) ? Str::upper(trim($sku)) : $sku,
            'name' => is_string($name) ? trim($name) : null,
        ]);

        $unique = Rule::unique('products', 'sku');
        if ($product !== null) {
            $unique->ignore($product->id);
        }

        $rules = [
            'sku' => [$product === null && $sku === null ? 'nullable' : 'required', 'string', 'alpha_dash', 'max:64', $unique],
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'integer', 'min:1'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'location' => ['nullable', 'string', 'max:100'],
            'aisle' => ['nullable', 'required_with:rack,level', 'string', 'alpha_dash:ascii', 'max:16'],
            'rack' => ['nullable', 'required_with:aisle,level', 'string', 'alpha_dash:ascii', 'max:16'],
            'level' => ['nullable', 'required_with:aisle,rack', 'string', 'alpha_dash:ascii', 'max:16'],
            'unit_label' => ['nullable', 'string', 'in:Unidad,Caja,Paquete,Par,Metro,Kilo,Litro'],
            'photo' => ['nullable', 'file', 'max:512', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=1600,max_height=1600'],
            'remove_photo' => ['sometimes', 'boolean'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'buy_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
        ];
        if ($product === null) {
            $rules['stock'] = ['required', 'integer', 'min:0', 'max:1000000'];
        }

        $data = $request->validate($rules, [
            'sku.unique' => 'Ya existe un producto con este SKU. Revisa el catálogo.',
            'sku.alpha_dash' => 'Usa letras, números, guiones o guiones bajos en el SKU.',
            'minimum_stock.min' => 'El mínimo no puede ser negativo.',
        ]);
        if (filled($data['aisle'] ?? null)) {
            $data['location'] = sprintf('Pasillo %s · Estantería %s · Nivel %s', strtoupper($data['aisle']), strtoupper($data['rack']), strtoupper($data['level']));
        }
        unset($data['photo'], $data['remove_photo'], $data['aisle'], $data['rack'], $data['level']);
        $category = Category::query()->whereKey($data['category_id'])->value('name');
        if ($category === null) {
            throw ValidationException::withMessages(['category_id' => 'La categoría ya no está disponible. Selecciona otra.']);
        }
        $data['category'] = $category;
        if ($product === null && blank($data['sku'] ?? null)) {
            $prefix = substr(strtoupper(Str::slug($category, '')), 0, 5) ?: 'CAT';
            do {
                $data['sku'] = $prefix.'-'.$data['category_id'].'-'.strtoupper(bin2hex(random_bytes(4)));
            } while (Product::where('sku', $data['sku'])->exists());
        }

        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->productData($request);
        $data['buy_price'] ??= 0;
        $data['sale_price'] ??= 0;

        $sku = DB::transaction(fn () => $this->registerProduct($data, $request));

        return redirect()->route('dashboard')->with('status', "Producto registrado correctamente. Código: {$sku}.");
    }

    private function registerProduct(array $data, ?Request $request = null): string
    {
        $product = new Product($data);

        if (! $product->save()) {
            throw new RuntimeException('No se pudo registrar el producto.');
        }

        if ($request) {
            $this->savePhoto($product, $request);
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
    }

    public function template(InventoryReportXlsxExporter $exporter): Response
    {
        return response($exporter->productTemplate(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="plantilla-productos-wm.xlsx"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function import(Request $request, ProductSheet $sheet): View|RedirectResponse
    {
        if ($request->isMethod('get')) {
            return view('products.import');
        }

        $bulk = $request->hasFile('workbook') || $request->boolean('bulk');
        if ($request->hasFile('workbook')) {
            $request->validate(['workbook' => ['required', 'file', 'extensions:xlsx', 'max:2048'], 'approve' => ['prohibited']]);
            $source = app(ProductWorkbook::class)->read($request->file('workbook'));
        } else {
            $request->validate(['sheet' => ['required', 'string', $bulk ? 'max:250000' : 'max:25000']]);
            $source = $request->input('sheet');
        }
        [$rows, $issues] = $sheet->parse($source, $bulk ? 500 : 50);
        $revision = hash('sha256', serialize($rows));

        if ($request->has('approve') && ! $issues) {
            if ($request->input('approve') !== $revision) {
                $issues[] = 'La información cambió. Revisa la vista previa de nuevo.';
            } else {
                DB::transaction(function () use ($rows): void {
                    foreach ($rows as $row) {
                        $this->registerProduct($row);
                    }
                });

                return redirect()->route('dashboard')->with('status', 'Productos registrados: '.count($rows).'.');
            }
        }

        return view('products.import', compact('source', 'rows', 'issues', 'revision', 'bulk'));
    }

    public function show(Request $request, Product $product): View
    {
        $start = today()->subDays(29);
        $totals = $product->movements()->whereBetween('created_at', [$start, now()])
            ->selectRaw("SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END) AS incoming,
                SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END) AS outgoing")
            ->first();
        $outgoing = (int) $totals->outgoing;
        $admin = session('inventory_role') === 'admin' || session('admin_authenticated');

        return view('products.show', [
            'heldUnits' => StockReservations::held($product->id),
            'catalogFilters' => $this->catalogFilters($request),
            'product' => $product->load('supplier:id,name'),
            'photo' => DB::table('product_photos')->where('product_id', $product->id)->first(),
            'incoming' => (int) $totals->incoming,
            'outgoing' => $outgoing,
            'reorder' => max(0, $product->minimum_stock + (int) ceil($outgoing * 7 / 30) - $product->stock),
            'recent' => $product->movements()->latest()->orderByDesc('id')->limit(5)->get(),
            'costHistory' => $admin ? DB::table('product_cost_history')->where('product_id', $product->id)->orderByDesc('id')->limit(20)->get() : null,
            'orders' => $admin ? $product->purchaseOrderItems()->with('order')->orderByDesc('id')->limit(5)->get() : null,
        ]);
    }

    private function savePhoto(Product $product, Request $request): void
    {
        $photos = DB::table('product_photos');
        if ($file = $request->file('photo')) {
            $content = $file->get();
            $photos->updateOrInsert(['product_id' => $product->id], [
                'mime' => $file->getMimeType(),
                'content' => base64_encode($content),
                'fingerprint' => hash('sha256', $content),
            ]);
        } elseif ($request->boolean('remove_photo')) {
            $photos->where('product_id', $product->id)->delete();
        }
    }

    private function revision(Product $product): string
    {
        return hash('sha256', serialize([$product->getKey(), $product->supplier_id, $product->category_id, $this->auditSnapshot($product)]));
    }

    public function edit(Request $request, Product $product): View
    {
        return view('products.edit', [
            'revision' => $this->revision($product),
            'hasPhoto' => DB::table('product_photos')->where('product_id', $product->id)->exists(),
            'catalogFilters' => $this->catalogFilters($request),
            'product' => $product,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $filters = $this->catalogFilters($request);
        $data = $this->productData($request, $product);

        foreach (['buy_price', 'sale_price'] as $price) {
            if (array_key_exists($price, $data)) {
                $data[$price] ??= 0;
            }
        }

        DB::transaction(function () use ($product, $data, $request): void {
            $lockedProduct = Product::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->has('revision') && $request->input('revision') !== $this->revision($lockedProduct)) {
                throw ValidationException::withMessages(['revision' => 'Otra persona modificó este producto. Vuelve a abrir la ficha antes de guardar.']);
            }

            $before = $this->auditSnapshot($lockedProduct);
            $lockedProduct->fill($data);

            if (! $lockedProduct->save()) {
                throw new RuntimeException('No se pudo actualizar el producto.');
            }

            $this->savePhoto($lockedProduct, $request);
            $after = $this->auditSnapshot($lockedProduct);
            $changes = $this->buildAuditChanges($before, $after);

            if ($changes !== []) {
                $this->recordProductAudit($lockedProduct, 'updated', $changes);
            }
        });

        return redirect()->route('dashboard', $filters)->with('status', 'Producto actualizado.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $filters = $this->catalogFilters($request);
        $deleted = DB::transaction(function () use ($product): bool {
            $lockedProduct = Product::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                DB::table('stock_reservations')->where('product_id', $lockedProduct->id)->exists()
                || $lockedProduct->movements()->exists()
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
            return back()->withErrors(['product' => 'No se puede eliminar un producto con movimientos, órdenes de compra, entregas de proveedores o conteos físicos pendientes. Revisa también sus reservas internas.']);
        }

        return redirect()->route('dashboard', $filters)->with('status', 'Producto eliminado.');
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
            'location' => $product->location,
            'unit_label' => $product->unit_label,
            'photo' => DB::table('product_photos')->where('product_id', $product->id)->value('fingerprint'),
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
