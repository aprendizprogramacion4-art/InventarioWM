<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\LotBalances;
use App\Services\StockReservations;
use App\Services\StockWrite;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryMovementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);

        $query = $this->historyQuery($filters);
        // Reuse the filtered count for pagination and totals across all pages.
        $summary = (clone $query)->reorder()->toBase()
            ->selectRaw("COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END), 0) AS incoming,
                COALESCE(SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END), 0) AS outgoing")
            ->first();
        $total = (int) $summary->total;
        $page = min((int) ($filters['page'] ?? 1), max(1, (int) ceil($total / 15)));
        unset($filters['page']);
        $movements = $query->with('product:id,name,sku')
            ->paginate(15, page: $page, total: $total)
            ->appends($filters);

        $selectedProduct = isset($filters['product_id'])
            ? Product::query()->select(['id', 'name', 'sku', 'stock'])->find($filters['product_id'])
            : null;

        return view('movements.index', [
            'movements' => $movements,
            'incoming' => (int) $summary->incoming,
            'outgoing' => (int) $summary->outgoing,
            'selectedProduct' => $selectedProduct,
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $movements = $this->historyQuery($this->validatedFilters($request))
            ->toBase()
            ->leftJoin('products', 'products.id', '=', 'inventory_movements.product_id')
            ->select([
                'inventory_movements.created_at',
                'products.sku',
                'products.name as product_name',
                'products.category',
                'inventory_movements.type',
                'inventory_movements.quantity',
                'inventory_movements.stock_before',
                'inventory_movements.stock_after',
                'inventory_movements.notes',
                'inventory_movements.reason',
                'inventory_movements.lot',
                'inventory_movements.expires_on',
                'inventory_movements.created_by',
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
                    $this->safeCsvText(InventoryMovement::description($movement)),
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

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'type' => ['nullable', 'in:entry,exit'],
            'reason' => ['nullable', Rule::in(array_keys(InventoryMovement::REASONS))],
            'lot' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000000'],
        ], [
            'product_id.*' => 'Selecciona un producto del catálogo.',
            'from.*' => 'Selecciona una fecha inicial válida.',
            'to.date_format' => 'Selecciona una fecha final válida.',
            'to.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'page.*' => 'Selecciona una página válida.',
        ]);
    }

    private function historyQuery(array $filters): Builder
    {
        return InventoryMovement::query()
            ->when($filters['product_id'] ?? null, fn ($query, $productId) => $query->where('inventory_movements.product_id', $productId))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('inventory_movements.type', $type))
            ->when($filters['reason'] ?? null, fn ($query, $reason) => $query->where('inventory_movements.reason', $reason))
            ->when(isset($filters['lot']), fn ($query) => $query->where('inventory_movements.lot', $filters['lot']))
            // Range comparisons keep the created_at index usable.
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where(
                'inventory_movements.created_at',
                '>=',
                Carbon::parse($date)->startOfDay()
            ))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where(
                'inventory_movements.created_at',
                '<',
                Carbon::parse($date)->startOfDay()->addDay()
            ))
            ->orderByDesc('inventory_movements.created_at')
            ->orderByDesc('inventory_movements.id');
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
            'fefo' => ['sometimes', 'boolean'],
            'request_id' => ['sometimes', 'uuid'],
            'expected_stock' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['nullable', Rule::in(array_keys(InventoryMovement::REASONS))],
            'lot' => ['nullable', 'required_with:expires_on', 'string', 'max:64'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'type' => ['required', 'in:entry,exit'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['required', 'string', 'max:500'],
        ], [
            'expected_stock.*' => 'Vuelve a seleccionar el producto para actualizar el saldo.',
            'product_id.*' => 'Selecciona un producto de la lista.',
            'quantity.*' => 'Escribe una cantidad entera entre 1 y 1.000.000.',
            'notes.required' => 'Indica el motivo del movimiento.',
            'lot.required_with' => 'Escribe el lote al que corresponde la fecha de vencimiento.',
            'expires_on.date_format' => 'Selecciona una fecha de vencimiento válida.',
        ]);
        if (isset($data['reason']) && (($data['reason'] === 'customer_return') !== ($data['type'] === 'entry'))) {
            return back()->withErrors(['reason' => 'La devolución recibida suma unidades. Las demás causas restan unidades. Revisa el tipo de movimiento.'])->withInput();
        }

        if (($data['reason'] ?? null) === 'supplier_return') {
            return back()->withErrors(['reason' => 'Registra la devolución desde el detalle de la compra para identificar la recepción.']);
        }
        $data['created_by'] = (string) session('inventory_username', config('inventory.admin_username', 'admin'));

        if (! empty($data['fefo']) && ($data['type'] !== 'exit' || isset($data['lot'])
            || in_array($data['reason'] ?? null, ['damage', 'loss', 'expired'], true))) {
            return back()->withErrors(['lot' => 'Usa FEFO solo para salidas de consumo sin lote manual. Para bajas identifica el lote afectado.'])->withInput();
        }

        $requestId = $data['request_id'] ?? null;
        $expectedStock = $data['expected_stock'] ?? null;
        unset($data['request_id'], $data['expected_stock']);

        $allocation = [];
        $error = StockWrite::run(function () use ($data, $requestId, $expectedStock, &$allocation) {
            $product = Product::query()->whereKey($data['product_id'])->lockForUpdate()->firstOrFail();

            if ($requestId !== null && InventoryMovement::where('request_id', $requestId)->exists()) {
                return 'Este formulario ya se procesó. Revisa el historial antes de registrar otro movimiento.';
            }

            if ($expectedStock !== null && (int) $expectedStock !== $product->stock) {
                return "Las existencias cambiaron de {$expectedStock} a {$product->stock}. Revisa el nuevo saldo y confirma otra vez.";
            }

            if ($data['type'] === 'exit' && $product->stock < $data['quantity']) {
                return 'Stock insuficiente para '.$product->name.'.';
            }

            if ($data['type'] === 'exit' && $product->stock - $data['quantity'] < StockReservations::held($product->id)) {
                return 'La salida consumiría unidades reservadas. Consulta Reservas internas antes de continuar.';
            }

            if (isset($data['lot'])) {
                $data['expires_on'] = InventoryMovement::checkLot($product->id, $data['lot'], $data['expires_on'] ?? null,
                    $data['type'] === 'exit' ? (int) $data['quantity'] : 0);
            }
            $stockBefore = (int) $product->stock;
            $stockAfter = $data['type'] === 'entry'
                ? $stockBefore + $data['quantity']
                : $stockBefore - $data['quantity'];

            if ($stockAfter > 1000000) {
                return 'El movimiento supera el límite máximo permitido de existencias.';
            }

            $parts = ! empty($data['fefo'])
                ? LotBalances::allocate($product->id, (int) $data['quantity'], $stockBefore)
                : [[]];
            if (! $parts) {
                return 'Revisa los saldos por lote. FEFO necesita suficientes unidades con fecha vigente y sin diferencias.';
            }
            $allocation = ! empty($data['fefo']) ? $parts : [];
            unset($data['fefo']);
            foreach ($parts as $index => $part) {
                $row = $part + $data;
                $next = $data['type'] === 'entry' ? $stockAfter : $stockBefore - $row['quantity'];
                if (DB::table('products')->where('id', $product->id)->where('stock', $stockBefore)
                    ->update(['stock' => $next, 'updated_at' => now()]) !== 1) {
                    $message = 'Las existencias cambiaron mientras se registraba el movimiento. Actualiza la página e inténtalo nuevamente.';
                    if ($index === 0) {
                        return $message;
                    }

                    // A later conflict must also roll back the earlier FEFO allocations.
                    throw ValidationException::withMessages(['quantity' => $message]);
                }

                $movement = new InventoryMovement($row + ['stock_before' => $stockBefore, 'stock_after' => $next]);
                if ($index === 0 && $requestId !== null) {
                    $movement->request_id = $requestId;
                }
                if (! $movement->save()) {
                    throw new RuntimeException('No se pudo registrar el movimiento de inventario.');
                }
                $stockBefore = $next;
            }

            return null;
        }, movement: true);

        if ($error) {
            return back()->withErrors(['quantity' => $error])->withInput();
        }

        $status = 'Movimiento de inventario registrado.';
        if ($allocation) {
            $status .= ' FEFO · '.collect($allocation)->map(fn ($part) => $part['lot'].' ('.$part['quantity'].')')->implode(', ');
        }

        return redirect()->route('dashboard')->with('status', $status);
    }
}
