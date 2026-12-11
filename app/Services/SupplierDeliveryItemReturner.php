<?php

namespace App\Services;

use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Returns supplier delivery lines for correction without changing inventory.
 *
 * The line update, immutable audit event, and parent delivery status sync are
 * kept in one transaction so a failure cannot leave a partial return behind.
 */
class SupplierDeliveryItemReturner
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

    public function returnForCorrection(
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

            if ((int) $locked->quantity_approved > 0
                || $locked->complementaryItems()->exists()
                || ! in_array($locked->status, ['pending', 'returned'], true)) {
                throw ValidationException::withMessages([
                    'item' => 'Una línea con unidades aprobadas, entregas complementarias o cerrada no se puede devolver para corrección.',
                ]);
            }

            $before = $this->eventRecorder->snapshot($locked);
            $notes = trim($notes);

            // SQLite does not enforce row-level locks. Compare the state read above
            // and ensure no complementary delivery appeared before changing the line.
            $updated = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->where('status', $locked->status)
                ->where('quantity_delivered', $locked->quantity_delivered)
                ->where('quantity_approved', $locked->quantity_approved)
                ->where('quantity_closed_missing', $locked->quantity_closed_missing)
                ->where('proposal_status', $locked->proposal_status)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('supplier_delivery_items as complements')
                        ->whereColumn('complements.complements_item_id', 'supplier_delivery_items.id');
                })
                ->update([
                    'status' => 'returned',
                    'return_notes' => $notes,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'item' => 'La línea cambió mientras se procesaba. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $locked->refresh();
            $this->eventRecorder->record(
                delivery: $delivery,
                item: $locked,
                action: 'returned_for_correction',
                quantity: null,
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
