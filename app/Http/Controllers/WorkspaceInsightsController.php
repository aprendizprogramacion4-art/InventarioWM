<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\SupplierDelivery;
use App\Services\WorkspaceAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WorkspaceInsightsController extends Controller
{
    public function alerts(): JsonResponse
    {
        $stock = Product::query()->selectRaw('COUNT(*) AS total, SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) AS depleted')
            ->whereColumn('stock', '<=', 'minimum_stock')->first();
        $pending = 0;
        if (session('inventory_role') === 'admin' || session('admin_authenticated')) {
            $pending = SupplierDelivery::whereHas('items', fn ($query) => $query->whereIn('status', ['pending', 'partially_approved']))->count();
        }

        $alerts = WorkspaceAlerts::fromCounts((int) $stock->total, (int) $stock->depleted, $pending);

        return response()->json(['alerts' => $alerts])->header('Cache-Control', 'private, no-store');
    }

    public function notifications(Request $request): Response
    {
        $filters = $request->validate([
            'priority' => ['nullable', 'string', 'in:empty,low,risk'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $priority = $filters['priority'] ?? '';
        $end = today()->addDay();
        $exits = InventoryMovement::query()
            ->selectRaw('product_id, SUM(quantity) AS units')
            ->where('type', 'exit')->where('created_at', '>=', $end->copy()->subDays(30))
            ->where('created_at', '<', $end)->groupBy('product_id');
        $items = Product::query()
            ->leftJoinSub($exits, 'demand', 'demand.product_id', '=', 'products.id')
            ->select(['products.id', 'sku', 'name', 'stock', 'minimum_stock', 'unit_label', 'demand.units'])
            ->selectRaw("CASE WHEN stock = 0 THEN 'empty' WHEN stock <= minimum_stock THEN 'low' ELSE 'risk' END AS priority")
            ->where(function ($query) {
                $query->whereColumn('stock', '<=', 'minimum_stock')
                    ->orWhereRaw('stock * 30 <= demand.units * 7');
            });
        match ($priority) {
            'empty' => $items->where('stock', 0),
            'low' => $items->where('stock', '>', 0)->whereColumn('stock', '<=', 'minimum_stock'),
            'risk' => $items->whereColumn('stock', '>', 'minimum_stock'),
            default => null,
        };
        $items->orderByRaw('CASE WHEN stock = 0 THEN 0 WHEN stock <= minimum_stock THEN 1 ELSE 2 END')
            ->orderByRaw('CASE WHEN stock > minimum_stock THEN 1.0 * stock / NULLIF(demand.units, 0) END');
        $products = $items->orderByDesc('demand.units')->orderBy('products.id')
            ->simplePaginate(15)->appends(['priority' => $priority]);

        // Only load incoming quantities for the visible products and purchasing staff.
        $admin = session('inventory_role') === 'admin' || session('admin_authenticated');
        $incoming = $admin && $products->isNotEmpty()
            ? PurchaseOrderItem::query()
                ->whereIn('product_id', $products->getCollection()->pluck('id')->all())
                ->whereColumn('quantity_received', '<', 'quantity')
                ->selectRaw('product_id, SUM(quantity - quantity_received) AS pending_units')
                ->groupBy('product_id')->pluck('pending_units', 'product_id')
            : collect();
        foreach ($products as $product) {
            $target = max($product->minimum_stock, (int) ceil((int) $product->units * 7 / 30));
            $product->suggested_units = max(0, $target - $product->stock);
            if ($admin) {
                $product->incoming_units = (int) $incoming->get($product->id, 0);
                $product->units_to_order = max(0, $product->suggested_units - $product->incoming_units);
            }
        }

        return response()->view('products.notifications', compact('products', 'priority', 'admin'))->header('Cache-Control', 'private, no-store');
    }

    public function monthly(Request $request): Response
    {
        $today = today()->toImmutable();
        $filters = $request->validate([
            'month' => ['sometimes', 'date_format:Y-m', 'before_or_equal:'.$today->format('Y-m')],
            'comparison' => ['sometimes', 'string', 'in:full,equal'],
        ], [
            'month.*' => 'Selecciona el mes actual o uno anterior.',
            'comparison.*' => 'Selecciona una comparación válida.',
        ]);
        $month = $filters['month'] ?? $today->format('Y-m');
        $equalDays = ($filters['comparison'] ?? 'full') === 'equal';
        $start = CarbonImmutable::parse($month.'-01');
        $previous = $start->subMonth();
        $end = $start->addMonth()->min($today->addDay());
        $previousEnd = $start;
        if ($equalDays) {
            $days = min($end->subDay()->day, $previous->daysInMonth);
            $end = $start->addDays($days);
            $previousEnd = $previous->addDays($days);
        }
        $rows = InventoryMovement::query()
            ->where('created_at', '>=', $previous)->where('created_at', '<', $end)
            ->selectRaw('type, SUM(CASE WHEN created_at < ? THEN quantity ELSE 0 END) AS prior,
                SUM(CASE WHEN created_at >= ? THEN quantity ELSE 0 END) AS current_units', [$previousEnd, $start])
            ->groupBy('type')->get()->keyBy('type');

        $metrics = [];
        foreach (['entry' => 'Entradas', 'exit' => 'Salidas'] as $type => $label) {
            $metrics[$label] = [(int) ($rows[$type]->prior ?? 0), (int) ($rows[$type]->current_units ?? 0)];
        }
        $metrics['Cambio neto'] = [
            $metrics['Entradas'][0] - $metrics['Salidas'][0],
            $metrics['Entradas'][1] - $metrics['Salidas'][1],
        ];

        return response()->view('reports.monthly', compact('metrics', 'month', 'previous', 'previousEnd', 'start', 'end', 'equalDays'))->header('Cache-Control', 'private, no-store');
    }

    public function activity(Request $request): Response
    {
        $days = (int) ($request->validate(['days' => ['sometimes', 'integer', 'in:7,30,90']])['days'] ?? 7);
        $today = today()->toImmutable();
        $start = $today->subDays($days - 1);
        $end = $today->addDay();
        $rows = InventoryMovement::query()
            ->where('created_at', '>=', $start->subDays($days))->where('created_at', '<', $end)
            ->selectRaw("DATE(created_at) AS day, SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END) AS incoming,
                SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END) AS outgoing")
            ->groupByRaw('DATE(created_at)')->get()->keyBy('day');

        $series = [];
        $incoming = $outgoing = $previousIn = $previousOut = 0;
        for ($i = 0; $i < $days; $i++) {
            $date = $start->addDays($i);
            $row = $rows->get($date->toDateString());
            $prior = $rows->get($date->subDays($days)->toDateString());
            $in = (int) ($row->incoming ?? 0);
            $out = (int) ($row->outgoing ?? 0);
            $incoming += $in;
            $outgoing += $out;
            $previousIn += (int) ($prior->incoming ?? 0);
            $previousOut += (int) ($prior->outgoing ?? 0);
            $series[] = ['date' => $date->format('d/m'), 'in' => $in, 'out' => $out, 'net' => $incoming - $outgoing];
        }

        $closing = (int) Product::sum('stock');
        $opening = $closing - $incoming + $outgoing;
        foreach ($series as $index => $point) {
            $series[$index]['stock'] = $opening + $point['net'];
        }

        $top = InventoryMovement::query()->where('type', 'exit')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('product_id, SUM(quantity) AS units')->groupBy('product_id')
            ->with('product:id,name,sku')->orderByDesc('units')->orderBy('product_id')->limit(3)->get();
        $idle = Product::where('created_at', '<', $start)
            ->whereDoesntHave('movements', fn ($query) => $query->where('created_at', '>=', $start)->where('created_at', '<', $end))
            ->count();

        return response()->view('products.activity', compact(
            'days', 'series', 'incoming', 'outgoing', 'previousIn', 'previousOut', 'top', 'idle', 'start', 'today', 'opening', 'closing'
        ))->header('Cache-Control', 'private, no-store');
    }
}
