<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('employee_id')->nullable()->index();
            $table->string('requested_by');
            $table->string('destination');
            $table->date('needed_on');
            $table->integer('quantity');
            $table->integer('delivered')->default(0);
            $table->integer('revision')->default(1);
            $table->string('state')->default('pending');
            $table->timestamps();
            $table->index(['product_id', 'state']);
            $table->index(['state', 'needed_on']);
        });
        Schema::create('reservation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('stock_reservations')->restrictOnDelete();
            $table->string('actor');
            $table->string('action');
            $table->integer('units');
            $table->string('notes')->nullable();
            $table->timestamp('created_at');
            $table->index(['reservation_id', 'id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER wm_reservation_initial BEFORE INSERT ON stock_reservations
            WHEN NEW.state <> 'pending' OR NEW.delivered <> 0 OR NEW.quantity NOT BETWEEN 1 AND 1000000
            BEGIN SELECT RAISE(ABORT, 'Solicitud inválida'); END;

            CREATE TRIGGER wm_reservation_transition BEFORE UPDATE ON stock_reservations
            WHEN NEW.product_id <> OLD.product_id OR NEW.quantity <> OLD.quantity OR NEW.revision <> OLD.revision + 1
              OR NOT (
                (OLD.state = 'pending' AND NEW.state IN ('reserved','released') AND NEW.delivered = 0)
                OR (OLD.state = 'reserved' AND (
                    (NEW.state = 'released' AND NEW.delivered = OLD.delivered)
                    OR (NEW.state = 'reserved' AND NEW.delivered > OLD.delivered AND NEW.delivered < NEW.quantity)
                    OR (NEW.state = 'completed' AND NEW.delivered = NEW.quantity)
                ))
              )
              OR (NEW.state = 'reserved' AND NEW.quantity - NEW.delivered +
                (SELECT COALESCE(SUM(quantity-delivered),0) FROM stock_reservations
                 WHERE product_id = NEW.product_id AND state = 'reserved' AND id <> OLD.id)
                > (SELECT stock FROM products WHERE id = NEW.product_id))
            BEGIN SELECT RAISE(ABORT, 'Cambio de reserva inválido'); END;

            CREATE TRIGGER wm_reserved_floor BEFORE UPDATE OF stock ON products
            WHEN NEW.stock < OLD.stock AND NEW.stock >= 0 AND NEW.stock <
                (SELECT COALESCE(SUM(quantity-delivered),0) FROM stock_reservations
                 WHERE product_id = OLD.id AND state = 'reserved')
            BEGIN SELECT RAISE(ABORT, 'Existen unidades reservadas'); END;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER wm_reserved_floor; DROP TRIGGER wm_reservation_transition; DROP TRIGGER wm_reservation_initial;');
        Schema::dropIfExists('reservation_events');
        Schema::dropIfExists('stock_reservations');
    }
};
