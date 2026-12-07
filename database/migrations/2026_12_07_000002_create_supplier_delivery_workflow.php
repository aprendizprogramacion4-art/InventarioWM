<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('reference', 80)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->index(['supplier_id', 'created_at']);
        });

        Schema::create('supplier_delivery_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('complements_item_id')->nullable();
            $table->string('proposed_name', 150)->nullable();
            $table->string('proposed_sku', 64)->nullable();
            $table->string('proposed_category', 100)->nullable();
            $table->string('proposal_status', 30)->default('not_applicable');
            $table->unsignedInteger('quantity_delivered');
            $table->unsignedInteger('quantity_approved')->default(0);
            $table->unsignedInteger('quantity_closed_missing')->default(0);
            $table->decimal('unit_cost', 10, 2);
            $table->string('status', 30)->default('pending')->index();
            $table->text('return_notes')->nullable();
            $table->timestamps();

            $table->foreign('complements_item_id')
                ->references('id')
                ->on('supplier_delivery_items')
                ->restrictOnDelete();

            $table->index(['supplier_delivery_id', 'status']);
            $table->index(['product_id', 'status']);
        });

        Schema::create('supplier_delivery_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_delivery_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_delivery_item_id')->nullable()
                ->constrained('supplier_delivery_items')
                ->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 120);
            $table->string('actor_role', 30);
            $table->string('action', 40);
            $table->unsignedInteger('quantity')->nullable();
            $table->text('notes')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->timestamp('created_at');

            $table->index(['supplier_delivery_id', 'created_at']);
            $table->index(['supplier_delivery_item_id', 'created_at']);
        });

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('El flujo de entregas de Inventario WM requiere SQLite.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_delivery_items_integrity_insert
            BEFORE INSERT ON supplier_delivery_items
            FOR EACH ROW
            WHEN NEW.quantity_delivered < 1
                OR NEW.quantity_delivered > 1000000
                OR NEW.quantity_approved < 0
                OR NEW.quantity_closed_missing < 0
                OR NEW.quantity_approved + NEW.quantity_closed_missing > NEW.quantity_delivered
                OR NEW.unit_cost < 0
                OR NEW.unit_cost > 99999999.99
                OR (NEW.product_id IS NULL AND (NEW.proposed_name IS NULL OR TRIM(NEW.proposed_name) = ''))
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: la línea de entrega contiene cantidades, costo o producto no válidos.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_delivery_complements_integrity_insert
            BEFORE INSERT ON supplier_delivery_items
            FOR EACH ROW
            WHEN NEW.complements_item_id IS NOT NULL
                AND (
                    SELECT COALESCE(SUM(quantity_delivered), 0)
                    FROM supplier_delivery_items
                    WHERE complements_item_id = NEW.complements_item_id
                        AND status <> 'returned'
                ) + NEW.quantity_delivered > (
                    SELECT quantity_delivered - quantity_approved - quantity_closed_missing
                    FROM supplier_delivery_items
                    WHERE id = NEW.complements_item_id
                )
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: la entrega complementaria supera las unidades faltantes.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_delivery_parent_capacity_integrity_update
            BEFORE UPDATE OF quantity_delivered, quantity_approved, quantity_closed_missing
            ON supplier_delivery_items
            FOR EACH ROW
            WHEN (
                SELECT COALESCE(SUM(quantity_delivered), 0)
                FROM supplier_delivery_items
                WHERE complements_item_id = OLD.id
                    AND status <> 'returned'
            ) > NEW.quantity_delivered - NEW.quantity_approved - NEW.quantity_closed_missing
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: la línea principal ya tiene unidades comprometidas en entregas complementarias.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_delivery_complements_integrity_update
            BEFORE UPDATE OF complements_item_id, quantity_delivered, status ON supplier_delivery_items
            FOR EACH ROW
            WHEN NEW.complements_item_id IS NOT NULL
                AND (
                    SELECT COALESCE(SUM(quantity_delivered), 0)
                    FROM supplier_delivery_items
                    WHERE complements_item_id = NEW.complements_item_id
                        AND id <> OLD.id
                        AND status <> 'returned'
                ) + NEW.quantity_delivered > (
                    SELECT quantity_delivered - quantity_approved - quantity_closed_missing
                    FROM supplier_delivery_items
                    WHERE id = NEW.complements_item_id
                )
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: la entrega complementaria supera las unidades faltantes.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_delivery_items_integrity_update
            BEFORE UPDATE OF product_id, proposed_name, quantity_delivered, quantity_approved, quantity_closed_missing, unit_cost
            ON supplier_delivery_items
            FOR EACH ROW
            WHEN NEW.quantity_delivered < 1
                OR NEW.quantity_delivered > 1000000
                OR NEW.quantity_approved < 0
                OR NEW.quantity_closed_missing < 0
                OR NEW.quantity_approved + NEW.quantity_closed_missing > NEW.quantity_delivered
                OR NEW.unit_cost < 0
                OR NEW.unit_cost > 99999999.99
                OR (NEW.product_id IS NULL AND (NEW.proposed_name IS NULL OR TRIM(NEW.proposed_name) = ''))
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: la línea de entrega contiene cantidades, costo o producto no válidos.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_delivery_events_immutable_update
            BEFORE UPDATE ON supplier_delivery_events
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el historial de entregas no se puede modificar.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_delivery_events_immutable_delete
            BEFORE DELETE ON supplier_delivery_events
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el historial de entregas no se puede eliminar.');
            END;
        SQL);
    }

    public function down(): void
    {
        foreach ([
            'supplier_delivery_parent_capacity_integrity_update',
            'supplier_delivery_complements_integrity_update',
            'supplier_delivery_complements_integrity_insert',
            'supplier_delivery_events_immutable_delete',
            'supplier_delivery_events_immutable_update',
            'supplier_delivery_items_integrity_update',
            'supplier_delivery_items_integrity_insert',
        ] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }

        Schema::dropIfExists('supplier_delivery_events');
        Schema::dropIfExists('supplier_delivery_items');
        Schema::dropIfExists('supplier_deliveries');
    }
};
