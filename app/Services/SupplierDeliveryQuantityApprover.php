<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Applies an administrator's quantity approval as one atomic inventory operation.
 *
 * The service owns the transaction because stock, movement history, product
 * cost audit, delivery event, and derived delivery statuses must succeed together.
 */
class SupplierDeliveryQuantityApprover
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

    public function approve(
        SupplierDelivery $delivery,
        SupplierDeliveryItem $item,
        int $quantity,
        ?string $notes,
        int|string|null $actorUserId,
        string $actorName,
        string $actorRole,
    ): void {
        DB::transaction(function () use (
            $delivery,
            $item,
            $quantity,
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

            if ($locked->product_id === null || $locked->proposal_status === 'pending') {
                throw ValidationException::withMessages([
                    'quantity' => 'Primero debes aprobar la propuesta de producto y vincularla al catálogo.',
                ]);
            }

            if (! in_array($locked->status, ['pending', 'partially_approved'], true)) {
                throw ValidationException::withMessages([
                    'quantity' => 'Esta línea no está disponible para aprobación.',
                ]);
            }

            $pending = $locked->quantityPending();

            if ($quantity > $pending) {
                throw ValidationException::withMessages([
                    'quantity' => "Solo quedan {$pending} unidades pendientes de aprobación.",
                ]);
            }

            $product = Product::query()->whereKey($locked->product_id)->lockForUpdate()->firstOrFail();
            $stockBefore = (int) $product->stock;

            if ($stockBefore > 1000000 - $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'La aprobación superaría el límite máximo de existencias del producto.',
                ]);
            }

            $newApproved = (int) $locked->quantity_approved + $quantity;
            $newPending = $pending - $quantity;
            $nextStatus = $newPending > 0
                ? 'partially_approved'
                : ((int) $locked->quantity_closed_missing > 0 ? 'closed' : 'approved');

            $updated = DB::table('supplier_delivery_items')
                ->where('id', $locked->id)
                ->where('supplier_delivery_id', $delivery->id)
                ->where('status', $locked->status)
                ->where('product_id', $locked->product_id)
                ->where('proposal_status', $locked->proposal_status)
                ->where('quantity_delivered', $locked->quantity_delivered)
                ->where('quantity_approved', $locked->quantity_approved)
                ->where('quantity_closed_missing', $locked->quantity_closed_missing)
                ->whereRaw(
                    "quantity_approved + ? + quantity_closed_missing + COALESCE((SELECT SUM(quantity_delivered) FROM supplier_delivery_items AS complements WHERE complements.complements_item_id = supplier_delivery_items.id AND complements.status <> 'returned'), 0) <= quantity_delivered",
                    [$quantity]
                )
                ->update([
                    'quantity_approved' => $newApproved,
                    'status' => $nextStatus,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => 'La línea cambió mientras se procesaba. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $unitCost = number_format((float) $locked->unit_cost, 2, '.', '');
            $oldCost = number_format((float) $product->buy_price, 2, '.', '');
            $stockUpdated = DB::table('products')
                ->where('id', $product->id)
                ->where('stock', $stockBefore)
                ->where('stock', '<=', 1000000 - $quantity)
                ->increment('stock', $quantity, [
                    'buy_price' => $unitCost,
                    'updated_at' => now(),
                ]);

            if ($stockUpdated !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => 'El stock cambió durante la aprobación. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $movement = new InventoryMovement([
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => $quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockBefore + $quantity,
                'notes' => 'Aprobación de entrega de proveedor #'.$delivery->id
                    .($delivery->reference ? ' · '.$delivery->reference : ''),
                'created_by' => $actorName,
            ]);

            if (! $movement->save()) {
                throw new RuntimeException('No se pudo registrar el movimiento de la entrega aprobada.');
            }

            if ($oldCost !== $unitCost) {
                ProductAudit::create([
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'product_name' => $product->name,
                    'action' => 'updated',
                    'changes' => ['buy_price' => ['old' => $oldCost, 'new' => $unitCost]],
                    'changed_by' => $actorName,
                ]);
            }

            $locked->refresh();
            $this->eventRecorder->record(
                delivery: $delivery,
                item: $locked,
                action: 'quantity_approved',
                quantity: $quantity,
                notes: trim((string) $notes) ?: 'Unidades aprobadas por el administrador.',
                before: [
                    'quantity_approved' => $newApproved - $quantity,
                    'quantity_pending' => $pending,
                    'stock_before' => $stockBefore,
                ],
                after: [
                    'quantity_approved' => $newApproved,
                    'quantity_pending' => $newPending,
                    'stock_after' => $stockBefore + $quantity,
                ],
                actorUserId: $actorUserId,
                actorName: $actorName,
                actorRole: $actorRole,
            );

            $this->statusSynchronizer->sync($delivery);
        });
    }
}
