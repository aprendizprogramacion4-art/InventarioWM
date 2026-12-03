<?php

namespace App\Http\Controllers;

use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

class InventoryCountController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $counts = InventoryCount::query()
            ->when($filters['search'] ?? null, function ($query, $search): void {
                $query->where(function ($nestedQuery) use ($search): void {
                    $nestedQuery->where('sku', 'like', "%{$search}%")
                        ->orWhere('product_name', 'like', "%{$search}%")
                        ->orWhere('counted_by', 'like', "%{$search}%");
                });
            })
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
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $selectedProductId = old('product_id');
        $selectedProduct = is_scalar($selectedProductId)
            && is_numeric($selectedProductId)
            && (int) $selectedProductId > 0
                ? Product::query()->select(['id', 'name', 'sku', 'stock'])->find((int) $selectedProductId)
                : null;

        return view('stock-count.index', [
            'counts' => $counts,
            'filters' => $filters,
            'selectedProduct' => $selectedProduct,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'notes' => trim((string) $request->input('notes', '')) ?: null,
        ]);

        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'stock_counted' => ['required', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:450'],
        ]);

        $result = DB::transaction(function () use ($data): array {
            $product = Product::query()
                ->whereKey($data['product_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $stockBefore = (int) $product->stock;
            $stockCounted = (int) $data['stock_counted'];
            $difference = $stockCounted - $stockBefore;
            $actor = (string) session(
                'inventory_username',
                config('inventory.admin_username', 'admin')
            );

            if ($difference !== 0) {
                $movement = new InventoryMovement([
                    'product_id' => $product->id,
                    'type' => $difference > 0 ? 'entry' : 'exit',
                    'quantity' => abs($difference),
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockCounted,
                    'notes' => $data['notes']
                        ? 'Ajuste por conteo físico: '.$data['notes']
                        : 'Ajuste por conteo físico',
                    'created_by' => $actor,
                ]);

                if (!$movement->save()) {
                    throw new RuntimeException('No se pudo registrar el ajuste del conteo físico.');
                }

                $product->stock = $stockCounted;

                if (!$product->save()) {
                    throw new RuntimeException('No se pudieron actualizar las existencias después del conteo.');
                }
            }

            $count = new InventoryCount([
                'product_id' => $product->id,
                'sku' => (string) $product->sku,
                'product_name' => (string) $product->name,
                'stock_before' => $stockBefore,
                'stock_counted' => $stockCounted,
                'difference' => $difference,
                'counted_by' => $actor,
                'notes' => $data['notes'] ?? null,
            ]);

            if (!$count->save()) {
                throw new RuntimeException('No se pudo guardar el registro del conteo físico.');
            }

            return [
                'difference' => $difference,
                'product_name' => (string) $product->name,
            ];
        });

        if ($result['difference'] === 0) {
            $message = 'Conteo registrado para '.$result['product_name'].'. Las existencias coinciden y no se creó un movimiento.';
        } elseif ($result['difference'] > 0) {
            $message = 'Conteo registrado para '.$result['product_name'].': se agregaron '.$result['difference'].' unidades para igualar el inventario físico.';
        } else {
            $message = 'Conteo registrado para '.$result['product_name'].': se descontaron '.abs($result['difference']).' unidades para igualar el inventario físico.';
        }

        return redirect()->route('stock-count.index')->with('status', $message);
    }
}
