<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Supplier;
use App\Services\Replenishment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PurchaseAnalysisController extends Controller
{
    public function plan(Request $request, Replenishment $replenishment): View
    {
        $supplier = $request->validate(['supplier' => ['sometimes', 'integer', 'exists:suppliers,id']])['supplier'] ?? null;
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);
        $products = null;
        if ($supplier) {
            $pending = DB::table('purchase_order_items')->whereIn('purchase_order_id', DB::table('purchase_orders')->select('id')->whereNull('cancelled_at'))
                ->whereColumn('quantity', '>', 'quantity_received')
                ->selectRaw('product_id, SUM(quantity - quantity_received) AS incoming')->groupBy('product_id');
            $products = $replenishment->availability()->where('supplier_id', $supplier)
                ->leftJoinSub($pending, 'orders', 'orders.product_id', '=', 'products.id')
                ->leftJoinSub($replenishment->demand(), 'demand', 'demand.product_id', '=', 'products.id')
                ->whereRaw('(minimum_stock > free_units + COALESCE(incoming, 0) OR units * 7 > (free_units + COALESCE(incoming, 0)) * 30)')
                ->select(['products.id', 'name', 'sku', 'stock', 'free_units', 'minimum_stock', 'units', 'incoming'])
                ->orderBy('free_units')->orderBy('products.id')->simplePaginate(25)->appends(['supplier' => $supplier]);
            $page = $products->getCollection();
            $replenishment->calculate($page, true, $page->pluck('incoming', 'id'));
        }

        return view('purchases.plan', compact('supplier', 'suppliers', 'products'));
    }

    public function performance(Request $request): View
    {
        $days = (int) ($request->validate(['days' => ['sometimes', 'integer', 'in:7,15,30']])['days'] ?? 15);
        $last = DB::table('purchase_order_receipts')->selectRaw('purchase_order_id, MAX(received_at) AS finished')
            ->groupBy('purchase_order_id');
        $orders = DB::table('purchase_orders as o')
            ->whereNull('o.cancelled_at')
            ->leftJoinSub($last, 'r', 'r.purchase_order_id', '=', 'o.id')
            ->selectRaw("o.supplier_id,
                CASE WHEN o.promised_on IS NOT NULL AND o.status = 'received' AND r.finished IS NOT NULL THEN 1 ELSE 0 END AS dated,
                CASE WHEN o.status = 'received' AND date(r.finished) <= o.promised_on THEN 1 ELSE 0 END AS met,
                CASE WHEN o.status = 'received' THEN julianday(r.finished) - julianday(o.created_at) END AS duration,
                CASE WHEN o.status <> 'received' THEN 1 ELSE 0 END AS pending,
                CASE WHEN o.status <> 'received' AND o.created_at < ? THEN 1 ELSE 0 END AS overdue", [now()->subDays($days)]);
        $suppliers = DB::query()->fromSub($orders, 'stats')->join('suppliers as s', 's.id', '=', 'stats.supplier_id')
            ->selectRaw('s.id, s.name, SUM(dated) AS dated_count, SUM(met) AS met_count, COUNT(*) AS orders_count, COUNT(duration) AS completed, AVG(duration) AS average_days,
                SUM(pending) AS open_count, SUM(overdue) AS late_count, SUM(CASE WHEN duration <= ? THEN 1 ELSE 0 END) AS timely', [$days])
            ->groupBy('s.id', 's.name')->orderByDesc('late_count')->orderBy('s.name')->orderBy('s.id')
            ->simplePaginate(20)->appends(['days' => $days]);

        return view('purchases.performance', compact('days', 'suppliers'));
    }

    public function costs(Product $product): View
    {
        $base = DB::table('purchase_order_receipt_items as line')
            ->join('purchase_order_receipts as r', 'r.id', '=', 'line.purchase_order_receipt_id')
            ->join('purchase_order_items as i', 'i.id', '=', 'line.purchase_order_item_id')
            ->join('purchase_orders as o', 'o.id', '=', 'r.purchase_order_id')
            ->join('suppliers as s', 's.id', '=', 'o.supplier_id')->where('i.product_id', $product->id);
        $history = (clone $base)->orderByDesc('r.received_at')->orderByDesc('line.id')->limit(12)
            ->get(['line.unit_cost', 'r.received_at', 's.name', 'o.id'])->reverse()->values();
        $ranked = $base->selectRaw('s.name, s.id, line.unit_cost, r.received_at, ROW_NUMBER() OVER
            (PARTITION BY s.id ORDER BY r.received_at DESC, line.id DESC) AS position');
        $prices = DB::query()->fromSub($ranked, 'ranked')->where('position', 1)->orderBy('unit_cost')->orderBy('id')->simplePaginate(20);

        return view('purchases.costs', compact('product', 'history', 'prices'));
    }

    public function abc(Request $request): View
    {
        $grade = $request->validate(['grade' => ['sometimes', 'in:A,B,C']])['grade'] ?? null;
        $values = DB::table('products')->selectRaw('id, name, sku, stock, ROUND(buy_price * 100) * stock AS cents');
        $ranked = DB::query()->fromSub($values, 'valued')
            ->selectRaw('*, SUM(cents) OVER () AS total, SUM(cents) OVER (ORDER BY cents DESC, id ROWS UNBOUNDED PRECEDING) AS running');
        $classes = DB::query()->fromSub($ranked, 'ranked')
            ->selectRaw("*, CASE WHEN running - cents < total * 0.80 THEN 'A'
                WHEN running - cents < total * 0.95 THEN 'B' ELSE 'C' END AS grade");
        $products = DB::query()->fromSub($classes, 'classes')->when($grade, fn ($q) => $q->where('grade', $grade))
            ->orderByDesc('cents')->orderBy('id')->simplePaginate(25)->appends(['grade' => $grade]);

        return view('purchases.abc', compact('products', 'grade'));
    }
}
