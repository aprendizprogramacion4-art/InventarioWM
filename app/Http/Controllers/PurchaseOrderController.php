<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use App\Models\Supplier;
use App\Services\Replenishment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);

        $orders = $this->applyOrderFilters(PurchaseOrder::query(), $filters)
            ->with('supplier:id,name')
            ->withCount('items')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('purchases.index', [
            'orders' => $orders,
            'late' => PurchaseOrder::whereNull('cancelled_at')->where('status', '!=', 'received')
                ->where('promised_on', '<', today()->toDateString())->count(),
            'agingCount' => PurchaseOrder::whereNull('cancelled_at')->whereIn('status', ['pending', 'partially_received'])
                ->where('created_at', '<', today()->subDays(6))->count(),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);

        $lines = $this->applyOrderFilters(
            DB::table('purchase_orders')
                ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
                ->join('purchase_order_items as items', 'items.purchase_order_id', '=', 'purchase_orders.id')
                ->join('products', 'products.id', '=', 'items.product_id'),
            $filters
        )
            ->when(($filters['product'] ?? '') !== '', function ($builder) use ($filters): void {
                $search = '%'.$filters['product'].'%';

                $builder->where(function ($query) use ($search): void {
                    $query->where('products.name', 'like', $search)
                        ->orWhere('products.sku', 'like', $search);
                });
            })
            ->select([
                'purchase_orders.id as order_id',
                'purchase_orders.reference',
                'suppliers.name as supplier_name',
                'purchase_orders.created_at',
                'purchase_orders.status',
                'purchase_orders.cancelled_at',
                'purchase_orders.created_by',
                'purchase_orders.notes',
                'products.sku',
                'products.name as product_name',
                'products.category',
                'items.quantity',
                'items.quantity_received',
                'items.unit_cost',
            ])
            ->orderByDesc('purchase_orders.created_at')
            ->orderByDesc('purchase_orders.id')
            ->orderBy('products.name');

        return response()->streamDownload(function () use ($lines): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            // UTF-8 BOM and semicolon delimiter improve compatibility with Excel in Spanish locales.
            fwrite($stream, "\xEF\xBB\xBF");

            fputcsv($stream, [
                'Orden',
                'Referencia',
                'Proveedor',
                'Fecha de creación',
                'Estado',
                'Responsable',
                'SKU',
                'Producto',
                'Categoría',
                'Unidades solicitadas',
                'Unidades recibidas',
                'Unidades pendientes',
                'Costo unitario (COP)',
                'Subtotal solicitado (COP)',
                'Observaciones',
            ], ';', '"', '');

            foreach ($lines->cursor() as $line) {
                $quantity = (int) $line->quantity;
                $received = (int) $line->quantity_received;
                $unitCost = (float) $line->unit_cost;

                fputcsv($stream, [
                    (int) $line->order_id,
                    $this->safeCsvText($line->reference),
                    $this->safeCsvText($line->supplier_name),
                    Carbon::parse($line->created_at)->format('d/m/Y H:i'),
                    $line->cancelled_at ? 'Cancelada' : $this->statusLabel($line->status),
                    $this->safeCsvText($line->created_by),
                    $this->safeCsvText($line->sku),
                    $this->safeCsvText($line->product_name),
                    $this->safeCsvText($line->category),
                    $quantity,
                    $received,
                    $line->cancelled_at ? 0 : $quantity - $received,
                    number_format($unitCost, 2, '.', ''),
                    number_format($quantity * $unitCost, 2, '.', ''),
                    $this->safeCsvText($line->notes),
                ], ';', '"', '');
            }

            fclose($stream);
        }, 'ordenes-compra-inventario-wm.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validatedFilters(Request $request): array
    {
        $filters = $request->validate([
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'age' => ['nullable', 'integer', 'in:7,15,30'],
            'status' => ['nullable', 'in:pending,partially_received,received,cancelled'],
            'late' => ['sometimes', 'in:1'],
            'reference' => ['nullable', 'string', 'max:80'],
            'product' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);

        $filters['reference'] = trim((string) ($filters['reference'] ?? ''));
        $filters['product'] = trim((string) ($filters['product'] ?? ''));

        return $filters;
    }

    private function applyOrderFilters($query, array $filters)
    {
        return $query
            ->when($filters['late'] ?? null, fn ($q) => $q->whereNull('purchase_orders.cancelled_at')
                ->where('purchase_orders.status', '!=', 'received')->where('purchase_orders.promised_on', '<', today()->toDateString()))
            ->when($filters['age'] ?? null, fn ($builder, $age) => $builder
                ->whereNull('purchase_orders.cancelled_at')
                ->whereIn('purchase_orders.status', ['pending', 'partially_received'])
                ->where('purchase_orders.created_at', '<', today()->subDays((int) $age - 1)))
            ->when($filters['supplier_id'] ?? null, fn ($builder, $supplierId) => $builder->where('purchase_orders.supplier_id', $supplierId))
            ->when($filters['status'] ?? null, fn ($builder, $status) => $status === 'cancelled'
                ? $builder->whereNotNull('purchase_orders.cancelled_at')
                : $builder->whereNull('purchase_orders.cancelled_at')->where('purchase_orders.status', $status))
            ->when(($filters['reference'] ?? '') !== '', fn ($builder) => $builder->where('purchase_orders.reference', 'like', '%'.$filters['reference'].'%'))
            ->when(($filters['product'] ?? '') !== '', function ($builder) use ($filters): void {
                $search = '%'.$filters['product'].'%';

                $builder->whereExists(function ($query) use ($search): void {
                    $query->selectRaw('1')
                        ->from('purchase_order_items as filter_items')
                        ->join('products as filter_products', 'filter_products.id', '=', 'filter_items.product_id')
                        ->whereColumn('filter_items.purchase_order_id', 'purchase_orders.id')
                        ->where(function ($productQuery) use ($search): void {
                            $productQuery->where('filter_products.name', 'like', $search)
                                ->orWhere('filter_products.sku', 'like', $search);
                        });
                });
            })
            ->when($filters['from'] ?? null, fn ($builder, $date) => $builder->where(
                'purchase_orders.created_at',
                '>=',
                Carbon::parse($date)->startOfDay()
            ))
            ->when($filters['to'] ?? null, fn ($builder, $date) => $builder->where(
                'purchase_orders.created_at',
                '<=',
                Carbon::parse($date)->endOfDay()
            ));
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente',
            'partially_received' => 'Parcialmente recibida',
            'received' => 'Recibida',
            default => $status,
        };
    }

    private function safeCsvText(?string $value): string
    {
        $value = (string) ($value ?? '');

        // Do not allow imported text to be interpreted as a spreadsheet formula.
        if (preg_match('/^[\\x00-\\x20]*[=+@-]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    public function create(Request $request, Replenishment $replenishment): View|RedirectResponse
    {
        $filters = $request->validate([
            'restock' => ['sometimes', 'integer', 'min:1', 'prohibits:group'],
            'group' => ['required_with:products', 'integer', 'exists:suppliers,id'],
            'products' => ['required_with:group', 'array', 'min:1', 'max:5'],
            'products.*' => ['integer', 'distinct', 'min:1'],
        ], ['products.required_with' => 'Marca al menos un producto.', 'products.max' => 'Elige hasta cinco productos por orden.']);
        $id = $filters['restock'] ?? null;
        $group = $filters['group'] ?? null;
        $restock = $id ? $replenishment->forProduct((int) $id) : null;
        $lines = collect($request->session()->getOldInput('items', []))->take(5)
            ->map(fn ($line) => array_filter((array) $line, is_scalar(...)));
        if ($restock && $restock->units_to_order === 0) {
            $message = 'La reposición de '.$restock->name.' ya está cubierta. No se creó ninguna orden.';
            if ($lines->count() > 1 && (int) $request->old('restock') === $restock->id) {
                return redirect()->route('purchases.create')
                    ->withInput([
                        'items' => $lines->slice(1)->values()->all(),
                        'promised_on' => $request->old('promised_on'),
                        'supplier_id' => $request->old('supplier_id'),
                        'reference' => $request->old('reference'),
                        'notes' => $request->old('notes'),
                    ])
                    ->withErrors(['items' => $message.' Revisa los demás productos antes de continuar.']);
            }

            return redirect()->route('workspace.notifications')->with('status', $message);
        }
        if ($restock) {
            $previous = (array) $lines->get(0, []);
            $lines->put(0, [
                'product_id' => $restock->id,
                'quantity' => $request->session()->getOldInput('expected_units') == $restock->units_to_order
                    ? ($previous['quantity'] ?? $restock->units_to_order) : min(1000000, $restock->units_to_order),
                'unit_cost' => $previous['unit_cost'] ?? $restock->buy_price,
            ]);
        }
        if ($group) {
            $products = $replenishment->selected($filters['products']);
            if ($products->count() !== count($filters['products'])
                || $products->contains(fn ($product) => $product->supplier_id != $group || ! $product->units_to_order)) {
                return redirect()->route('purchases.plan', ['supplier' => $group])
                    ->withErrors(['products' => 'Cambió el proveedor o ya se cubrió un faltante. Revisa la selección actual.']);
            }
            $previous = $lines->keyBy('product_id');
            $lines = $products->toBase()->map(function ($product) use ($previous) {
                $line = $previous->get($product->id);
                $unchanged = ($line['expected'] ?? null) == $product->units_to_order;

                return [
                    'product_id' => $product->id,
                    'expected' => $product->units_to_order,
                    'quantity' => $unchanged ? ($line['quantity'] ?? '') : min(1000000, $product->units_to_order),
                    'unit_cost' => $line['unit_cost'] ?? $product->buy_price,
                ];
            });
        }
        $selectedProductIds = $lines
            ->filter(fn ($item): bool => is_array($item))
            ->pluck('product_id')
            ->filter(fn ($id): bool => is_scalar($id) && preg_match('/^\\d+$/', (string) $id) === 1)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->take(5);

        $selectedProducts = $group ? $products->keyBy('id') : Product::query()
            ->whereIn('id', $selectedProductIds)
            ->get(['id', 'name', 'sku', 'stock'])
            ->keyBy('id');

        return view('purchases.create', [
            'suppliers' => Supplier::query()->when($group, fn ($query) => $query->whereKey($group))
                ->orderBy('name')->get(['id', 'name']),
            'selectedProducts' => $selectedProducts,
            'group' => $group,
            'restock' => $restock,
            'pendingOrders' => $restock && $restock->incoming_units > 0
                ? PurchaseOrder::query()->whereNull('cancelled_at')->whereHas('items', fn ($items) => $items
                    ->where('product_id', $restock->id)->whereColumn('quantity_received', '<', 'quantity'))
                    ->with('supplier:id,name')->oldest('id')->limit(5)->get(['id', 'supplier_id'])
                : collect(),
            'lines' => $lines,
        ]);
    }

    public function store(Request $request, Replenishment $replenishment): RedirectResponse
    {
        // Ignore only rows left completely blank. Never discard a quantity or price.
        if (is_array($request->input('items'))) {
            $request->merge([
                'items' => collect($request->input('items'))
                    ->filter(fn ($item) => ! is_array($item) || filled($item['product_id'] ?? null)
                        || filled($item['quantity'] ?? null) || filled($item['unit_cost'] ?? null))
                    ->values()->all(),
            ]);
        }

        $data = $request->validate([
            'restock' => ['sometimes', 'required', 'integer', 'min:1', 'prohibits:group'],
            'group' => ['sometimes', 'required', 'integer', 'same:supplier_id'],
            'items.*.expected' => ['required_with:group', 'integer', 'min:1'],
            'promised_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'expected_units' => ['required_with:restock', 'integer', 'min:1'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:5'],
            'items.*' => ['array'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            // Keep the order snapshot within the precision of products.buy_price.
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ], [
            'promised_on.*' => 'La entrega pactada debe ser hoy o una fecha posterior.',
            'supplier_id.*' => 'Selecciona un proveedor válido.',
            'items.required' => 'Agrega al menos un producto a la compra.',
            'items.*.product_id.distinct' => 'Este producto está repetido. Reúne las unidades en una sola línea.',
            'items.*.product_id.required' => 'Selecciona el producto de esta línea o borra su cantidad y costo.',
            'items.*.quantity.*' => 'Indica una cantidad entera de 1 a 1.000.000.',
            'items.*.unit_cost.*' => 'Indica un costo entre 0 y 99.999.999,99 con hasta dos decimales.',
        ]);

        $order = DB::transaction(function () use ($data, $replenishment): PurchaseOrder {
            if (isset($data['restock'])) {
                $current = $replenishment->forProduct((int) $data['restock']);
                if ((int) $data['items'][0]['product_id'] !== $current->id
                    || (int) $data['expected_units'] !== $current->units_to_order) {
                    throw ValidationException::withMessages([
                        'items' => 'La reposición cambió. Revisa la sugerencia actualizada antes de confirmar.',
                    ]);
                }
            }

            if (isset($data['group'])) {
                $products = $replenishment->selected(array_column($data['items'], 'product_id'))->keyBy('id');
                foreach ($data['items'] as $line) {
                    $product = $products->get((int) $line['product_id']);
                    if (! $product || $product->supplier_id != $data['group']
                        || $product->units_to_order !== (int) $line['expected']) {
                        throw ValidationException::withMessages([
                            'items' => 'Cambió la reposición del grupo. Revisa las cantidades antes de confirmar.',
                        ]);
                    }
                }
            }

            $order = PurchaseOrder::create([
                'supplier_id' => $data['supplier_id'],
                'status' => 'pending',
                'promised_on' => $data['promised_on'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => (string) session('inventory_username', config('inventory.admin_username', 'admin')),
            ]);

            foreach ($data['items'] as $item) {
                $order->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'quantity_received' => 0,
                    'unit_cost' => $item['unit_cost'],
                ]);
            }

            return $order;
        }, attempts: 3);

        return redirect()->route('purchases.show', $order)->with('status', 'Orden de compra creada. Recibe la mercancía cuando llegue.');
    }

    public function show(PurchaseOrder $purchase): View
    {
        $purchase->load(['supplier', 'items.product', 'receipts.items.purchaseOrderItem.product']);

        return view('purchases.show', [
            'order' => $purchase,
            'returned' => DB::table('inventory_movements')->where('type', 'exit')
                ->whereIn('receipt_line_id', DB::table('purchase_order_receipt_items as lines')
                    ->join('purchase_order_receipts as receipts', 'receipts.id', '=', 'lines.purchase_order_receipt_id')
                    ->where('receipts.purchase_order_id', $purchase->id)->select('lines.id'))
                ->selectRaw('receipt_line_id, SUM(quantity) AS units')->groupBy('receipt_line_id')->pluck('units', 'receipt_line_id'),
            'company' => DB::table('workspace_settings')->where('id', 1)->value('company'),
        ]);
    }

    public function receive(Request $request, PurchaseOrder $purchase): RedirectResponse
    {
        $data = $request->validate([
            'lots' => ['sometimes', 'array'],
            'lots.*' => ['nullable', 'string', 'max:64'],
            'expiry' => ['sometimes', 'array'],
            'expiry.*' => ['nullable', 'date_format:Y-m-d'],
            'received_before' => ['required', 'integer', 'min:0'],
            'received' => ['required', 'array'],
            'received.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($purchase, $data): void {
            // Retain row locks for database engines that support them. The
            // conditional updates below also protect SQLite, where
            // lockForUpdate() does not provide row-level locking.
            $order = PurchaseOrder::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->cancelled_at) {
                throw ValidationException::withMessages(['received' => 'No se puede recibir una orden cancelada.']);
            }

            if ($order->status === 'received') {
                throw ValidationException::withMessages([
                    'received' => 'Esta orden ya fue recibida por completo.',
                ]);
            }

            $order->load('items');
            // Receipt quantities only increase. Check the version the user saw
            // inside the same transaction that reserves the remaining units.
            if ((int) $data['received_before'] !== (int) $order->items->sum('quantity_received')) {
                throw ValidationException::withMessages([
                    'received_before' => 'Ya se registró otra recepción. Revisa el historial y los pendientes antes de ingresar nuevas cantidades.',
                ]);
            }

            if (array_diff(array_keys($data['received']), $order->items->modelKeys())) {
                throw ValidationException::withMessages([
                    'received' => 'Hay productos que no pertenecen a esta orden. Actualiza la página.',
                ]);
            }

            $actor = (string) session('inventory_username', config('inventory.admin_username', 'admin'));
            $receiptAt = now();
            $requestedItems = $order->items->filter(
                fn ($item): bool => (int) ($data['received'][$item->id] ?? 0) > 0
            );

            if ($requestedItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'received' => 'Indica al menos una cantidad mayor que cero para registrar la recepción.',
                ]);
            }

            // Store each receipt as a separate, immutable event. This makes
            // date-based purchase reports accurate even for partial receipts.
            $receipt = PurchaseOrderReceipt::create([
                'purchase_order_id' => $order->id,
                'received_by' => $actor,
                'received_at' => $receiptAt,
            ]);
            $receivedSomething = false;

            foreach ($order->items as $item) {
                $quantity = (int) ($data['received'][$item->id] ?? 0);

                if ($quantity === 0) {
                    continue;
                }

                $alreadyReceived = (int) $item->quantity_received;
                $remaining = (int) $item->quantity - $alreadyReceived;

                if ($quantity > $remaining) {
                    throw ValidationException::withMessages([
                        'received.'.$item->id => 'La cantidad supera las unidades pendientes de este producto.',
                    ]);
                }

                // Compare-and-swap prevents two requests from consuming the
                // same remaining units, even when SQLite ignores row locks.
                $reserved = DB::table('purchase_order_items')
                    ->where('id', $item->id)
                    ->where('purchase_order_id', $order->id)
                    ->where('quantity_received', $alreadyReceived)
                    ->whereRaw('quantity_received + ? <= quantity', [$quantity])
                    ->increment('quantity_received', $quantity, ['updated_at' => now()]);

                if ($reserved !== 1) {
                    throw ValidationException::withMessages([
                        'received.'.$item->id => 'La orden cambió mientras se procesaba la recepción. Actualiza la página e inténtalo nuevamente.',
                    ]);
                }

                $product = Product::query()
                    ->whereKey($item->product_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $before = (int) $product->stock;

                // The conditional stock update avoids lost updates between
                // receipts from different orders for the same product.
                $updatedBuyPrice = number_format((float) $item->unit_cost, 2, '.', '');
                $previousBuyPrice = number_format((float) $product->buy_price, 2, '.', '');

                $stockUpdated = DB::table('products')
                    ->where('id', $product->id)
                    ->where('stock', $before)
                    ->where('stock', '<=', 1000000 - $quantity)
                    ->increment('stock', $quantity, [
                        'buy_price' => $updatedBuyPrice,
                        'updated_at' => now(),
                    ]);

                if ($stockUpdated !== 1) {
                    throw ValidationException::withMessages([
                        'received.'.$item->id => 'El stock cambió o alcanzó su límite máximo. Actualiza la página y verifica las existencias antes de recibir.',
                    ]);
                }

                $after = $before + $quantity;
                $lot = $data['lots'][$item->id] ?? null;
                $expiry = $data['expiry'][$item->id] ?? null;
                if ($expiry && blank($lot)) {
                    throw ValidationException::withMessages(['received' => 'Indica el lote cuando registres un vencimiento.']);
                }
                if (filled($lot)) {
                    $expiry = InventoryMovement::checkLot($product->id, $lot, $expiry);
                }
                $line = $receipt->items()->create([
                    'purchase_order_item_id' => $item->id,
                    'quantity' => $quantity,
                    'unit_cost' => $item->unit_cost,
                ]);

                $movement = new InventoryMovement([
                    'lot' => $lot,
                    'expires_on' => $expiry,
                    'product_id' => $product->id,
                    'type' => 'entry',
                    'quantity' => $quantity,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'notes' => 'Recepción de orden de compra #'.$order->id.($order->reference ? ' · '.$order->reference : ''),
                    'created_by' => $actor,
                ]);
                $movement->receipt_line_id = $line->id;
                $movement->created_at = $receiptAt;
                $movement->updated_at = $receiptAt;

                if (! $movement->save()) {
                    throw new RuntimeException('No se pudo registrar el movimiento de recepción.');
                }

                // Purchase receipts can change the current cost. Preserve that
                // change in the same product audit ledger as manual edits.
                if ($previousBuyPrice !== $updatedBuyPrice) {
                    ProductAudit::create([
                        'product_id' => $product->id,
                        'sku' => (string) $product->sku,
                        'product_name' => (string) $product->name,
                        'action' => 'updated',
                        'changes' => [
                            'buy_price' => [
                                'old' => $previousBuyPrice,
                                'new' => $updatedBuyPrice,
                            ],
                        ],
                        'changed_by' => $actor,
                    ]);
                }

                $receivedSomething = true;
            }

            if (! $receivedSomething) {
                throw ValidationException::withMessages([
                    'received' => 'Indica al menos una cantidad mayor que cero para registrar la recepción.',
                ]);
            }

            // SQLite trigger migration recalculates the order status after
            // each received-quantity update, keeping it consistent in storage.
        }, 3);

        return redirect()->route('purchases.show', $purchase)->with('status', 'Recepción registrada y existencias actualizadas.');
    }
}
