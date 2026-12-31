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

    public static function allocate(int $product, int $quantity, int $stock): array
    {
        $lots = self::query()->where('product_id', $product)->orderBy('expiry')->orderBy('lot')->get();
        if ($lots->min('balance') < 0 || $lots->sum('balance') > $stock) {
            return [];
        }

        $today = today()->toDateString();
        $parts = [];
        foreach ($lots as $lot) {
            if (! $lot->expiry || $lot->expiry < $today) {
                continue;
            }
            $take = min($quantity, (int) $lot->balance);
            $parts[] = ['lot' => $lot->lot, 'expires_on' => $lot->expiry, 'quantity' => $take];
            $quantity -= $take;
            if ($quantity === 0) {
                return $parts;
            }
        }

        return [];
    }

    public static function alerts(): array
    {
        $today = today();
        $start = $today->toDateString();
        $days = app(WorkspaceProfile::class)->read()['expiry_days'];
        $end = $today->copy()->addDays($days)->toDateString();
        $risks = DB::query()->fromSub(self::query(), 'lots')
            ->where('balance', '>', 0)->where('expiry', '<=', $end)
            ->selectRaw("CASE WHEN expiry < ? THEN 'expired' ELSE 'soon' END AS period,
                COUNT(DISTINCT product_id) AS products, COUNT(*) AS batches", [$start])
            ->groupBy('period')->get()->keyBy('period');

        $alerts = [];
        foreach (['expired' => 'Lotes vencidos', 'soon' => "Vencen de hoy a {$days} días"] as $key => $label) {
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
