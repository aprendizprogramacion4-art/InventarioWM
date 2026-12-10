<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SupplierDeliveryPendingSummary
{
    /**
     * Build the admin dashboard/report snapshot from a single aggregated query.
     *
     * Complementary deliveries are grouped once, then joined to their parent
     * lines. This avoids repeating correlated SUM subqueries for every line.
     */
    public function build(): object
    {
        $activeComplementaryUnits = DB::table('supplier_delivery_items')
            ->select('complements_item_id')
            ->selectRaw('SUM(quantity_delivered) AS active_complementary_units')
            ->whereNotNull('complements_item_id')
            ->where('status', '<>', 'returned')
            ->groupBy('complements_item_id');

        return DB::table('supplier_delivery_items as items')
            ->join('supplier_deliveries as deliveries', 'deliveries.id', '=', 'items.supplier_delivery_id')
            ->leftJoinSub($activeComplementaryUnits, 'active_complementary_items', function ($join): void {
                $join->on('items.id', '=', 'active_complementary_items.complements_item_id');
            })
            ->whereIn('items.status', ['pending', 'partially_approved', 'returned'])
            ->selectRaw(
                "COUNT(CASE WHEN items.status IN ('pending', 'partially_approved') THEN 1 END) AS pending_line_count,
                COUNT(DISTINCT CASE WHEN items.status IN ('pending', 'partially_approved') THEN deliveries.id END) AS pending_delivery_count,
                COALESCE(SUM(CASE WHEN items.status IN ('pending', 'partially_approved')
                    AND items.product_id IS NULL AND items.proposal_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_proposal_count,
                COALESCE(SUM(
                    CASE
                        WHEN items.status IN ('pending', 'partially_approved')
                            AND items.product_id IS NOT NULL
                            AND items.quantity_delivered - items.quantity_approved - items.quantity_closed_missing
                                - COALESCE(active_complementary_items.active_complementary_units, 0) > 0
                        THEN items.quantity_delivered - items.quantity_approved - items.quantity_closed_missing
                            - COALESCE(active_complementary_items.active_complementary_units, 0)
                        ELSE 0
                    END
                ), 0) AS units_awaiting_approval,
                COALESCE(SUM(CASE WHEN items.status = 'returned' THEN 1 ELSE 0 END), 0) AS returned_line_count"
            )
            ->first();
    }
}
