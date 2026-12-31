<?php

namespace App\Services;

use App\Models\InventoryMovement;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class LossReport
{
    public static function query(): Builder
    {
        return DB::table('inventory_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->leftJoin('loss_costs as c', 'c.movement_id', '=', 'm.id')
            ->where('m.type', 'exit')->whereIn('m.reason', ['damage', 'expired', 'loss']);
    }

    public static function summary(Builder $base): array
    {
        return (clone $base)->groupBy('m.reason')->orderBy('m.reason')
            ->selectRaw('m.reason, SUM(m.quantity) AS units,
                SUM(COALESCE(c.cents, ROUND(p.buy_price * 100)) * m.quantity) AS cents,
                SUM(CASE WHEN c.cents IS NULL THEN m.quantity ELSE 0 END) AS estimated,
                SUM(CASE WHEN COALESCE(c.cents, ROUND(p.buy_price * 100), 0) <= 0 THEN m.quantity ELSE 0 END) AS unpriced')
            ->get()->map(fn ($row) => [InventoryMovement::REASONS[$row->reason], (int) $row->units,
                $row->cents / 100, (int) $row->estimated, (int) $row->unpriced])->all();
    }

    public static function months(): array
    {
        $start = today()->startOfMonth()->subMonths(5);
        $totals = self::query()->whereBetween('m.created_at', [$start, now()])
            ->selectRaw('substr(m.created_at, 1, 7) AS month,
                SUM(COALESCE(c.cents, ROUND(p.buy_price * 100)) * m.quantity) AS cents')
            ->groupBy('month')->pluck('cents', 'month');
        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $key = $start->copy()->addMonths($i)->format('Y-m');
            $months[$key] = ($totals[$key] ?? 0) / 100;
        }

        return $months;
    }
}
