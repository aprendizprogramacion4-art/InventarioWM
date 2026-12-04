<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Las reglas de integridad de órdenes de compra requieren SQLite.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_orders_integrity_insert
            BEFORE INSERT ON purchase_orders
            FOR EACH ROW
            WHEN NEW.status <> 'pending'
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: una orden nueva debe iniciar pendiente.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_orders_integrity_status_update
            BEFORE UPDATE OF status ON purchase_orders
            FOR EACH ROW
            WHEN NEW.status NOT IN ('pending', 'partially_received', 'received')
                OR (
                    NEW.status = 'pending'
                    AND EXISTS (
                        SELECT 1 FROM purchase_order_items
                        WHERE purchase_order_id = NEW.id AND quantity_received > 0
                    )
                )
                OR (
                    NEW.status = 'partially_received'
                    AND (
                        NOT EXISTS (
                            SELECT 1 FROM purchase_order_items
                            WHERE purchase_order_id = NEW.id AND quantity_received > 0
                        )
                        OR NOT EXISTS (
                            SELECT 1 FROM purchase_order_items
                            WHERE purchase_order_id = NEW.id AND quantity_received < quantity
                        )
                    )
                )
                OR (
                    NEW.status = 'received'
                    AND (
                        NOT EXISTS (
                            SELECT 1 FROM purchase_order_items
                            WHERE purchase_order_id = NEW.id
                        )
                        OR EXISTS (
                            SELECT 1 FROM purchase_order_items
                            WHERE purchase_order_id = NEW.id AND quantity_received < quantity
                        )
                    )
                )
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el estado de la orden no coincide con sus cantidades recibidas.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_items_integrity_insert
            BEFORE INSERT ON purchase_order_items
            FOR EACH ROW
            WHEN NEW.quantity < 1
                OR NEW.quantity > 1000000
                OR NEW.quantity_received <> 0
                OR NEW.unit_cost < 0
                OR NEW.unit_cost > 99999999.99
                OR (
                    SELECT status FROM purchase_orders WHERE id = NEW.purchase_order_id
                ) <> 'pending'
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el detalle de compra contiene cantidades o costos inválidos.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_items_integrity_update
            BEFORE UPDATE ON purchase_order_items
            FOR EACH ROW
            WHEN NEW.purchase_order_id <> OLD.purchase_order_id
                OR NEW.quantity < 1
                OR NEW.quantity > 1000000
                OR NEW.quantity_received < OLD.quantity_received
                OR NEW.quantity_received < 0
                OR NEW.quantity_received > NEW.quantity
                OR NEW.unit_cost < 0
                OR NEW.unit_cost > 99999999.99
                OR (
                    OLD.quantity_received > 0
                    AND (
                        NEW.product_id <> OLD.product_id
                        OR NEW.quantity <> OLD.quantity
                        OR NEW.unit_cost <> OLD.unit_cost
                    )
                )
                OR (
                    SELECT status FROM purchase_orders WHERE id = OLD.purchase_order_id
                ) = 'received'
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: no se puede alterar un detalle recibido o exceder las cantidades solicitadas.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_items_integrity_delete
            BEFORE DELETE ON purchase_order_items
            FOR EACH ROW
            WHEN OLD.quantity_received > 0
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: no se puede eliminar un detalle con mercancía recibida.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_orders_integrity_delete
            BEFORE DELETE ON purchase_orders
            FOR EACH ROW
            WHEN EXISTS (
                SELECT 1 FROM purchase_order_items
                WHERE purchase_order_id = OLD.id AND quantity_received > 0
            )
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: no se puede eliminar una orden con recepciones registradas.');
            END;
        SQL);

        // Keep the header status derived from the line quantities. This avoids
        // stale or manually altered states after partial and multi-line receipts.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_items_refresh_order_status
            AFTER UPDATE OF quantity_received ON purchase_order_items
            FOR EACH ROW
            BEGIN
                UPDATE purchase_orders
                SET status = CASE
                    WHEN NOT EXISTS (
                        SELECT 1 FROM purchase_order_items
                        WHERE purchase_order_id = NEW.purchase_order_id
                            AND quantity_received < quantity
                    ) THEN 'received'
                    WHEN EXISTS (
                        SELECT 1 FROM purchase_order_items
                        WHERE purchase_order_id = NEW.purchase_order_id
                            AND quantity_received > 0
                    ) THEN 'partially_received'
                    ELSE 'pending'
                END,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = NEW.purchase_order_id;
            END;
        SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'purchase_order_items_refresh_order_status',
            'purchase_orders_integrity_delete',
            'purchase_order_items_integrity_delete',
            'purchase_order_items_integrity_update',
            'purchase_order_items_integrity_insert',
            'purchase_orders_integrity_status_update',
            'purchase_orders_integrity_insert',
        ] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
    }
};
