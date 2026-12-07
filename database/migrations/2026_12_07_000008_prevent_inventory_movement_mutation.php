<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER inventory_movements_immutable_update
            BEFORE UPDATE ON inventory_movements
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'El historial de movimientos no se puede modificar.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER inventory_movements_immutable_delete
            BEFORE DELETE ON inventory_movements
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'El historial de movimientos no se puede eliminar.');
            END;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inventory_movements_immutable_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS inventory_movements_immutable_update');
    }
};
