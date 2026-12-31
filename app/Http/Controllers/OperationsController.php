<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceiptItem;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class OperationsController extends Controller
{
    public function cancel(Request $request, PurchaseOrder $purchase): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'min:5', 'max:500']]);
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

    public function returnGoods(Request $request, PurchaseOrder $purchase, PurchaseOrderReceiptItem $line): RedirectResponse
    {
        $data = $request->validate([
            'units' => ['required', 'integer', 'between:1,1000000'],
            'returned_before' => ['required', 'integer', 'min:0'],
            'justification' => ['required', 'string', 'min:5', 'max:350'],
        ]);
        DB::transaction(function () use ($purchase, $line, $data) {
            abort_unless($line->receipt->purchase_order_id == $purchase->id, 404);
            $units = (int) $data['units'];
            $previous = (int) InventoryMovement::where('receipt_line_id', $line->id)->where('type', 'exit')->sum('quantity');
            if ($previous !== (int) $data['returned_before'] || $previous + $units > $line->quantity) {
                throw ValidationException::withMessages(['units' => 'Revisa las unidades devueltas y el saldo de esta recepción.']);
            }
            $product = Product::findOrFail($line->purchaseOrderItem->product_id);
            $entry = InventoryMovement::where('receipt_line_id', $line->id)->where('type', 'entry')->first();
            if ($entry?->lot !== null) {
                InventoryMovement::checkLot($product->id, $entry->lot, $entry->expires_on, $units);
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
        $balances = DB::table('inventory_movements')->whereNotNull('lot')
            ->groupBy('product_id', 'lot')
            ->selectRaw("product_id, lot, MIN(expires_on) AS expiry,
                SUM(CASE WHEN type='entry' THEN quantity ELSE -quantity END) AS balance")
            ->havingRaw('balance <> 0');

        // Sum before filtering or paginating. Negative balances must not hide excess units.
        $totals = DB::query()->fromSub($balances, 'b')
            ->selectRaw('b.*, SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END)
                OVER (PARTITION BY product_id) AS positive_units');

        return DB::query()->fromSub($totals, 'l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->select('p.id', 'p.name', 'p.sku', 'p.stock', 'l.lot', 'l.expiry', 'l.balance', 'l.positive_units')
            ->orderByRaw('l.expiry IS NULL, l.expiry, p.id, l.lot');
    }

    public function index(Request $request): View
    {
        $tab = $request->validate(['tab' => ['sometimes', 'in:lots,losses,history']])['tab'] ?? 'lots';
        $params = ['tab' => $tab];
        $today = today();
        $start = $today->toDateString();
        $end = $today->copy()->addDays(30)->toDateString();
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
        } elseif ($tab === 'losses') {
            $rows = InventoryMovement::with('product:id,name,sku')->where('type', 'exit')
                ->whereIn('reason', ['damage', 'expired', 'loss'])->orderByDesc('id');
        } else {
            $events = DB::table('inventory_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
                ->selectRaw("m.created_at AS stamp, m.id, 'movement' AS kind, m.created_by AS actor,
                    COALESCE(p.sku, 'Sin SKU') || ' · ' || p.name || CASE WHEN m.type='exit' THEN ' −' ELSE ' +' END || m.quantity || ' · ' || COALESCE(m.notes,'') AS detail")
                ->unionAll(DB::table('purchase_orders')->selectRaw("created_at, id, 'order', created_by, 'Orden creada #' || id"))
                ->unionAll(DB::table('purchase_orders')->whereNotNull('cancelled_at')
                    ->selectRaw("cancelled_at, id, 'cancel', cancelled_by, 'Cancelación #' || id || ' · ' || cancel_reason"))
                ->unionAll(DB::table('product_audits')->selectRaw("created_at, id, 'audit', changed_by, product_name || ' · ' || CASE action WHEN 'created' THEN 'Creado' WHEN 'updated' THEN 'Actualizado' WHEN 'deleted' THEN 'Eliminado' ELSE action END"));
            $rows = DB::query()->fromSub($events, 'events')->orderByDesc('stamp')->orderByDesc('id')->orderBy('kind');
        }

        return view('operations', [
            'tab' => $tab, 'filter' => $params['filter'] ?? null, 'start' => $start, 'end' => $end,
            'rows' => $rows->simplePaginate(25)->appends($params),
        ]);
    }
}
