<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->string('received_by', 120);
            $table->dateTime('received_at')->index();
            $table->timestamps();
            $table->index(['purchase_order_id', 'received_at']);
        });

        Schema::create('purchase_order_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_receipt_id')
                ->constrained('purchase_order_receipts')
                ->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')
                ->constrained('purchase_order_items')
                ->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 10, 2);
            $table->timestamps();
            $table->unique(['purchase_order_receipt_id', 'purchase_order_item_id']);
            $table->index('purchase_order_item_id');
        });

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('El historial de recepciones requiere SQLite.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_receipts_integrity_insert
            BEFORE INSERT ON purchase_order_receipts
            FOR EACH ROW
            WHEN LENGTH(TRIM(NEW.received_by)) = 0
                OR COALESCE((
                    SELECT status FROM purchase_orders WHERE id = NEW.purchase_order_id
                ), '') NOT IN ('pending', 'partially_received')
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: no se puede registrar una recepción para esta orden.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_receipt_items_integrity_insert
            BEFORE INSERT ON purchase_order_receipt_items
            FOR EACH ROW
            WHEN NEW.quantity < 1
                OR NEW.quantity > 1000000
                OR NEW.unit_cost < 0
                OR NEW.unit_cost > 99999999.99
                OR NOT EXISTS (
                    SELECT 1
                    FROM purchase_order_items AS order_item
                    INNER JOIN purchase_order_receipts AS receipt
                        ON receipt.id = NEW.purchase_order_receipt_id
                    WHERE order_item.id = NEW.purchase_order_item_id
                        AND order_item.purchase_order_id = receipt.purchase_order_id
                        AND order_item.unit_cost = NEW.unit_cost
                        AND NEW.quantity <= order_item.quantity
                        AND (
                            SELECT COALESCE(SUM(existing.quantity), 0)
                            FROM purchase_order_receipt_items AS existing
                            WHERE existing.purchase_order_item_id = NEW.purchase_order_item_id
                        ) + NEW.quantity <= order_item.quantity_received
                )
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el detalle de recepción no coincide con la orden o sus cantidades.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_receipts_immutable_update
            BEFORE UPDATE ON purchase_order_receipts
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el historial de recepciones es inalterable.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_receipts_immutable_delete
            BEFORE DELETE ON purchase_order_receipts
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el historial de recepciones no se puede eliminar.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_receipt_items_immutable_update
            BEFORE UPDATE ON purchase_order_receipt_items
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: los detalles de recepción son inalterables.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER purchase_order_receipt_items_immutable_delete
            BEFORE DELETE ON purchase_order_receipt_items
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: los detalles de recepción no se pueden eliminar.');
            END;
        SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            foreach ([
                'purchase_order_receipt_items_immutable_delete',
                'purchase_order_receipt_items_immutable_update',
                'purchase_order_receipts_immutable_delete',
                'purchase_order_receipts_immutable_update',
                'purchase_order_receipt_items_integrity_insert',
                'purchase_order_receipts_integrity_insert',
            ] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }
        }

        Schema::dropIfExists('purchase_order_receipt_items');
        Schema::dropIfExists('purchase_order_receipts');
    }
};
