<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('supplier_id')
                ->nullable()
                ->after('role')
                ->constrained('suppliers')
                ->restrictOnDelete();

            $table->index(['role', 'supplier_id', 'is_active'], 'users_supplier_portal_lookup_index');
        });

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('El portal de proveedores de Inventario WM requiere SQLite.');
        }

        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX users_single_supplier_portal_user
            ON users (supplier_id)
            WHERE role = 'supplier' AND supplier_id IS NOT NULL;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER users_supplier_role_integrity_insert
            BEFORE INSERT ON users
            FOR EACH ROW
            WHEN (NEW.role = 'supplier' AND NEW.supplier_id IS NULL)
                OR (NEW.role <> 'supplier' AND NEW.supplier_id IS NOT NULL)
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: una cuenta de proveedor debe estar vinculada únicamente a su proveedor.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER users_supplier_role_integrity_update
            BEFORE UPDATE OF role, supplier_id ON users
            FOR EACH ROW
            WHEN (NEW.role = 'supplier' AND NEW.supplier_id IS NULL)
                OR (NEW.role <> 'supplier' AND NEW.supplier_id IS NOT NULL)
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: una cuenta de proveedor debe estar vinculada únicamente a su proveedor.');
            END;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS users_supplier_role_integrity_update');
        DB::unprepared('DROP TRIGGER IF EXISTS users_supplier_role_integrity_insert');
        DB::unprepared('DROP INDEX IF EXISTS users_single_supplier_portal_user');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_supplier_portal_lookup_index');
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
