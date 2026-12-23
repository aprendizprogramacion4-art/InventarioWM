<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\SupplierDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WorkspaceInsightsController extends Controller
{
    public function alerts(): JsonResponse
    {
        $stock = Product::query()->selectRaw('COUNT(*) AS total, SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) AS depleted')
            ->whereColumn('stock', '<=', 'minimum_stock')->first();
        $alerts = [];
        if ($stock->total > 0) {
            $alerts[] = [
                'key' => 'stock',
                'label' => 'Productos por reponer',
                'detail' => $stock->total.' en total · '.(int) $stock->depleted.' agotados',
                'url' => route('dashboard', ['availability' => 'low']).'#productos',
            ];
        }

        if (session('inventory_role') === 'admin' || session('admin_authenticated')) {
            $pending = SupplierDelivery::whereHas('items', fn ($query) => $query->whereIn('status', ['pending', 'partially_approved']))->count();
            if ($pending > 0) {
                $alerts[] = [
                    'key' => 'deliveries',
                    'label' => 'Entregas por revisar',
                    'detail' => 'Pendientes de aprobación: '.$pending,
                    'url' => route('supplier-deliveries.index'),
                ];
            }
        }

        return response()->json(['alerts' => $alerts])->header('Cache-Control', 'private, no-store');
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

        $top = InventoryMovement::query()->where('type', 'exit')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('product_id, SUM(quantity) AS units')->groupBy('product_id')
            ->with('product:id,name,sku')->orderByDesc('units')->orderBy('product_id')->limit(3)->get();
        $idle = Product::where('created_at', '<', $start)
            ->whereDoesntHave('movements', fn ($query) => $query->where('created_at', '>=', $start)->where('created_at', '<', $end))
            ->count();

        return response()->view('products.activity', compact(
            'days', 'series', 'incoming', 'outgoing', 'previousIn', 'previousOut', 'top', 'idle', 'start', 'today'
        ))->header('Cache-Control', 'private, no-store');
    }
}
