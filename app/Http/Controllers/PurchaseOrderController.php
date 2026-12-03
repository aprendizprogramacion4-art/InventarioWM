<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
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
        $purchase->load(['supplier', 'items.product']);

        return view('purchases.show', ['order' => $purchase]);
    }

    public function receive(Request $request, PurchaseOrder $purchase): RedirectResponse
    {
        $data = $request->validate([
            'received' => ['required', 'array'],
            'received.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($purchase, $data): void {
            $order = PurchaseOrder::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $order->load('items');

            $receivedSomething = false;
            foreach ($order->items as $item) {
                $quantity = (int) ($data['received'][$item->id] ?? 0);
                if ($quantity === 0) {
                    continue;
                }

                $remaining = (int) $item->quantity - (int) $item->quantity_received;
                if ($quantity > $remaining) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'received.'.$item->id => 'La cantidad supera las unidades pendientes de este producto.',
                    ]);
                }

                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                $before = (int) $product->stock;
                $after = $before + $quantity;
                if ($after > 1000000) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'received.'.$item->id => 'La recepción supera el límite máximo de existencias.',
                    ]);
                }

                $movement = new InventoryMovement([
                    'product_id' => $product->id,
                    'type' => 'entry',
                    'quantity' => $quantity,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'notes' => 'Recepción de orden de compra #'.$order->id.($order->reference ? ' · '.$order->reference : ''),
                    'created_by' => (string) session('inventory_username', config('inventory.admin_username', 'admin')),
                ]);

                if (!$movement->save()) {
                    throw new RuntimeException('No se pudo registrar el movimiento de recepción.');
                }

                $product->stock = $after;
                $product->buy_price = $item->unit_cost;
                if (!$product->save()) {
                    throw new RuntimeException('No se pudo actualizar el producto recibido.');
                }

                $item->quantity_received += $quantity;
                if (!$item->save()) {
                    throw new RuntimeException('No se pudo actualizar el detalle de la orden.');
                }
                $receivedSomething = true;
            }

            if (!$receivedSomething) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'received' => 'Indica al menos una cantidad mayor que cero para registrar la recepción.',
                ]);
            }

            $allReceived = $order->items->every(
                fn ($item): bool => (int) $item->quantity_received >= (int) $item->quantity
            );
            $order->status = $allReceived ? 'received' : 'partially_received';
            $order->save();
        });

        return redirect()->route('purchases.show', $purchase)->with('status', 'Recepción registrada y existencias actualizadas.');
    }
}
