<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

class InventoryMovementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'type' => ['nullable', 'in:entry,exit'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $movements = InventoryMovement::query()
            ->with('product:id,name')
            ->when($filters['product_id'] ?? null, fn ($query, $productId) => $query->where('product_id', $productId))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            // Range comparisons keep the created_at index usable; whereDate()
            // wraps the column in a SQL function and can prevent index usage.
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where(
                'created_at',
                '>=',
                Carbon::parse($date)->startOfDay()
            ))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where(
                'created_at',
                '<=',
                Carbon::parse($date)->endOfDay()
            ))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $selectedProduct = isset($filters['product_id'])
            ? Product::query()->select(['id', 'name', 'sku', 'stock'])->find($filters['product_id'])
            : null;

        return view('movements.index', [
            'movements' => $movements,
            'selectedProduct' => $selectedProduct,
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'type' => ['required', 'in:entry,exit'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['required', 'string', 'max:500'],
        ]);
        $data['created_by'] = (string) session('inventory_username', config('inventory.admin_username', 'admin'));

        $error = DB::transaction(function () use ($data) {
            $product = Product::whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            if ($data['type'] === 'exit' && $product->stock < $data['quantity']) {
                return 'Stock insuficiente para '.$product->name.'.';
            }

            $stockBefore = (int) $product->stock;
            $stockAfter = $data['type'] === 'entry'
                ? $stockBefore + $data['quantity']
                : $stockBefore - $data['quantity'];

            if ($stockAfter > 1000000) {
                return 'El movimiento supera el límite máximo permitido de existencias.';
            }

            $movement = new InventoryMovement([
                ...$data,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
            ]);

            if (!$movement->save()) {
                throw new RuntimeException('No se pudo registrar el movimiento de inventario.');
            }

            $product->stock = $stockAfter;

            if (!$product->save()) {
                throw new RuntimeException('No se pudo actualizar las existencias del producto.');
            }

            return null;
        });

        if ($error) {
            return back()->withErrors(['quantity' => $error])->withInput();
        }

        return redirect()->route('dashboard')->with('status', 'Movimiento de inventario registrado.');
    }
}
