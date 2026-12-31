<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class StockReservations
{
    public const STATES = ['pending' => 'Solicitudes', 'reserved' => 'Reservadas', 'completed' => 'Entregadas', 'released' => 'Cerradas sin completar'];

    public static function active(): Builder
    {
        return DB::table('stock_reservations')->where('state', 'reserved');
    }

    public static function held(int $id): int
    {
        return (int) self::active()->where('product_id', $id)->sum(DB::raw('quantity - delivered'));
    }

    public static function totals(): object
    {
        return DB::table('stock_reservations')->whereIn('state', ['pending', 'reserved'])
            ->selectRaw("COUNT(CASE WHEN state = 'pending' THEN 1 END) AS waiting,
                COUNT(CASE WHEN state = 'reserved' THEN 1 END) AS active,
                COUNT(CASE WHEN needed_on < ? THEN 1 END) AS late,
                COALESCE(SUM(CASE WHEN state = 'reserved' THEN quantity - delivered ELSE 0 END), 0) AS held", [today()->toDateString()])
            ->first();
    }

    public static function notices(object $totals): array
    {
        if (! $totals->waiting && ! $totals->late) {
            return [];
        }

        return [[
            'key' => 'reservations', 'label' => 'Solicitudes internas',
            'detail' => 'Por aprobar: '.$totals->waiting.' · Atrasadas: '.$totals->late,
            'url' => route('reservations.index', ['state' => $totals->late ? 'late' : 'pending']),
        ]];
    }
}
