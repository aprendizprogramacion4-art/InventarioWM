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
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'type' => ['nullable', 'in:entry,exit'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $movements = DB::table('inventory_movements as movements')
            ->leftJoin('products', 'products.id', '=', 'movements.product_id')
            ->when($filters['product_id'] ?? null, fn ($query, $productId) => $query->where('movements.product_id', $productId))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('movements.type', $type))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where(
                'movements.created_at',
                '>=',
                Carbon::parse($date)->startOfDay()
            ))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where(
                'movements.created_at',
                '<=',
                Carbon::parse($date)->endOfDay()
            ))
            ->orderByDesc('movements.created_at')
            ->orderByDesc('movements.id')
            ->select([
                'movements.created_at',
                'products.sku',
                'products.name as product_name',
                'products.category',
                'movements.type',
                'movements.quantity',
                'movements.stock_before',
                'movements.stock_after',
                'movements.notes',
                'movements.created_by',
            ]);

        return response()->streamDownload(function () use ($movements): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            // UTF-8 BOM and semicolon delimiter support common Spanish Excel settings.
            fwrite($stream, "\xEF\xBB\xBF");

            fputcsv($stream, [
                'Fecha y hora',
                'SKU',
                'Producto',
                'Categoría',
                'Tipo de movimiento',
                'Cantidad',
                'Saldo anterior',
                'Saldo posterior',
                'Motivo / observación',
                'Responsable',
            ], ';', '"', '');

            foreach ($movements->cursor() as $movement) {
                fputcsv($stream, [
                    Carbon::parse($movement->created_at)->format('d/m/Y H:i'),
                    $this->safeCsvText($movement->sku),
                    $this->safeCsvText($movement->product_name),
                    $this->safeCsvText($movement->category),
                    $movement->type === 'entry' ? 'Entrada' : 'Salida',
                    (int) $movement->quantity,
                    $movement->stock_before === null ? 'No disponible' : (int) $movement->stock_before,
                    $movement->stock_after === null ? 'No disponible' : (int) $movement->stock_after,
                    $this->safeCsvText($movement->notes),
                    $this->safeCsvText($movement->created_by ?: 'Histórico anterior'),
                ], ';', '"', '');
            }

            fclose($stream);
        }, 'movimientos-inventario-wm.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeCsvText(?string $value): string
    {
        $value = (string) ($value ?? '');

        // Prevent spreadsheet formula execution in text imported from users.
        if (preg_match('/^[\x00-\x20]*[=+@-]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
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
            $product = Product::query()->whereKey($data['product_id'])->lockForUpdate()->firstOrFail();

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

            // SQLite does not provide row-level locks for lockForUpdate().
            // Compare-and-swap ensures the stock still matches the value read
            // above before this request reserves the new balance.
            $stockUpdated = DB::table('products')
                ->where('id', $product->id)
                ->where('stock', $stockBefore)
                ->update([
                    'stock' => $stockAfter,
                    'updated_at' => now(),
                ]);

            if ($stockUpdated !== 1) {
                return 'Las existencias cambiaron mientras se registraba el movimiento. Actualiza la página e inténtalo nuevamente.';
            }

            // Keep the stock update and immutable ledger entry in one
            // transaction: a failed movement insert rolls the stock back.
            $movement = new InventoryMovement([
                ...$data,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
            ]);

            if (! $movement->save()) {
                throw new RuntimeException('No se pudo registrar el movimiento de inventario.');
            }

            return null;
        }, attempts: 3);

        if ($error) {
            return back()->withErrors(['quantity' => $error])->withInput();
        }

        return redirect()->route('dashboard')->with('status', 'Movimiento de inventario registrado.');
    }
}
