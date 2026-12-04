<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class PurchaseOrderController extends Controller
{
    public function index(): View
    {
        $orders = PurchaseOrder::query()
            ->with('supplier:id,name')
            ->withCount('items')
            ->latest()
            ->paginate(15);

        return view('purchases.index', ['orders' => $orders]);
    }

    public function create(): View
    {
        return view('purchases.create', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku', 'buy_price']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'items' => collect($request->input('items', []))
                ->filter(fn ($item) => is_array($item) && filled($item['product_id'] ?? null))
                ->values()
                ->all(),
        ]);

        $request->merge([
            'reference' => trim((string) $request->input('reference', '')) ?: null,
            'notes' => trim((string) $request->input('notes', '')) ?: null,
        ]);

        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:5'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            // Keep the order snapshot within the precision of products.buy_price.
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ]);

        $order = DB::transaction(function () use ($data): PurchaseOrder {
            $order = PurchaseOrder::create([
                'supplier_id' => $data['supplier_id'],
                'status' => 'pending',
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
        });

        return redirect()->route('purchases.show', $order)->with('status', 'Orden de compra creada. Recibe la mercancía cuando llegue.');
    }

    public function show(PurchaseOrder $purchase): View
    {
        $purchase->load(['supplier', 'items.product', 'receipts.items.purchaseOrderItem.product']);

        return view('purchases.show', ['order' => $purchase]);
    }

    public function receive(Request $request, PurchaseOrder $purchase): RedirectResponse
    {
        $data = $request->validate([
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

            if ($order->status === 'received') {
                throw ValidationException::withMessages([
                    'received' => 'Esta orden ya fue recibida por completo.',
                ]);
            }

            $order->load('items');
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
                $movement = new InventoryMovement([
                    'product_id' => $product->id,
                    'type' => 'entry',
                    'quantity' => $quantity,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'notes' => 'Recepción de orden de compra #'.$order->id.($order->reference ? ' · '.$order->reference : ''),
                    'created_by' => $actor,
                ]);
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

                $receipt->items()->create([
                    'purchase_order_item_id' => $item->id,
                    'quantity' => $quantity,
                    'unit_cost' => $item->unit_cost,
                ]);

                $receivedSomething = true;
            }

            if (! $receivedSomething) {
                throw ValidationException::withMessages([
                    'received' => 'Indica al menos una cantidad mayor que cero para registrar la recepción.',
                ]);
            }

            // SQLite trigger migration recalculates the order status after
            // each received-quantity update, keeping it consistent in storage.
        });

        return redirect()->route('purchases.show', $purchase)->with('status', 'Recepción registrada y existencias actualizadas.');
    }
}
