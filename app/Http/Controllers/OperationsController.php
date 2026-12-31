<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceiptItem;
use App\Services\InventoryReportXlsxExporter;
use App\Services\LossReport;
use App\Services\LotBalances;
use App\Services\ReceiptLinks;
use App\Services\ReceiptReview;
use App\Services\StockReservations;
use App\Services\WorkspaceProfile;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class OperationsController extends Controller
{
    public function cancel(Request $request, PurchaseOrder $purchase): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'min:5', 'max:500']], [
            'cancel_reason.*' => 'Explica la cancelación con un texto de 5 a 500 caracteres.',
        ]);
        $changed = PurchaseOrder::whereKey($purchase->id)->whereNull('cancelled_at')
            ->where('status', 'pending')->whereDoesntHave('receipts')
            ->whereDoesntHave('items', fn ($query) => $query->where('quantity_received', '>', 0))
            ->update([
                'cancelled_at' => now(), 'cancelled_by' => session('inventory_username', 'admin'),
                'cancel_reason' => $data['cancel_reason'],
            ]);

        return $changed ? back()->with('status', 'Orden cancelada. Se liberaron las unidades por pedir.')
            : back()->withErrors(['cancel_reason' => 'Solo puedes cancelar órdenes pendientes sin recepciones.']);
    }

    public function reconcile(Request $request, PurchaseOrderReceiptItem $line): RedirectResponse
    {
        $data = $request->validate(['movement_id' => ['required', 'integer'], 'verified' => ['accepted']]);
        DB::transaction(function () use ($line, $data) {
            $match = ReceiptLinks::suggestions([$line->id])[$line->id] ?? null;
            if (! $match || (int) $data['movement_id'] !== (int) $match->movement_id) {
                throw ValidationException::withMessages(['movement_id' => 'La coincidencia cambió o ya está vinculada. Actualiza la revisión.']);
            }
            DB::table('receipt_links')->insert([
                'line_id' => $line->id, 'movement_id' => $match->movement_id,
                'actor' => session('inventory_username', 'admin'), 'created_at' => now(),
            ]);
        }, 3);

        return back()->with('status', 'Entrada vinculada. Las existencias se conservaron.');
    }

    public function returnGoods(Request $request, PurchaseOrder $purchase, PurchaseOrderReceiptItem $line): RedirectResponse
    {
        $data = $request->validate([
            'units' => ['required', 'integer', 'between:1,1000000'],
            'returned_before' => ['required', 'integer', 'min:0'],
            'justification' => ['required', 'string', 'min:5', 'max:350'],
        ], [
            'units.*' => 'Indica una cantidad entera entre 1 y 1.000.000, sin superar el saldo de la recepción.',
            'returned_before.*' => 'Actualiza la orden para consultar las devoluciones anteriores.',
            'justification.*' => 'Explica la devolución con un texto de 5 a 350 caracteres.',
        ]);
        DB::transaction(function () use ($purchase, $line, $data) {
            abort_unless($line->receipt->purchase_order_id == $purchase->id, 404);
            if (ReceiptReview::discrepancies($line->purchase_order_item_id)->exists()) {
                throw ValidationException::withMessages(['units' => 'Revisa esta orden en Control operativo → Compras antes de devolver. Faltan vínculos o hay cantidades inconsistentes.']);
            }
            $units = (int) $data['units'];
            $previous = (int) InventoryMovement::where('receipt_line_id', $line->id)->where('type', 'exit')->sum('quantity');
            if ($previous !== (int) $data['returned_before'] || $previous + $units > $line->quantity) {
                throw ValidationException::withMessages(['units' => 'Revisa las unidades devueltas y el saldo de esta recepción.']);
            }
            $product = Product::findOrFail($line->purchaseOrderItem->product_id);
            $entry = InventoryMovement::where('receipt_line_id', $line->id)->where('type', 'entry')->first();
            if (! $entry) {
                $entry = InventoryMovement::findOrFail(DB::table('receipt_links')->where('line_id', $line->id)->value('movement_id'));
            }
            if ($entry?->lot !== null) {
                InventoryMovement::checkLot($product->id, $entry->lot, $entry->expires_on, $units);
            }
            if ($product->stock >= $units && $product->stock - $units < StockReservations::held($product->id)) {
                throw ValidationException::withMessages(['units' => 'La devolución afectaría unidades reservadas. Revisa las reservas internas.']);
            }
            if ($product->stock < $units || Product::whereKey($product->id)->where('stock', $product->stock)->decrement('stock', $units) !== 1) {
                throw ValidationException::withMessages(['units' => 'Saldo insuficiente o modificado. Revisa las existencias.']);
            }
            $movement = new InventoryMovement([
                'type' => 'exit', 'product_id' => $product->id, 'quantity' => $units,
                'reason' => 'supplier_return', 'stock_before' => $product->stock, 'stock_after' => $product->stock - $units,
                'lot' => $entry?->lot, 'expires_on' => $entry?->expires_on,
                'created_by' => session('inventory_username', 'admin'),
                'notes' => 'Orden #'.$purchase->id.' · Recepción #'.$line->purchase_order_receipt_id.' · '.$data['justification'],
            ]);
            $movement->receipt_line_id = $line->id;
            if (! $movement->save()) {
                throw new RuntimeException('No se pudo registrar la devolución.');
            }
        }, 3);

        return back()->with('status', 'Devolución registrada. Se descontaron las unidades sin reabrir la compra.');
    }

    private function lots(): Builder
    {
        $balances = LotBalances::query();

        // Sum before filtering or paginating. Negative balances must not hide excess units.
        $totals = DB::query()->fromSub($balances, 'b')
            ->selectRaw('b.*, SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END)
                OVER (PARTITION BY product_id) AS positive_units');

        return DB::query()->fromSub($totals, 'l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->select('p.id', 'p.name', 'p.sku', 'p.stock', 'l.lot', 'l.expiry', 'l.balance', 'l.positive_units')
            ->orderByRaw('l.expiry IS NULL, l.expiry, p.id, l.lot');
    }

    public function index(Request $request): View|Response
    {
        $tab = $request->validate(['tab' => ['sometimes', 'in:lots,losses,history,purchases']])['tab'] ?? 'lots';
        $params = ['tab' => $tab];
        $today = today();
        $start = $today->toDateString();
        $days = app(WorkspaceProfile::class)->read()['expiry_days'];
        $end = $today->copy()->addDays($days)->toDateString();
        $losses = [];
        if (in_array($tab, ['history', 'losses'], true)) {
            $fields = [
                'from' => ['nullable', 'date_format:Y-m-d'],
                'until' => ['nullable', 'date_format:Y-m-d'],
            ];
            if ($tab === 'history') {
                $fields['actor'] = ['nullable', 'string', 'max:100'];
                $fields['kind'] = ['nullable', 'string', 'in:movement,order,cancel,audit'];
            }
            $params += $request->validate($fields, [
                'from.*' => 'Selecciona una fecha inicial válida.',
                'until.*' => 'Selecciona una fecha final válida.',
                'actor.*' => 'El nombre de usuario admite hasta 100 caracteres.',
                'kind.*' => 'Selecciona una operación de la lista.',
            ]);
            if (isset($params['from'], $params['until']) && $params['from'] > $params['until']) {
                throw ValidationException::withMessages(['until' => 'La fecha final debe ser igual o posterior a la inicial.']);
            }
        }
        if ($tab === 'lots') {
            $filter = $request->validate(['filter' => ['sometimes', 'string', 'in:all,review,expired,soon,undated']])['filter'] ?? 'all';
            $params['filter'] = $filter;
            $rows = $this->lots();
            match ($filter) {
                'review' => $rows->where(fn ($query) => $query->where('l.balance', '<', 0)
                    ->orWhereColumn('l.positive_units', '>', 'p.stock')),
                'expired' => $rows->where('l.expiry', '<', $start),
                'soon' => $rows->whereBetween('l.expiry', [$start, $end]),
                'undated' => $rows->whereNull('l.expiry'),
                default => $rows,
            };
        } elseif ($tab === 'purchases') {
            $rows = ReceiptReview::discrepancies()->orderByDesc('order_id')->orderBy('item_id')->orderBy('line_id');
        } elseif ($tab === 'losses') {
            $base = LossReport::query();
            $this->period($base, 'm.created_at', $params);
            $losses = LossReport::summary($base);
            $period = ($params['from'] ?? 'Inicio').' - '.($params['until'] ?? 'Actualidad');
            if ($request->input('export') === 'xlsx') {
                $xlsx = app(InventoryReportXlsxExporter::class)->losses($losses, $period);

                return response($xlsx, 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="perdidas-wm.xlsx"',
                    'Cache-Control' => 'private, no-store',
                ]);
            }
            $rows = $base->select('m.*', 'p.name', 'p.buy_price', 'c.cents')->orderByDesc('m.id');
        } else {
            $events = DB::table('inventory_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
                ->selectRaw("m.created_at AS stamp, m.id, 'movement' AS kind, m.created_by AS actor,
                    COALESCE(p.sku, 'Sin SKU') || ' · ' || p.name || CASE WHEN m.type='exit' THEN ' −' ELSE ' +' END || m.quantity || ' · ' || COALESCE(m.notes,'') AS detail")
                ->unionAll(DB::table('purchase_orders')->selectRaw("created_at, id, 'order', created_by, 'Orden creada #' || id"))
                ->unionAll(DB::table('purchase_orders')->whereNotNull('cancelled_at')
                    ->selectRaw("cancelled_at, id, 'cancel', cancelled_by, 'Cancelación #' || id || ' · ' || cancel_reason"))
                ->unionAll(DB::table('product_audits')->selectRaw("created_at, id, 'audit', changed_by, product_name || ' · ' || CASE action WHEN 'created' THEN 'Creado' WHEN 'updated' THEN 'Actualizado' WHEN 'deleted' THEN 'Eliminado' ELSE action END"));
            $rows = DB::query()->fromSub($events, 'events')->orderByDesc('stamp')->orderByDesc('id')->orderBy('kind');
            $this->period($rows, 'stamp', $params);
            foreach (['actor', 'kind'] as $field) {
                if (isset($params[$field])) {
                    $rows->where($field, $params[$field]);
                }
            }
        }

        $page = $rows->simplePaginate(25)->appends($params);

        return view('operations', [
            'suggestions' => $tab === 'purchases' ? ReceiptLinks::suggestions($page->pluck('line_id')->filter()->all()) : [],
            'period' => $period ?? null, 'days' => $days, 'params' => $params, 'losses' => $losses,
            'tab' => $tab, 'filter' => $params['filter'] ?? null, 'start' => $start, 'end' => $end,
            'rows' => $page,
        ]);
    }

    private function period(Builder $query, string $column, array $params): void
    {
        if (isset($params['from'])) {
            $query->where($column, '>=', $params['from']);
        }
        if (isset($params['until'])) {
            $query->where($column, '<=', $params['until'].' 23:59:59.999999');
        }
    }
}
