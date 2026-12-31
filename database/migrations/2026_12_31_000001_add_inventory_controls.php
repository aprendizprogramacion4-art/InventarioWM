<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['can_enter', 'can_exit', 'can_write_off', 'can_export_movements', 'can_export_reports', 'can_submit_count'] as $key) {
                $table->boolean($key)->default(true);
            }
        });
        Schema::create('receipt_links', function (Blueprint $table) {
            $table->foreignId('line_id')->primary()->constrained('purchase_order_receipt_items');
            $table->foreignId('movement_id')->unique()->constrained('inventory_movements');
            $table->string('actor');
            $table->timestamp('created_at');
        });
        Schema::create('product_cost_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('cents');
            $table->timestamp('created_at');
            $table->index(['product_id', 'id']);
        });
        Schema::create('loss_costs', function (Blueprint $table) {
            $table->foreignId('movement_id')->primary()->constrained('inventory_movements');
            $table->bigInteger('cents');
        });
        DB::statement('INSERT INTO product_cost_history(product_id, cents, created_at)
            SELECT id, ROUND(buy_price * 100), ? FROM products', [now()]);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER wm_initial_cost AFTER INSERT ON products
            BEGIN
                INSERT INTO product_cost_history(product_id, cents, created_at)
                VALUES(NEW.id, ROUND(NEW.buy_price * 100), COALESCE(NEW.created_at, CURRENT_TIMESTAMP));
            END;
            CREATE TRIGGER wm_changed_cost AFTER UPDATE OF buy_price ON products
            WHEN NEW.buy_price <> OLD.buy_price
            BEGIN
                INSERT INTO product_cost_history(product_id, cents, created_at)
                VALUES(NEW.id, ROUND(NEW.buy_price * 100), COALESCE(NEW.updated_at, CURRENT_TIMESTAMP));
            END;
            CREATE TRIGGER wm_loss_cost AFTER INSERT ON inventory_movements
            WHEN NEW.type = 'exit' AND NEW.reason IN ('loss', 'expired', 'damage')
            BEGIN
                INSERT INTO loss_costs(movement_id, cents)
                SELECT NEW.id, ROUND(buy_price * 100) FROM products WHERE id = NEW.product_id;
            END;
            CREATE INDEX wm_losses_period ON inventory_movements(reason, created_at) WHERE type = 'exit';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER wm_initial_cost; DROP TRIGGER wm_changed_cost; DROP TRIGGER wm_loss_cost; DROP INDEX wm_losses_period;');
        Schema::dropIfExists('loss_costs');
        Schema::dropIfExists('product_cost_history');
        Schema::dropIfExists('receipt_links');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['can_enter', 'can_exit', 'can_write_off', 'can_export_movements', 'can_export_reports', 'can_submit_count']);
        });
    }
};
