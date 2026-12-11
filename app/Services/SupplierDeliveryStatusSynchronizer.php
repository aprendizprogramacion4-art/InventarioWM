<?php

namespace App\Services;

use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryItem;
use Illuminate\Support\Facades\DB;

/**
 * Synchronizes delivery headers after a supplier line changes.
 *
 * Call this service inside the transaction that changes the supplier line so
 * parent delivery, child delivery, and stock-related changes remain atomic.
 */
class SupplierDeliveryStatusSynchronizer
{
    public function sync(SupplierDelivery $delivery): void
    {
        $delivery->load([
            'items:id,supplier_delivery_id,complements_item_id',
        ]);

        $parentIds = $delivery->items
            ->pluck('complements_item_id')
            ->filter()
            ->unique()
            ->values();

        $affectedDeliveryIds = collect([$delivery->id]);

        if ($parentIds->isNotEmpty()) {
            // Resolve every distinct parent in one query. The previous loop
            // reloaded the same parent and its complementary items for each line.
            $parents = SupplierDeliveryItem::query()
                ->whereIn('id', $parentIds)
                ->withSum([
                    'complementaryItems as active_complementary_approved_units' => fn ($query) => $query
                        ->where('status', '<>', 'returned'),
                ], 'quantity_approved')
                ->withSum([
                    'complementaryItems as active_complementary_closed_units' => fn ($query) => $query
                        ->where('status', '<>', 'returned'),
                ], 'quantity_closed_missing')
                ->get([
                    'id',
                    'supplier_delivery_id',
                    'quantity_delivered',
                    'quantity_approved',
                    'quantity_closed_missing',
                ]);

            foreach ($parents as $parent) {
                $accepted = (int) $parent->quantity_approved
                    + (int) $parent->active_complementary_approved_units;
                $closed = (int) $parent->quantity_closed_missing
                    + (int) $parent->active_complementary_closed_units;

                $parentStatus = $accepted + $closed >= (int) $parent->quantity_delivered
                    ? ($closed > 0 ? 'closed' : 'approved')
                    : ($accepted > 0 ? 'partially_approved' : 'pending');

                $parent->forceFill(['status' => $parentStatus])->save();
                $affectedDeliveryIds->push($parent->supplier_delivery_id);
            }
        }

        $deliveryIds = $affectedDeliveryIds->unique()->values();

        // Aggregate all line states together instead of issuing one status
        // query for each affected delivery header.
        $summaries = DB::table('supplier_delivery_items')
            ->whereIn('supplier_delivery_id', $deliveryIds)
            ->select('supplier_delivery_id')
            ->selectRaw('COUNT(*) AS total_items')
            ->selectRaw("SUM(CASE WHEN status IN ('approved', 'closed') THEN 1 ELSE 0 END) AS completed_items")
            ->selectRaw("SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_items")
            ->selectRaw("SUM(CASE WHEN status IN ('approved', 'partially_approved', 'closed') THEN 1 ELSE 0 END) AS started_items")
            ->selectRaw("SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) AS returned_items")
            ->groupBy('supplier_delivery_id')
            ->get()
            ->keyBy('supplier_delivery_id');

        foreach ($deliveryIds as $deliveryId) {
            $summary = $summaries->get($deliveryId);

            if ($summary === null) {
                $status = 'pending';
            } elseif ((int) $summary->completed_items === (int) $summary->total_items) {
                $status = (int) $summary->closed_items > 0 ? 'closed' : 'approved';
            } elseif ((int) $summary->started_items > 0) {
                $status = 'partially_approved';
            } elseif ((int) $summary->returned_items === (int) $summary->total_items) {
                $status = 'returned';
            } else {
                $status = 'pending';
            }

            DB::table('supplier_deliveries')
                ->where('id', $deliveryId)
                ->update([
                    'status' => $status,
                    'updated_at' => now(),
                ]);
        }
    }
}
