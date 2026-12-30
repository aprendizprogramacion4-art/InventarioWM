<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->date('promised_on')->nullable()->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by')->nullable();
            $table->text('cancel_reason')->nullable();
        });
        DB::statement('ALTER TABLE inventory_movements ADD COLUMN receipt_line_id INTEGER REFERENCES purchase_order_receipt_items(id)');
        DB::statement('CREATE INDEX movement_receipt ON inventory_movements(receipt_line_id, type)');
        DB::statement('CREATE INDEX movement_lot ON inventory_movements(product_id, lot)');
        Schema::create('otp_uses', function (Blueprint $table) {
            $table->string('token')->primary();
            $table->integer('expires');
        });

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER wm_cancel BEFORE UPDATE ON purchase_orders
            WHEN OLD.cancelled_at IS NOT NULL OR (NEW.cancelled_at IS NOT NULL AND
                (OLD.status <> 'pending' OR NEW.status <> 'pending' OR length(trim(coalesce(NEW.cancel_reason,''))) < 5
                OR length(trim(coalesce(NEW.cancelled_by,''))) = 0
                OR EXISTS (SELECT 1 FROM purchase_order_items WHERE purchase_order_id = OLD.id AND quantity_received > 0)))
            BEGIN SELECT RAISE(ABORT, 'Cancelación inválida'); END;
            CREATE TRIGGER wm_closed_line BEFORE UPDATE ON purchase_order_items
            WHEN EXISTS (SELECT 1 FROM purchase_orders WHERE id = OLD.purchase_order_id AND cancelled_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Orden cancelada'); END;
            CREATE TRIGGER wm_closed_delete BEFORE DELETE ON purchase_orders
            WHEN OLD.cancelled_at IS NOT NULL
            BEGIN SELECT RAISE(ABORT, 'Orden cancelada'); END;
            CREATE TRIGGER wm_closed_remove BEFORE DELETE ON purchase_order_items
            WHEN EXISTS (SELECT 1 FROM purchase_orders WHERE id = OLD.purchase_order_id AND cancelled_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Orden cancelada'); END;
            CREATE TRIGGER wm_closed_add BEFORE INSERT ON purchase_order_items
            WHEN EXISTS (SELECT 1 FROM purchase_orders WHERE id = NEW.purchase_order_id AND cancelled_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Orden cancelada'); END;
            CREATE TRIGGER wm_closed_receipt BEFORE INSERT ON purchase_order_receipts
            WHEN EXISTS (SELECT 1 FROM purchase_orders WHERE id = NEW.purchase_order_id AND cancelled_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Orden cancelada'); END;
            CREATE TRIGGER wm_return_limit BEFORE INSERT ON inventory_movements
            WHEN NEW.receipt_line_id IS NOT NULL AND NOT EXISTS (
                SELECT 1 FROM purchase_order_receipt_items r JOIN purchase_order_items i ON i.id = r.purchase_order_item_id
                WHERE r.id = NEW.receipt_line_id AND i.product_id = NEW.product_id
                AND (NEW.type = 'entry' OR NEW.reason = 'supplier_return')
                AND NEW.quantity + COALESCE((SELECT SUM(quantity) FROM inventory_movements
                    WHERE receipt_line_id = r.id AND type = NEW.type), 0) <= r.quantity
            )
            BEGIN SELECT RAISE(ABORT, 'Cantidad o producto de recepción inválido'); END;
        SQL);
    }

    public function down(): void
    {
        foreach (['wm_cancel', 'wm_closed_line', 'wm_closed_add', 'wm_closed_delete', 'wm_closed_remove', 'wm_closed_receipt', 'wm_return_limit'] as $trigger) {
            DB::statement("DROP TRIGGER IF EXISTS {$trigger}");
        }
        DB::statement('DROP INDEX movement_receipt');
        DB::statement('DROP INDEX movement_lot');
        DB::statement('ALTER TABLE inventory_movements DROP COLUMN receipt_line_id');
        DB::statement('DROP INDEX purchase_orders_promised_on_index');
        foreach (['promised_on', 'cancelled_at', 'cancelled_by', 'cancel_reason'] as $column) {
            DB::statement("ALTER TABLE purchase_orders DROP COLUMN {$column}");
        }
        Schema::dropIfExists('otp_uses');
    }
};
