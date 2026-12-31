<?php

namespace App\Http\Controllers;

use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\StockReservations;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryCountController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);

        $counts = $this->countQuery($filters)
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
            'canReviewCounts' => session('inventory_role') === 'admin' || (bool) session('admin_authenticated'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);

        $counts = $this->countQuery($filters)
            ->select([
                'id',
                'created_at',
                'sku',
                'product_name',
                'stock_before',
                'stock_counted',
                'difference',
                'counted_by',
                'notes',
                'status',
                'reviewed_by',
                'reviewed_at',
                'review_notes',
                'stock_before_adjustment',
                'stock_after_adjustment',
            ]);

        return response()->streamDownload(function () use ($counts): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            // UTF-8 BOM and semicolon delimiter support common Spanish Excel settings.
            fwrite($stream, "\xEF\xBB\xBF");

            fputcsv($stream, [
                'Fecha del conteo',
                'SKU',
                'Producto',
                'Stock del sistema al contar',
                'Conteo físico',
                'Diferencia',
                'Estado',
                'Responsable del conteo',
                'Observación del conteo',
                'Fecha de revisión',
                'Revisado por',
                'Stock antes del ajuste',
                'Stock después del ajuste',
                'Observación de revisión',
            ], ';', '"', '');

            foreach ($counts->cursor() as $count) {
                $status = match ($count->status) {
                    'pending' => 'Pendiente',
                    'approved' => 'Aprobado',
                    'rejected' => 'Rechazado',
                    'applied' => 'Histórico aplicado',
                    default => 'Desconocido',
                };

                fputcsv($stream, [
                    $count->created_at?->format('d/m/Y H:i') ?? 'Sin fecha',
                    $this->safeCsvText($count->sku),
                    $this->safeCsvText($count->product_name),
                    (int) $count->stock_before,
                    (int) $count->stock_counted,
                    (int) $count->difference,
                    $status,
                    $this->safeCsvText($count->counted_by),
                    $this->safeCsvText($count->notes),
                    $count->reviewed_at?->format('d/m/Y H:i') ?? 'Sin revisión',
                    $this->safeCsvText($count->reviewed_by),
                    $count->stock_before_adjustment ?? 'No aplicado',
                    $count->stock_after_adjustment ?? 'No aplicado',
                    $this->safeCsvText($count->review_notes),
                ], ';', '"', '');
            }

            fclose($stream);
        }, 'conteos-fisicos-inventario-wm.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{search?: string|null, from?: string|null, to?: string|null, status?: string|null}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,approved,rejected,applied'],
        ]);
    }

    private function countQuery(array $filters)
    {
        return InventoryCount::query()
            ->when($filters['search'] ?? null, function ($query, $search): void {
                $query->where(function ($nestedQuery) use ($search): void {
                    $nestedQuery->where('sku', 'like', "%{$search}%")
                        ->orWhere('product_name', 'like', "%{$search}%")
                        ->orWhere('counted_by', 'like', "%{$search}%")
                        ->orWhere('reviewed_by', 'like', "%{$search}%");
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
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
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

            $hasPendingCount = InventoryCount::query()
                ->where('product_id', $product->id)
                ->where('status', 'pending')
                ->exists();

            if ($hasPendingCount) {
                throw ValidationException::withMessages([
                    'product_id' => 'Este producto ya tiene un conteo pendiente de revisión. Espera a que el administrador lo apruebe o lo rechace.',
                ]);
            }

            $stockBefore = (int) $product->stock;
            $stockCounted = (int) $data['stock_counted'];
            $difference = $stockCounted - $stockBefore;
            $actor = (string) session(
                'inventory_username',
                config('inventory.admin_username', 'admin')
            );

            $count = new InventoryCount([
                'product_id' => $product->id,
                'sku' => (string) $product->sku,
                'product_name' => (string) $product->name,
                'stock_before' => $stockBefore,
                'stock_counted' => $stockCounted,
                'difference' => $difference,
                'counted_by' => $actor,
                'notes' => $data['notes'] ?? null,
                'status' => 'pending',
            ]);

            if (! $count->save()) {
                throw new RuntimeException('No se pudo guardar el registro del conteo físico.');
            }

            return [
                'difference' => $difference,
                'product_name' => (string) $product->name,
            ];
        });

        $message = 'Conteo registrado para '.$result['product_name'].'. Quedó pendiente de aprobación y las existencias no fueron modificadas.';

        return redirect()->route('stock-count.index')->with('status', $message);
    }

    public function approve(Request $request, InventoryCount $count): RedirectResponse
    {
        $request->merge([
            'review_notes' => trim((string) $request->input('review_notes', '')) ?: null,
        ]);

        $data = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:450'],
        ]);

        $result = DB::transaction(function () use ($count, $data): array {
            $lockedCount = InventoryCount::query()
                ->whereKey($count->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCount->status !== 'pending') {
                return ['error' => 'Este conteo ya fue revisado y no puede aprobarse nuevamente.'];
            }

            $product = $lockedCount->product_id
                ? Product::query()->whereKey($lockedCount->product_id)->lockForUpdate()->first()
                : null;

            if (! $product) {
                return ['error' => 'El producto asociado ya no está disponible. No es posible aplicar este ajuste.'];
            }

            $currentStock = (int) $product->stock;
            $adjustedStock = $currentStock + (int) $lockedCount->difference;

            if ($adjustedStock < 0 || $adjustedStock > 1000000) {
                return ['error' => 'No se puede aplicar esta diferencia sobre el stock vigente. Revisa los movimientos posteriores o realiza un nuevo conteo.'];
            }

            if ($adjustedStock < $currentStock && $adjustedStock < StockReservations::held($product->id)) {
                return ['error' => 'El conteo dejaría menos unidades que las reservadas. Revisa las reservas internas antes de aprobar.'];
            }

            $actor = (string) session(
                'inventory_username',
                config('inventory.admin_username', 'admin')
            );
            $reviewedAt = now();

            // SQLite does not provide row-level locks for lockForUpdate().
            // Compare-and-swap ensures the product still has the balance read
            // above before this approval applies its adjustment.
            $stockUpdated = DB::table('products')
                ->where('id', $product->id)
                ->where('stock', $currentStock)
                ->update([
                    'stock' => $adjustedStock,
                    'updated_at' => now(),
                ]);

            if ($stockUpdated !== 1) {
                throw ValidationException::withMessages([
                    'review' => 'El stock cambió mientras se aprobaba el conteo. Actualiza la página y revisa nuevamente las existencias.',
                ]);
            }

            // Only one request may transition this exact pending count into
            // approved. If any reviewed value changed, rollback the stock update.
            $countUpdated = DB::table('inventory_counts')
                ->where('id', $lockedCount->id)
                ->where('product_id', $product->id)
                ->where('status', 'pending')
                ->where('stock_before', $lockedCount->stock_before)
                ->where('stock_counted', $lockedCount->stock_counted)
                ->where('difference', $lockedCount->difference)
                ->update([
                    'status' => 'approved',
                    'reviewed_by' => $actor,
                    'reviewed_at' => $reviewedAt,
                    'review_notes' => $data['review_notes'] ?? null,
                    'stock_before_adjustment' => $currentStock,
                    'stock_after_adjustment' => $adjustedStock,
                ]);

            if ($countUpdated !== 1) {
                throw ValidationException::withMessages([
                    'review' => 'El conteo cambió mientras se revisaba. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            if ((int) $lockedCount->difference !== 0) {
                $movement = new InventoryMovement([
                    'product_id' => $product->id,
                    'type' => $lockedCount->difference > 0 ? 'entry' : 'exit',
                    'quantity' => abs((int) $lockedCount->difference),
                    'stock_before' => $currentStock,
                    'stock_after' => $adjustedStock,
                    'notes' => 'Ajuste por conteo físico #'.$lockedCount->id
                        .($lockedCount->notes ? ': '.$lockedCount->notes : ''),
                    'created_by' => $actor,
                ]);

                if (! $movement->save()) {
                    throw new RuntimeException('No se pudo registrar el movimiento de aprobación del conteo físico.');
                }
            }

            return [
                'product_name' => (string) $lockedCount->product_name,
                'difference' => (int) $lockedCount->difference,
                'error' => null,
            ];
        });

        if (isset($result['error'])) {
            return back()->withErrors(['review' => $result['error']]);
        }

        if ($result['difference'] === 0) {
            $message = 'Conteo de '.$result['product_name'].' aprobado. Las existencias ya coincidían y no se creó un movimiento.';
        } else {
            $message = 'Conteo de '.$result['product_name'].' aprobado. Se aplicó una diferencia de '
                .($result['difference'] > 0 ? '+' : '')
                .$result['difference'].' unidades sobre el stock vigente.';
        }

        return redirect()->route('stock-count.index')->with('status', $message);
    }

    public function reject(Request $request, InventoryCount $count): RedirectResponse
    {
        $request->merge([
            'review_notes' => trim((string) $request->input('review_notes', '')),
        ]);

        $data = $request->validate([
            'review_notes' => ['required', 'string', 'min:5', 'max:450'],
        ]);

        $result = DB::transaction(function () use ($count, $data): array {
            $lockedCount = InventoryCount::query()
                ->whereKey($count->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCount->status !== 'pending') {
                return ['error' => 'Este conteo ya fue revisado y no puede rechazarse nuevamente.'];
            }

            $actor = (string) session(
                'inventory_username',
                config('inventory.admin_username', 'admin')
            );
            $reviewedAt = now();

            // SQLite does not provide row-level locks for lockForUpdate().
            // Compare-and-swap prevents a stale rejection from overwriting a
            // review completed by another administrator after this row was read.
            $countUpdated = DB::table('inventory_counts')
                ->where('id', $lockedCount->id)
                ->where('product_id', $lockedCount->product_id)
                ->where('status', 'pending')
                ->where('stock_before', $lockedCount->stock_before)
                ->where('stock_counted', $lockedCount->stock_counted)
                ->where('difference', $lockedCount->difference)
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => $actor,
                    'reviewed_at' => $reviewedAt,
                    'review_notes' => $data['review_notes'],
                ]);

            if ($countUpdated !== 1) {
                return [
                    'error' => 'El conteo cambió mientras se intentaba rechazarlo. Actualiza la página y revisa su estado nuevamente.',
                ];
            }

            return ['error' => null, 'product_name' => (string) $lockedCount->product_name];
        });

        if (isset($result['error']) && $result['error'] !== null) {
            return back()->withErrors(['review' => $result['error']]);
        }

        return redirect()->route('stock-count.index')
            ->with('status', 'Conteo de '.$result['product_name'].' rechazado. Las existencias permanecen sin cambios.');
    }
}
