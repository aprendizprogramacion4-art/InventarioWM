<?php

namespace App\Services;

use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes outstanding supplier delivery units that were not received.
 *
 * The shortage update, immutable audit event, and derived delivery statuses
 * remain atomic. This operation deliberately does not change inventory stock.
 */
class SupplierDeliveryMissingQuantityCloser
{
    private readonly SupplierDeliveryEventRecorder $eventRecorder;

    private readonly SupplierDeliveryStatusSynchronizer $statusSynchronizer;

    public function __construct(
        SupplierDeliveryEventRecorder $eventRecorder,
        SupplierDeliveryStatusSynchronizer $statusSynchronizer
    ) {
        $this->eventRecorder = $eventRecorder;
        $this->statusSynchronizer = $statusSynchronizer;
    }

    public function closeMissing(
        SupplierDelivery $delivery,
        SupplierDeliveryItem $item,
        string $notes,
        int|string|null $actorUserId,
        string $actorName,
        string $actorRole,
    ): void {
        DB::transaction(function () use (
            $delivery,
            $item,
            $notes,
            $actorUserId,
            $actorName,
            $actorRole
        ): void {
            $locked = SupplierDeliveryItem::query()
                ->whereKey($item->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            $toClose = $locked->quantityToDeliver();

            if ($toClose < 1 || ! in_array($locked->status, ['pending', 'partially_approved'], true)) {
                throw ValidationException::withMessages([
                    'item' => 'No hay unidades faltantes disponibles para cerrar en esta línea.',
                ]);
            }

            $before = $this->eventRecorder->snapshot($locked);
            $newClosed = (int) $locked->quantity_closed_missing + $toClose;
            $newPending = $locked->quantityPending() - $toClose;
            $nextStatus = $newPending > 0 ? 'partially_approved' : 'closed';
            $notes = trim($notes);

            // Recompute the outstanding quantity in SQL so a newly approved or
            // complementary quantity cannot be closed using a stale calculation.
            $updated = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->where('status', $locked->status)
                ->where('quantity_delivered', $locked->quantity_delivered)
                ->where('quantity_approved', $locked->quantity_approved)
                ->where('quantity_closed_missing', $locked->quantity_closed_missing)
                ->where('proposal_status', $locked->proposal_status)
                ->whereRaw(
                    'quantity_delivered - quantity_approved - quantity_closed_missing
                        - COALESCE((
                            SELECT SUM(quantity_delivered)
                            FROM supplier_delivery_items AS complements
                            WHERE complements.complements_item_id = supplier_delivery_items.id
                                AND complements.status <> ?
                        ), 0) = ?',
                    ['returned', $toClose]
                )
                ->update([
                    'quantity_closed_missing' => $newClosed,
                    'status' => $nextStatus,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'item' => 'La línea cambió mientras se cerraban las unidades faltantes. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $locked->refresh();
            $this->eventRecorder->record(
                delivery: $delivery,
                item: $locked,
                action: 'shortage_closed',
                quantity: $toClose,
                notes: $notes,
                before: $before,
                after: $this->eventRecorder->snapshot($locked),
                actorUserId: $actorUserId,
                actorName: $actorName,
                actorRole: $actorRole,
            );

            $this->statusSynchronizer->sync($delivery);
        });
    }
}
