<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException('La bitácora de productos requiere SQLite.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER product_audits_immutable_update
            BEFORE UPDATE OF sku, product_name, action, changes, changed_by, created_at ON product_audits
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'La bitácora de productos no se puede modificar.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER product_audits_immutable_delete
            BEFORE DELETE ON product_audits
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'La bitácora de productos no se puede eliminar.');
            END;
        SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS product_audits_immutable_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS product_audits_immutable_update');
    }
};
