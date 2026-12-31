<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Replenishment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function index(Request $request, Replenishment $plan): View
    {
        $input = $request->validate([
            'days' => ['sometimes', 'integer', 'in:7,30,90'],
            'term' => ['nullable', 'string', 'max:100'],
            'supplier' => ['nullable', 'integer', 'exists:suppliers,id'],
        ]);
        $days = (int) ($input['days'] ?? 30);
        $term = $input['term'] ?? '';
        $supplier = $input['supplier'] ?? null;
        $end = today()->toImmutable()->addDay();
        $start = $end->subDays($days);
        $stats = DB::table('inventory_movements')->where('created_at', '>=', $start->subDays($days))
            ->where('created_at', '<', $end)->groupBy('type')
            ->selectRaw('type, SUM(CASE WHEN created_at >= ? THEN quantity ELSE 0 END) AS recent,
                SUM(CASE WHEN created_at < ? THEN quantity ELSE 0 END) AS previous', [$start, $start])
            ->get()->keyBy('type');

        $usage = DB::table('inventory_movements')->where('created_at', '>=', $end->subDays(30))
            ->where('created_at', '<', $end)->where('type', 'exit')
            ->whereRaw("COALESCE(reason, '') NOT IN ('damage','loss','expired','supplier_return')")
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) AS used_units');
        $products = $plan->availability()->leftJoinSub($usage, 'usage', 'usage.product_id', '=', 'products.id')
            ->when($supplier, fn ($q) => $q->where('supplier_id', $supplier))
            ->when($term !== '', fn ($q) => $q->whereRaw("instr(lower(name || ' ' || COALESCE(sku,'') || ' ' || COALESCE(location,'')), lower(?)) > 0", [$term]))
            ->select('products.*', 'used_units')
            ->orderByRaw('CASE WHEN free_units <= 0 THEN 0 WHEN used_units IS NULL THEN 2 ELSE 1 END, 30.0 * free_units / NULLIF(used_units,0)')
            ->orderBy('products.id')->simplePaginate(25)->withQueryString();
        $suppliers = DB::table('suppliers')->orderBy('name')->get(['id', 'name']);
        $draft = collect();
        if ($supplier) {
            $pending = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
                ->whereNull('o.cancelled_at')->whereColumn('i.quantity', '>', 'i.quantity_received')
                ->groupBy('i.product_id')->selectRaw('i.product_id, SUM(i.quantity - i.quantity_received) AS incoming');
            $draft = $plan->availability()->where('supplier_id', $supplier)
                ->leftJoinSub($pending, 'orders', 'orders.product_id', '=', 'products.id')
                ->leftJoinSub($plan->demand(), 'demand', 'demand.product_id', '=', 'products.id')
                ->whereRaw('(minimum_stock > free_units + COALESCE(incoming, 0) OR units * 7 > (free_units + COALESCE(incoming, 0)) * 30)')
                ->select('products.*', 'units', 'incoming')->orderBy('free_units')->orderBy('products.id')->limit(5)->get();
            $plan->calculate($draft, true, $draft->pluck('incoming', 'id'));
        }

        $alerts = DB::table('inventory_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->where('m.type', 'exit')->where('m.created_at', '>=', $start)->where('m.created_at', '<', $end)
            ->whereRaw("(m.reason IN ('damage','loss','expired') OR (m.quantity >= 5 AND m.quantity * 2 >= m.stock_before))")
            ->select('m.*', 'p.name')->orderByDesc('m.id')->simplePaginate(10, ['*'], 'alerts')->withQueryString();

        return view('warehouse.index', compact('days', 'start', 'stats', 'term', 'supplier', 'suppliers', 'products', 'draft', 'alerts'));
    }

    public function ledger(Product $product): View
    {
        $opening = DB::table('warehouse_opening')->where('product_id', $product->id)->first();
        $average = $opening?->cents ?? round($product->buy_price * 100);
        $estimated = (bool) ($opening->estimated ?? true);
        $missing = $average <= 0;
        $previous = null;
        $rows = [];
        $movements = DB::table('inventory_movements as m')->leftJoin('warehouse_costs as c', 'c.movement_id', '=', 'm.id')
            ->where('m.product_id', $product->id)->select('m.*', 'c.cents')->orderBy('m.id')->cursor();
        foreach ($movements as $m) {
            $before = $m->stock_before;
            $after = $m->stock_after;
            $entry = $m->type === 'entry';
            if ($before === null || $after === null || $after !== $before + ($entry ? $m->quantity : -$m->quantity)
                || ($previous !== null && $before !== $previous)) {
                return view('warehouse.ledger', ['product' => $product, 'gap' => true]);
            }
            $cost = $average;
            if ($entry) {
                $cost = $m->cents ?? $opening?->cents ?? $average;
                $estimated = ($before > 0 && $estimated) || $m->cents === null;
                $missing = ($before > 0 && $missing) || $cost <= 0;
                $average = ($before * $average + $m->quantity * $cost) / $after;
            }
            $previous = $after;
            $rows[] = ['movement' => $m, 'average' => $average, 'value' => $average * $after,
                'amount' => $cost * $m->quantity, 'estimated' => $estimated, 'missing' => $missing];
            if (count($rows) > 100) {
                array_shift($rows);
            }
        }
        $gap = $previous !== null && $previous !== $product->stock;

        return view('warehouse.ledger', compact('product', 'rows', 'average', 'estimated', 'missing', 'gap'));
    }

    public function receipt(int $event): View
    {
        $delivery = DB::table('reservation_events as e')->join('stock_reservations as r', 'r.id', '=', 'e.reservation_id')
            ->join('products as p', 'p.id', '=', 'r.product_id')->where('e.id', $event)
            ->whereIn('e.action', ['Entrega parcial', 'Entrega completa'])->select('e.*', 'r.destination', 'p.name', 'p.sku')->first();
        abort_unless($delivery, 404);

        return view('warehouse.receipt', compact('delivery'));
    }
}
