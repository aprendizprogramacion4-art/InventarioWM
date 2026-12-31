<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class LotBalances
{
    public static function query(): Builder
    {
        return DB::table('inventory_movements')->whereNotNull('lot')
            ->groupBy('product_id', 'lot')
            ->selectRaw("product_id, lot, MIN(expires_on) AS expiry,
                SUM(CASE WHEN type='entry' THEN quantity ELSE -quantity END) AS balance")
            ->havingRaw('balance <> 0');
    }

    public static function alerts(): array
    {
        $today = today();
        $start = $today->toDateString();
        $end = $today->copy()->addDays(30)->toDateString();
        $risks = DB::query()->fromSub(self::query(), 'lots')
            ->where('balance', '>', 0)->where('expiry', '<=', $end)
            ->selectRaw("CASE WHEN expiry < ? THEN 'expired' ELSE 'soon' END AS period,
                COUNT(DISTINCT product_id) AS products, COUNT(*) AS batches", [$start])
            ->groupBy('period')->get()->keyBy('period');

        $alerts = [];
        foreach (['expired' => 'Lotes vencidos', 'soon' => 'Vencen de hoy a 30 días'] as $key => $label) {
            if ($risk = $risks->get($key)) {
                $alerts[] = [
                    'key' => $key, 'label' => $label,
                    'detail' => 'Productos: '.$risk->products.' · Lotes: '.$risk->batches,
                    'url' => route('operations', ['filter' => $key]),
                ];
            }
        }

        return $alerts;
    }
}
