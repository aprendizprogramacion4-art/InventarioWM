<?php

namespace App\Services;

use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryEvent;
use App\Models\SupplierDeliveryItem;

/**
 * Records the immutable audit timeline for supplier delivery workflows.
 *
 * The caller owns the transaction. Keeping event writes inside that existing
 * transaction makes the state change and its audit record succeed or roll back
 * together.
 */
class SupplierDeliveryEventRecorder
{
    public function record(
        SupplierDelivery $delivery,
        ?SupplierDeliveryItem $item,
        string $action,
        ?int $quantity,
        ?string $notes,
        ?array $before,
        ?array $after,
        int|string|null $actorUserId,
        string $actorName,
        string $actorRole,
    ): SupplierDeliveryEvent {
        return SupplierDeliveryEvent::query()->create([
            'supplier_delivery_id' => $delivery->id,
            'supplier_delivery_item_id' => $item?->id,
            'actor_user_id' => $actorUserId,
            'actor_name' => $actorName,
            'actor_role' => $actorRole,
            'action' => $action,
            'quantity' => $quantity,
            'notes' => $notes,
            'before_data' => $before,
            'after_data' => $after,
            'created_at' => now(),
        ]);
    }

    /**
     * Capture the item state used by before/after audit snapshots.
     *
     * @return array<string, int|string|null>
     */
    public function snapshot(SupplierDeliveryItem $item): array
    {
        return [
            'product_id' => $item->product_id,
            'proposed_name' => $item->proposed_name,
            'proposed_sku' => $item->proposed_sku,
            'proposed_category' => $item->proposed_category,
            'proposal_status' => $item->proposal_status,
            'quantity_delivered' => (int) $item->quantity_delivered,
            'quantity_approved' => (int) $item->quantity_approved,
            'quantity_closed_missing' => (int) $item->quantity_closed_missing,
            'status' => $item->status,
        ];
    }
}
