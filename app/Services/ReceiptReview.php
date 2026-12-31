<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReceiptReview
{
    public static function discrepancies(?int $item = null): Builder
    {
        $lines = DB::table('purchase_order_items as i')
            ->leftJoin('purchase_order_receipt_items as l', 'l.purchase_order_item_id', '=', 'i.id')
            ->leftJoin('purchase_order_receipts as r', 'r.id', '=', 'l.purchase_order_receipt_id')
            ->leftJoin('receipt_links as link', 'link.line_id', '=', 'l.id')
            ->leftJoin('inventory_movements as legacy', 'legacy.id', '=', 'link.movement_id')
            ->leftJoin('inventory_movements as m', 'm.receipt_line_id', '=', 'l.id')
            ->when($item !== null, fn ($query) => $query->where('i.id', $item))
            ->groupBy('i.id', 'l.id')
            ->selectRaw("i.id AS item_id, i.product_id, i.purchase_order_id AS order_id, i.quantity_received,
                r.purchase_order_id AS receipt_order, l.id AS line_id, COALESCE(l.quantity, 0) AS received,
                SUM(CASE WHEN m.type = 'entry' THEN m.quantity ELSE 0 END) + COALESCE(legacy.quantity, 0) AS incoming,
                SUM(CASE WHEN m.type = 'exit' THEN m.quantity ELSE 0 END) AS returned,
                MAX(CASE WHEN m.product_id <> i.product_id OR
                    (m.type = 'exit' AND COALESCE(m.reason, '') <> 'supplier_return') THEN 1 ELSE 0 END) AS invalid");

        $totals = DB::query()->fromSub($lines, 'lines')
            ->selectRaw('lines.*, SUM(received) OVER (PARTITION BY item_id) AS documented');

        return DB::query()->fromSub($totals, 'details')
            ->whereRaw('(quantity_received <> documented OR receipt_order <> order_id
                OR incoming <> received OR returned > received OR invalid = 1)');
    }
}
