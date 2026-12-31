<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ReceiptLinks
{
    public static function suggestions(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $matches = DB::table('purchase_order_receipt_items as l')
            ->join('purchase_order_receipts as r', 'r.id', '=', 'l.purchase_order_receipt_id')
            ->join('purchase_order_items as i', 'i.id', '=', 'l.purchase_order_item_id')
            ->join('inventory_movements as m', 'm.product_id', '=', 'i.product_id')
            ->whereColumn('r.purchase_order_id', 'i.purchase_order_id')
            ->whereColumn('m.quantity', 'l.quantity')->whereColumn('m.created_at', 'r.received_at')
            ->whereColumn('m.created_by', 'r.received_by')
            ->where('m.type', 'entry')->whereNull('m.receipt_line_id')
            ->whereRaw("(m.notes = 'Recepción de orden de compra #' || r.purchase_order_id
                OR m.notes LIKE 'Recepción de orden de compra #' || r.purchase_order_id || ' · %')")
            ->whereNotExists(fn ($q) => $q->from('inventory_movements as direct')
                ->whereColumn('direct.receipt_line_id', 'l.id')->where('direct.type', 'entry'))
            ->whereNotExists(fn ($q) => $q->from('receipt_links as linked')
                ->whereColumn('linked.line_id', 'l.id')->orWhereColumn('linked.movement_id', 'm.id'))
            ->selectRaw('l.id AS line_id, m.id AS movement_id, m.created_at, m.created_by,
                COUNT(*) OVER (PARTITION BY l.id) AS candidates, COUNT(*) OVER (PARTITION BY m.id) AS uses_count');

        return DB::query()->fromSub($matches, 'matches')->whereIn('line_id', $ids)
            ->where('candidates', 1)->where('uses_count', 1)->get()->keyBy('line_id')->all();
    }
}
