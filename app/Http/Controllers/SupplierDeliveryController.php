<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\Supplier;
use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryEvent;
use App\Models\SupplierDeliveryItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierDeliveryController extends Controller
{
    public function index(): View
    {
        $supplier = $this->currentSupplier();

        return view('supplier-portal.index', [
            'deliveries' => SupplierDelivery::query()
                ->where('supplier_id', $supplier->id)
                ->withCount('items')
                ->latest('submitted_at')
                ->paginate(15),
            'supplier' => $supplier,
        ]);
    }

    public function create(Request $request): View
    {
        $supplier = $this->currentSupplier();

        $selectedIds = collect($request->session()->getOldInput('items', []))
            ->filter(fn ($item): bool => is_array($item))
            ->pluck('product_id')
            ->filter(fn ($id): bool => is_scalar($id) && preg_match('/^\d+$/', (string) $id) === 1)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->take(10);

        return view('supplier-portal.create', [
            'supplier' => $supplier,
            'selectedProducts' => Product::query()
                ->whereIn('id', $selectedIds)
                ->get(['id', 'name', 'sku'])
                ->keyBy('id'),
            'pendingItems' => $this->pendingSupplierItemsQuery($supplier->id)->get(),
        ]);
    }

    /**
     * Return only supplier lines with outstanding units, using one grouped
     * aggregate for complementary deliveries instead of repeated correlated
     * subqueries or one query per line.
     */
    private function pendingSupplierItemsQuery(int $supplierId): Builder
    {
        $activeComplementaryUnits = SupplierDeliveryItem::query()
            ->select('complements_item_id')
            ->selectRaw('SUM(quantity_delivered) AS active_complementary_units')
            ->whereNotNull('complements_item_id')
            ->where('status', '<>', 'returned')
            ->groupBy('complements_item_id');

        return SupplierDeliveryItem::query()
            ->leftJoinSub($activeComplementaryUnits, 'active_complementary_items', function ($join): void {
                $join->on(
                    'supplier_delivery_items.id',
                    '=',
                    'active_complementary_items.complements_item_id'
                );
            })
            ->select('supplier_delivery_items.*')
            ->selectRaw(
                'COALESCE(active_complementary_items.active_complementary_units, 0) AS active_complementary_units'
            )
            ->whereHas('delivery', fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereNotNull('supplier_delivery_items.product_id')
            ->whereIn('supplier_delivery_items.status', ['pending', 'partially_approved'])
            ->whereRaw(
                'supplier_delivery_items.quantity_delivered
                    - supplier_delivery_items.quantity_approved
                    - supplier_delivery_items.quantity_closed_missing
                    - COALESCE(active_complementary_items.active_complementary_units, 0) > 0'
            )
            ->with(['product:id,name,sku', 'delivery:id,reference'])
            ->latest('supplier_delivery_items.created_at');
    }

    public function productLookup(Request $request): JsonResponse
    {
        $request->merge(['q' => trim((string) $request->query('q', ''))]);

        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $supplierId = (int) session('inventory_supplier_id');
        $products = Product::query()
            ->where(function ($query) use ($data): void {
                $query->where('name', 'like', $data['q'].'%')
                    ->orWhere('sku', 'like', $data['q'].'%');
            })
            ->where(function ($query) use ($supplierId): void {
                $query->whereNull('supplier_id')->orWhere('supplier_id', $supplierId);
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'sku']);

        return response()->json(['data' => $products]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedSubmission($request);
        $supplier = $this->currentSupplier();
        $userId = (int) session('inventory_user_id');

        $delivery = DB::transaction(function () use ($data, $supplier, $userId): SupplierDelivery {
            $delivery = SupplierDelivery::create([
                'supplier_id' => $supplier->id,
                'submitted_by_user_id' => $userId,
                'reference' => $data['reference'] ?? null,
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
                'submitted_at' => now(),
            ]);

            foreach ($data['items'] as $line) {
                $itemData = $this->resolveLineForSupplier($line, $supplier);
                $item = $delivery->items()->create($itemData);

                $this->recordEvent(
                    $delivery,
                    $item,
                    'submitted',
                    (int) $item->quantity_delivered,
                    'Entrega registrada por el proveedor.',
                    null,
                    $this->itemSnapshot($item)
                );
            }

            return $delivery;
        });

        return redirect()->route('supplier.deliveries.show', $delivery)
            ->with('status', 'Entrega enviada. Las existencias permanecerán sin cambios hasta la aprobación del administrador.');
    }

    public function show(SupplierDelivery $delivery): View
    {
        $this->assertSupplierOwns($delivery);
        $delivery->load([
            'items' => fn ($query) => $query->with('product')->withActiveComplementaryUnits(),
            'items.complements.delivery',
            'events.actor',
        ]);

        return view('supplier-portal.show', ['delivery' => $delivery]);
    }

    public function resubmit(Request $request, SupplierDelivery $delivery, SupplierDeliveryItem $item): RedirectResponse
    {
        $this->assertSupplierOwns($delivery);
        abort_unless((int) $item->supplier_delivery_id === (int) $delivery->id, 404);
        abort_unless($item->status === 'returned' && (int) $item->quantity_approved === 0, 403);

        $data = $this->validatedLine($request);
        $supplier = $this->currentSupplier();

        DB::transaction(function () use ($delivery, $item, $data, $supplier): void {
            $locked = SupplierDeliveryItem::query()
                ->whereKey($item->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'returned' || (int) $locked->quantity_approved !== 0) {
                throw ValidationException::withMessages([
                    'item' => 'Esta línea ya no está disponible para corrección.',
                ]);
            }

            $before = $this->itemSnapshot($locked);
            $lineData = $data;

            // Selecting an existing catalog item replaces (rather than mixes with) proposal fields.
            if (filled($lineData['product_id'] ?? null)) {
                $lineData['proposed_name'] = null;
                $lineData['proposed_sku'] = null;
                $lineData['proposed_category'] = null;
            }

            $resolved = $this->resolveLineForSupplier($lineData, $supplier, $locked->complements_item_id);

            // SQLite does not enforce row-level locks. Claim the returned line
            // only while every field used to build the correction is still current.
            $updateQuery = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->where('status', 'returned')
                ->where('quantity_approved', 0);

            foreach ([
                'product_id',
                'complements_item_id',
                'proposed_name',
                'proposed_sku',
                'proposed_category',
                'proposal_status',
                'quantity_delivered',
                'quantity_closed_missing',
                'unit_cost',
                'return_notes',
            ] as $field) {
                $originalValue = $locked->getRawOriginal($field);

                if ($originalValue === null) {
                    $updateQuery->whereNull($field);
                } else {
                    $updateQuery->where($field, $originalValue);
                }
            }

            $updated = $updateQuery->update([
                ...$resolved,
                'return_notes' => null,
                'updated_at' => now(),
            ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'item' => 'La línea cambió mientras se enviaba la corrección. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $locked->refresh();
            $this->recordEvent(
                $delivery,
                $locked,
                'resubmitted',
                (int) $locked->quantity_delivered,
                'El proveedor corrigió y reenvió la línea.',
                $before,
                $this->itemSnapshot($locked)
            );

            $delivery->forceFill(['submitted_at' => now()])->save();
            $this->syncDeliveryStatus($delivery);
        });

        return redirect()->route('supplier.deliveries.show', $delivery)
            ->with('status', 'La línea corregida fue enviada nuevamente para revisión.');
    }

    public function adminIndex(Request $request): View
    {
        $filters = $this->validatedAdminFilters($request);

        $deliveries = $this->deliveryQuery($filters)
            ->with(['supplier:id,name'])
            ->withCount('items')
            ->latest('submitted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('supplier-deliveries.index', [
            'deliveries' => $deliveries,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function adminExport(Request $request): StreamedResponse
    {
        $filters = $this->validatedAdminFilters($request);

        $deliveries = $this->deliveryQuery($filters)
            ->with([
                'supplier:id,name',
                'submittedBy:id,name,username',
                'items' => fn ($query) => $query
                    ->with(['product:id,sku,name'])
                    ->withActiveComplementaryUnits()
                    ->orderBy('id'),
            ])
            ->lazyById(100);

        return response()->streamDownload(function () use ($deliveries): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            // UTF-8 BOM and semicolon delimiter support common Spanish Excel settings.
            fwrite($stream, "\xEF\xBB\xBF");

            fputcsv($stream, [
                'Fecha y hora de envío',
                'Proveedor',
                'Referencia de entrega',
                'Estado de entrega',
                'SKU',
                'Producto',
                'SKU propuesto',
                'Producto propuesto',
                'Categoría propuesta',
                'Estado de propuesta',
                'Estado de línea',
                'Unidades entregadas',
                'Unidades aprobadas',
                'Unidades cerradas como faltantes',
                'Unidades complementarias activas',
                'Unidades pendientes',
                'Costo unitario',
                'Costo de unidades aprobadas',
                'Responsable del envío',
                'Observación de entrega',
                'Motivo de devolución',
            ], ';', '"', '');

            foreach ($deliveries as $delivery) {
                foreach ($delivery->items as $item) {
                    $unitCost = (float) $item->unit_cost;
                    $approvedQuantity = (int) $item->quantity_approved;
                    $approvedCostCents = (int) round($unitCost * 100) * $approvedQuantity;
                    $approvedCost = intdiv($approvedCostCents, 100).'.'.str_pad(
                        (string) ($approvedCostCents % 100),
                        2,
                        '0',
                        STR_PAD_LEFT
                    );

                    fputcsv($stream, [
                        $delivery->submitted_at?->format('d/m/Y H:i') ?? 'Sin fecha',
                        $this->safeCsvText($delivery->supplier?->name),
                        $this->safeCsvText($delivery->reference ?: 'Entrega #'.$delivery->id),
                        $this->deliveryStatusLabel($delivery->status),
                        $this->safeCsvText($item->product?->sku ?? $item->proposed_sku),
                        $this->safeCsvText($item->product?->name ?? $item->proposed_name ?? 'Producto no disponible'),
                        $this->safeCsvText($item->proposed_sku),
                        $this->safeCsvText($item->proposed_name),
                        $this->safeCsvText($item->proposed_category),
                        $this->proposalStatusLabel($item->proposal_status),
                        $this->deliveryLineStatusLabel($item->status),
                        (int) $item->quantity_delivered,
                        $approvedQuantity,
                        (int) $item->quantity_closed_missing,
                        (int) ($item->active_complementary_units ?? 0),
                        $item->quantityPending(),
                        number_format($unitCost, 2, '.', ''),
                        $approvedCost,
                        $this->safeCsvText(
                            $delivery->submittedBy?->name
                                ?? $delivery->submittedBy?->username
                                ?? 'No disponible'
                        ),
                        $this->safeCsvText($delivery->notes),
                        $this->safeCsvText($item->return_notes),
                    ], ';', '"', '');
                }
            }

            fclose($stream);
        }, 'entregas-proveedores-inventario-wm.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{search?: string|null, status?: string|null, supplier_id?: int|string|null, from?: string|null, to?: string|null}
     */
    private function validatedAdminFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'partially_approved', 'approved', 'returned', 'closed'])],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
    }

    private function deliveryQuery(array $filters): Builder
    {
        return SupplierDelivery::query()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['supplier_id'] ?? null, fn ($query, $supplierId) => $query->where('supplier_id', $supplierId))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $pattern = '%'.$search.'%';

                $query->where(function (Builder $searchQuery) use ($pattern): void {
                    $searchQuery->where('reference', 'like', $pattern)
                        ->orWhereHas('supplier', fn (Builder $supplierQuery) => $supplierQuery->where('name', 'like', $pattern))
                        ->orWhereHas('submittedBy', fn (Builder $userQuery) => $userQuery
                            ->where('name', 'like', $pattern)
                            ->orWhere('username', 'like', $pattern))
                        ->orWhereHas('items.product', fn (Builder $productQuery) => $productQuery
                            ->where('sku', 'like', $pattern)
                            ->orWhere('name', 'like', $pattern))
                        ->orWhereHas('items', fn (Builder $itemQuery) => $itemQuery
                            ->where('proposed_sku', 'like', $pattern)
                            ->orWhere('proposed_name', 'like', $pattern));
                });
            })
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where(
                'submitted_at',
                '>=',
                Carbon::parse($date)->startOfDay()
            ))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where(
                'submitted_at',
                '<=',
                Carbon::parse($date)->endOfDay()
            ));
    }

    private function deliveryStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente',
            'partially_approved' => 'Aprobación parcial',
            'approved' => 'Aprobada',
            'returned' => 'Devuelta',
            'closed' => 'Cerrada',
            default => 'Desconocido',
        };
    }

    private function deliveryLineStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente',
            'partially_approved' => 'Aprobación parcial',
            'approved' => 'Aprobada',
            'returned' => 'Devuelta',
            'closed' => 'Cerrada',
            default => 'Desconocido',
        };
    }

    private function proposalStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente de aprobación',
            'approved' => 'Aprobada',
            'not_applicable' => 'No aplica',
            'rejected' => 'Rechazada',
            default => 'Desconocido',
        };
    }

    private function safeCsvText(?string $value): string
    {
        $value = (string) ($value ?? '');

        // Prevent spreadsheet formula execution in text supplied by users.
        if (preg_match('/^[\x00-\x20]*[=+@-]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    public function adminShow(SupplierDelivery $delivery): View
    {
        $delivery->load([
            'supplier',
            'submittedBy:id,name,username',
            'items' => fn ($query) => $query->with('product')->withActiveComplementaryUnits(),
            'items.complements.delivery',
            'events.actor',
        ]);

        return view('supplier-deliveries.show', [
            'delivery' => $delivery,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function approveProductProposal(Request $request, SupplierDelivery $delivery, SupplierDeliveryItem $item): RedirectResponse
    {
        abort_unless((int) $item->supplier_delivery_id === (int) $delivery->id, 404);
        abort_unless(
            $item->product_id === null
                && $item->proposal_status === 'pending'
                && $item->status === 'pending',
            409
        );

        $data = $request->validate([
            'sku' => ['required', 'alpha_dash', 'max:64', 'unique:products,sku'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
        ]);

        DB::transaction(function () use ($delivery, $item, $data): void {
            $locked = SupplierDeliveryItem::query()
                ->whereKey($item->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->product_id !== null
                || $locked->proposal_status !== 'pending'
                || $locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'proposal' => 'La propuesta de producto ya fue revisada.',
                ]);
            }

            $category = Category::findOrFail($data['category_id']);
            $product = Product::create([
                'sku' => Str::upper(trim($data['sku'])),
                'name' => $locked->proposed_name,
                'category' => $category->name,
                'category_id' => $category->id,
                'supplier_id' => $delivery->supplier_id,
                'stock' => 0,
                'minimum_stock' => $data['minimum_stock'],
                'buy_price' => $locked->unit_cost,
                'sale_price' => $data['sale_price'],
            ]);

            ProductAudit::create([
                'product_id' => $product->id,
                'sku' => $product->sku,
                'product_name' => $product->name,
                'action' => 'created',
                'changes' => [
                    'sku' => ['old' => null, 'new' => $product->sku],
                    'name' => ['old' => null, 'new' => $product->name],
                    'category' => ['old' => null, 'new' => $category->name],
                    'supplier' => ['old' => null, 'new' => $delivery->supplier->name],
                    'stock' => ['old' => null, 'new' => 0],
                ],
                'changed_by' => $this->currentActor(),
            ]);

            $before = $this->itemSnapshot($locked);
            // lockForUpdate() is not a row lock on SQLite. Only the request
            // that still sees an unlinked, pending proposal may attach a product.
            $updated = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->whereNull('product_id')
                ->where('proposal_status', 'pending')
                ->where('status', 'pending')
                ->update([
                    'product_id' => $product->id,
                    'proposal_status' => 'approved',
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'proposal' => 'La propuesta cambió mientras se aprobaba. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $locked->refresh();
            $this->recordEvent(
                $delivery,
                $locked,
                'product_proposal_approved',
                null,
                'Producto creado en el catálogo con existencia inicial de cero. La cantidad entregada requiere aprobación independiente.',
                $before,
                $this->itemSnapshot($locked)
            );
        });

        return back()->with('status', 'Producto aprobado y agregado al catálogo con stock cero. Ahora puedes aprobar las unidades recibidas.');
    }

    public function approveQuantity(Request $request, SupplierDelivery $delivery, SupplierDeliveryItem $item): RedirectResponse
    {
        abort_unless((int) $item->supplier_delivery_id === (int) $delivery->id, 404);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($delivery, $item, $data): void {
            $locked = SupplierDeliveryItem::query()
                ->whereKey($item->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->product_id === null || $locked->proposal_status === 'pending') {
                throw ValidationException::withMessages([
                    'quantity' => 'Primero debes aprobar la propuesta de producto y vincularla al catálogo.',
                ]);
            }

            if (! in_array($locked->status, ['pending', 'partially_approved'], true)) {
                throw ValidationException::withMessages([
                    'quantity' => 'Esta línea no está disponible para aprobación.',
                ]);
            }

            $quantity = (int) $data['quantity'];
            $pending = $locked->quantityPending();

            if ($quantity > $pending) {
                throw ValidationException::withMessages([
                    'quantity' => "Solo quedan {$pending} unidades pendientes de aprobación.",
                ]);
            }

            $product = Product::query()->whereKey($locked->product_id)->lockForUpdate()->firstOrFail();
            $stockBefore = (int) $product->stock;

            if ($stockBefore > 1000000 - $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'La aprobación superaría el límite máximo de existencias del producto.',
                ]);
            }

            $newApproved = (int) $locked->quantity_approved + $quantity;
            $newPending = $pending - $quantity;
            $nextStatus = $newPending > 0
                ? 'partially_approved'
                : ((int) $locked->quantity_closed_missing > 0 ? 'closed' : 'approved');

            $updated = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->where('status', $locked->status)
                ->where('product_id', $locked->product_id)
                ->where('proposal_status', $locked->proposal_status)
                ->where('quantity_delivered', $locked->quantity_delivered)
                ->where('quantity_approved', $locked->quantity_approved)
                ->where('quantity_closed_missing', $locked->quantity_closed_missing)
                ->whereRaw(
                    "quantity_approved + ? + quantity_closed_missing + COALESCE((SELECT SUM(quantity_delivered) FROM supplier_delivery_items AS complements WHERE complements.complements_item_id = supplier_delivery_items.id AND complements.status <> 'returned'), 0) <= quantity_delivered",
                    [$quantity]
                )
                ->update([
                    'quantity_approved' => $newApproved,
                    'status' => $nextStatus,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => 'La línea cambió mientras se procesaba. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $unitCost = number_format((float) $locked->unit_cost, 2, '.', '');
            $oldCost = number_format((float) $product->buy_price, 2, '.', '');
            $stockUpdated = DB::table('products')
                ->where('id', $product->id)
                ->where('stock', $stockBefore)
                ->where('stock', '<=', 1000000 - $quantity)
                ->increment('stock', $quantity, [
                    'buy_price' => $unitCost,
                    'updated_at' => now(),
                ]);

            if ($stockUpdated !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => 'El stock cambió durante la aprobación. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $movement = new InventoryMovement([
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => $quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockBefore + $quantity,
                'notes' => 'Aprobación de entrega de proveedor #'.$delivery->id
                    .($delivery->reference ? ' · '.$delivery->reference : ''),
                'created_by' => $this->currentActor(),
            ]);

            if (! $movement->save()) {
                throw new RuntimeException('No se pudo registrar el movimiento de la entrega aprobada.');
            }

            if ($oldCost !== $unitCost) {
                ProductAudit::create([
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'product_name' => $product->name,
                    'action' => 'updated',
                    'changes' => ['buy_price' => ['old' => $oldCost, 'new' => $unitCost]],
                    'changed_by' => $this->currentActor(),
                ]);
            }

            $locked->refresh();
            $this->recordEvent(
                $delivery,
                $locked,
                'quantity_approved',
                $quantity,
                trim((string) ($data['notes'] ?? '')) ?: 'Unidades aprobadas por el administrador.',
                ['quantity_approved' => $newApproved - $quantity, 'quantity_pending' => $pending, 'stock_before' => $stockBefore],
                ['quantity_approved' => $newApproved, 'quantity_pending' => $newPending, 'stock_after' => $stockBefore + $quantity]
            );
            $this->syncDeliveryStatus($delivery);
        });

        return back()->with('status', 'Unidades aprobadas. El stock y el historial de movimientos se actualizaron.');
    }

    public function returnItem(Request $request, SupplierDelivery $delivery, SupplierDeliveryItem $item): RedirectResponse
    {
        abort_unless((int) $item->supplier_delivery_id === (int) $delivery->id, 404);

        $data = $request->validate([
            'notes' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        DB::transaction(function () use ($delivery, $item, $data): void {
            $locked = SupplierDeliveryItem::query()
                ->whereKey($item->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->quantity_approved > 0
                || $locked->complementaryItems()->exists()
                || ! in_array($locked->status, ['pending', 'returned'], true)) {
                throw ValidationException::withMessages([
                    'item' => 'Una línea con unidades aprobadas, entregas complementarias o cerrada no se puede devolver para corrección.',
                ]);
            }

            $before = $this->itemSnapshot($locked);
            $notes = trim($data['notes']);

            // SQLite does not enforce row-level locks. Compare the state read above
            // and ensure no complementary delivery appeared before changing the line.
            $updated = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->where('status', $locked->status)
                ->where('quantity_delivered', $locked->quantity_delivered)
                ->where('quantity_approved', $locked->quantity_approved)
                ->where('quantity_closed_missing', $locked->quantity_closed_missing)
                ->where('proposal_status', $locked->proposal_status)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('supplier_delivery_items as complements')
                        ->whereColumn('complements.complements_item_id', 'supplier_delivery_items.id');
                })
                ->update([
                    'status' => 'returned',
                    'return_notes' => $notes,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'item' => 'La línea cambió mientras se procesaba. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $locked->refresh();
            $this->recordEvent(
                $delivery,
                $locked,
                'returned_for_correction',
                null,
                $notes,
                $before,
                $this->itemSnapshot($locked)
            );
            $this->syncDeliveryStatus($delivery);
        });

        return back()->with('status', 'La línea fue devuelta al proveedor con observaciones. No se modificó el stock.');
    }

    public function closeMissing(Request $request, SupplierDelivery $delivery, SupplierDeliveryItem $item): RedirectResponse
    {
        abort_unless((int) $item->supplier_delivery_id === (int) $delivery->id, 404);

        $data = $request->validate([
            'notes' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        DB::transaction(function () use ($delivery, $item, $data): void {
            $locked = SupplierDeliveryItem::query()
                ->whereKey($item->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            $toClose = $locked->quantityToDeliver();

            if ($toClose < 1 || ! in_array($locked->status, ['pending', 'partially_approved'], true)) {
                throw ValidationException::withMessages([
                    'item' => 'No hay unidades faltantes disponibles para cerrar en esta línea.',
                ]);
            }

            $before = $this->itemSnapshot($locked);
            $newClosed = (int) $locked->quantity_closed_missing + $toClose;
            $newPending = $locked->quantityPending() - $toClose;
            $nextStatus = $newPending > 0 ? 'partially_approved' : 'closed';
            $notes = trim($data['notes']);

            // Recompute the outstanding quantity in SQL so a newly approved or
            // complementary quantity cannot be closed using a stale calculation.
            $updated = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->where('status', $locked->status)
                ->where('quantity_delivered', $locked->quantity_delivered)
                ->where('quantity_approved', $locked->quantity_approved)
                ->where('quantity_closed_missing', $locked->quantity_closed_missing)
                ->where('proposal_status', $locked->proposal_status)
                ->whereRaw(
                    'quantity_delivered - quantity_approved - quantity_closed_missing
                        - COALESCE((
                            SELECT SUM(quantity_delivered)
                            FROM supplier_delivery_items AS complements
                            WHERE complements.complements_item_id = supplier_delivery_items.id
                                AND complements.status <> ?
                        ), 0) = ?',
                    ['returned', $toClose]
                )
                ->update([
                    'quantity_closed_missing' => $newClosed,
                    'status' => $nextStatus,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'item' => 'La línea cambió mientras se cerraban las unidades faltantes. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $locked->refresh();
            $this->recordEvent(
                $delivery,
                $locked,
                'shortage_closed',
                $toClose,
                $notes,
                $before,
                $this->itemSnapshot($locked)
            );
            $this->syncDeliveryStatus($delivery);
        });

        return back()->with('status', 'Las unidades faltantes se cerraron como no entregadas. El motivo quedó en el historial.');
    }

    private function validatedSubmission(Request $request): array
    {
        // Ignore untouched optional rows while keeping partially filled rows for validation errors.
        $request->merge([
            'items' => collect($request->input('items', []))
                ->filter(function ($line): bool {
                    if (! is_array($line)) {
                        return false;
                    }

                    foreach ([
                        'product_id',
                        'complements_item_id',
                        'proposed_name',
                        'proposed_sku',
                        'proposed_category',
                        'quantity_delivered',
                        'unit_cost',
                    ] as $field) {
                        if (filled($line[$field] ?? null)) {
                            return true;
                        }
                    }

                    return false;
                })
                ->values()
                ->all(),
        ]);

        return $request->validate([
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.complements_item_id' => ['nullable', 'integer', 'exists:supplier_delivery_items,id'],
            'items.*.proposed_name' => ['nullable', 'string', 'max:150'],
            'items.*.proposed_sku' => ['nullable', 'alpha_dash', 'max:64'],
            'items.*.proposed_category' => ['nullable', 'string', 'max:100'],
            'items.*.quantity_delivered' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ]);
    }

    private function validatedLine(Request $request): array
    {
        return $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'proposed_name' => ['nullable', 'string', 'max:150'],
            'proposed_sku' => ['nullable', 'alpha_dash', 'max:64'],
            'proposed_category' => ['nullable', 'string', 'max:100'],
            'quantity_delivered' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_cost' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ]);
    }

    private function resolveLineForSupplier(array $line, Supplier $supplier, ?int $fixedComplementId = null): array
    {
        $productId = filled($line['product_id'] ?? null) ? (int) $line['product_id'] : null;
        $complementId = $fixedComplementId ?? (filled($line['complements_item_id'] ?? null)
            ? (int) $line['complements_item_id']
            : null);
        $proposedName = trim((string) ($line['proposed_name'] ?? ''));
        $proposedSku = Str::upper(trim((string) ($line['proposed_sku'] ?? '')));
        $proposedCategory = trim((string) ($line['proposed_category'] ?? ''));

        if ($complementId !== null) {
            $parent = SupplierDeliveryItem::query()
                ->whereKey($complementId)
                ->whereHas('delivery', fn ($query) => $query->where('supplier_id', $supplier->id))
                ->with('product')
                ->firstOrFail();

            if ($parent->complements_item_id !== null
                || $parent->product_id === null
                || ! in_array($parent->status, ['pending', 'partially_approved'], true)
                || $parent->quantityToDeliver() < (int) $line['quantity_delivered']) {
                throw ValidationException::withMessages([
                    'items' => 'La entrega complementaria supera las unidades faltantes disponibles o el producto aún no está aprobado.',
                ]);
            }

            $productId = (int) $parent->product_id;
            $proposedName = '';
            $proposedSku = '';
            $proposedCategory = '';
        } elseif ($productId !== null) {
            if ($proposedName !== '' || $proposedSku !== '' || $proposedCategory !== '') {
                throw ValidationException::withMessages([
                    'items' => 'Usa un producto del catálogo o completa una propuesta nueva, no ambos.',
                ]);
            }

            $product = Product::query()->findOrFail($productId);

            if ($product->supplier_id !== null && (int) $product->supplier_id !== (int) $supplier->id) {
                throw ValidationException::withMessages([
                    'items' => 'Solo puedes reportar productos vinculados a tu proveedor o productos generales del catálogo.',
                ]);
            }
        } else {
            if ($proposedName === '' || $proposedCategory === '') {
                throw ValidationException::withMessages([
                    'items' => 'Selecciona un producto del catálogo, una entrega complementaria o completa el nombre y la categoría del producto propuesto.',
                ]);
            }

            if ($proposedSku !== '' && Product::query()->where('sku', $proposedSku)->exists()) {
                throw ValidationException::withMessages([
                    'items' => "El SKU {$proposedSku} ya existe en el catálogo. Selecciona el producto existente o utiliza otro código.",
                ]);
            }
        }

        return [
            'product_id' => $productId,
            'complements_item_id' => $complementId,
            'proposed_name' => $productId === null ? $proposedName : null,
            'proposed_sku' => $productId === null && $proposedSku !== '' ? $proposedSku : null,
            'proposed_category' => $productId === null ? $proposedCategory : null,
            'proposal_status' => $productId === null ? 'pending' : 'not_applicable',
            'quantity_delivered' => (int) $line['quantity_delivered'],
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => $line['unit_cost'],
            'status' => 'pending',
            'return_notes' => null,
        ];
    }

    private function currentSupplier(): Supplier
    {
        $supplierId = session('inventory_supplier_id');

        abort_unless(is_numeric($supplierId) && (int) $supplierId > 0, 403);

        return Supplier::query()->findOrFail((int) $supplierId);
    }

    private function assertSupplierOwns(SupplierDelivery $delivery): void
    {
        abort_unless((int) $delivery->supplier_id === (int) session('inventory_supplier_id'), 404);
    }

    private function currentActor(): string
    {
        return (string) session('inventory_username', config('inventory.admin_username', 'admin'));
    }

    private function recordEvent(
        SupplierDelivery $delivery,
        ?SupplierDeliveryItem $item,
        string $action,
        ?int $quantity,
        ?string $notes,
        ?array $before,
        ?array $after
    ): void {
        SupplierDeliveryEvent::create([
            'supplier_delivery_id' => $delivery->id,
            'supplier_delivery_item_id' => $item?->id,
            'actor_user_id' => session('inventory_user_id') ?: null,
            'actor_name' => $this->currentActor(),
            'actor_role' => (string) session('inventory_role', 'admin'),
            'action' => $action,
            'quantity' => $quantity,
            'notes' => $notes,
            'before_data' => $before,
            'after_data' => $after,
            'created_at' => now(),
        ]);
    }

    private function itemSnapshot(SupplierDeliveryItem $item): array
    {
        return [
            'product_id' => $item->product_id,
            'proposed_name' => $item->proposed_name,
            'proposed_sku' => $item->proposed_sku,
            'proposed_category' => $item->proposed_category,
            'proposal_status' => $item->proposal_status,
            'quantity_delivered' => (int) $item->quantity_delivered,
            'quantity_approved' => (int) $item->quantity_approved,
            'quantity_closed_missing' => (int) $item->quantity_closed_missing,
            'status' => $item->status,
        ];
    }

    private function syncDeliveryStatus(SupplierDelivery $delivery): void
    {
        $delivery->load([
            'items:id,supplier_delivery_id,complements_item_id',
        ]);

        $parentIds = $delivery->items
            ->pluck('complements_item_id')
            ->filter()
            ->unique()
            ->values();

        $affectedDeliveryIds = collect([$delivery->id]);

        if ($parentIds->isNotEmpty()) {
            // Resolve every distinct parent in one query. The previous loop
            // reloaded the same parent and its complementary items for each line.
            $parents = SupplierDeliveryItem::query()
                ->whereIn('id', $parentIds)
                ->withSum([
                    'complementaryItems as active_complementary_approved_units' => fn ($query) => $query
                        ->where('status', '<>', 'returned'),
                ], 'quantity_approved')
                ->withSum([
                    'complementaryItems as active_complementary_closed_units' => fn ($query) => $query
                        ->where('status', '<>', 'returned'),
                ], 'quantity_closed_missing')
                ->get([
                    'id',
                    'supplier_delivery_id',
                    'quantity_delivered',
                    'quantity_approved',
                    'quantity_closed_missing',
                ]);

            foreach ($parents as $parent) {
                $accepted = (int) $parent->quantity_approved
                    + (int) $parent->active_complementary_approved_units;
                $closed = (int) $parent->quantity_closed_missing
                    + (int) $parent->active_complementary_closed_units;

                $parentStatus = $accepted + $closed >= (int) $parent->quantity_delivered
                    ? ($closed > 0 ? 'closed' : 'approved')
                    : ($accepted > 0 ? 'partially_approved' : 'pending');

                $parent->forceFill(['status' => $parentStatus])->save();
                $affectedDeliveryIds->push($parent->supplier_delivery_id);
            }
        }

        $deliveryIds = $affectedDeliveryIds->unique()->values();

        // Aggregate all line states together instead of issuing one status
        // query for each affected delivery header.
        $summaries = DB::table('supplier_delivery_items')
            ->whereIn('supplier_delivery_id', $deliveryIds)
            ->select('supplier_delivery_id')
            ->selectRaw('COUNT(*) AS total_items')
            ->selectRaw("SUM(CASE WHEN status IN ('approved', 'closed') THEN 1 ELSE 0 END) AS completed_items")
            ->selectRaw("SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_items")
            ->selectRaw("SUM(CASE WHEN status IN ('approved', 'partially_approved', 'closed') THEN 1 ELSE 0 END) AS started_items")
            ->selectRaw("SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) AS returned_items")
            ->groupBy('supplier_delivery_id')
            ->get()
            ->keyBy('supplier_delivery_id');

        foreach ($deliveryIds as $deliveryId) {
            $summary = $summaries->get($deliveryId);

            if ($summary === null) {
                $status = 'pending';
            } elseif ((int) $summary->completed_items === (int) $summary->total_items) {
                $status = (int) $summary->closed_items > 0 ? 'closed' : 'approved';
            } elseif ((int) $summary->started_items > 0) {
                $status = 'partially_approved';
            } elseif ((int) $summary->returned_items === (int) $summary->total_items) {
                $status = 'returned';
            } else {
                $status = 'pending';
            }

            DB::table('supplier_deliveries')
                ->where('id', $deliveryId)
                ->update([
                    'status' => $status,
                    'updated_at' => now(),
                ]);
        }
    }
}
