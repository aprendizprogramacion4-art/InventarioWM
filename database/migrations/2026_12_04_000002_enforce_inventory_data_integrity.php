<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

return new class extends Migration {
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Las reglas de integridad de Inventario WM requieren SQLite.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER products_integrity_insert
            BEFORE INSERT ON products
            FOR EACH ROW
            WHEN NEW.stock < 0
                OR NEW.stock > 1000000
                OR NEW.minimum_stock < 0
                OR NEW.minimum_stock > 1000000
                OR NEW.buy_price < 0
                OR NEW.buy_price > 999999999.99
                OR NEW.sale_price < 0
                OR NEW.sale_price > 999999999.99
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: existencias, mínimo o precios fuera de rango.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER products_integrity_update
            BEFORE UPDATE OF stock, minimum_stock, buy_price, sale_price ON products
            FOR EACH ROW
            WHEN NEW.stock < 0
                OR NEW.stock > 1000000
                OR NEW.minimum_stock < 0
                OR NEW.minimum_stock > 1000000
                OR NEW.buy_price < 0
                OR NEW.buy_price > 999999999.99
                OR NEW.sale_price < 0
                OR NEW.sale_price > 999999999.99
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: existencias, mínimo o precios fuera de rango.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER inventory_movements_integrity_insert
            BEFORE INSERT ON inventory_movements
            FOR EACH ROW
            WHEN NEW.type NOT IN ('entry', 'exit')
                OR NEW.quantity < 1
                OR NEW.quantity > 1000000
                OR (NEW.stock_before IS NULL AND NEW.stock_after IS NOT NULL)
                OR (NEW.stock_before IS NOT NULL AND NEW.stock_after IS NULL)
                OR (
                    NEW.stock_before IS NOT NULL
                    AND (
                        NEW.stock_before < 0
                        OR NEW.stock_before > 1000000
                        OR NEW.stock_after < 0
                        OR NEW.stock_after > 1000000
                        OR (NEW.type = 'entry' AND NEW.stock_after <> NEW.stock_before + NEW.quantity)
                        OR (NEW.type = 'exit' AND NEW.stock_after <> NEW.stock_before - NEW.quantity)
                    )
                )
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el movimiento o sus saldos no son válidos.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER inventory_movements_integrity_update
            BEFORE UPDATE OF type, quantity, stock_before, stock_after ON inventory_movements
            FOR EACH ROW
            WHEN NEW.type NOT IN ('entry', 'exit')
                OR NEW.quantity < 1
                OR NEW.quantity > 1000000
                OR (NEW.stock_before IS NULL AND NEW.stock_after IS NOT NULL)
                OR (NEW.stock_before IS NOT NULL AND NEW.stock_after IS NULL)
                OR (
                    NEW.stock_before IS NOT NULL
                    AND (
                        NEW.stock_before < 0
                        OR NEW.stock_before > 1000000
                        OR NEW.stock_after < 0
                        OR NEW.stock_after > 1000000
                        OR (NEW.type = 'entry' AND NEW.stock_after <> NEW.stock_before + NEW.quantity)
                        OR (NEW.type = 'exit' AND NEW.stock_after <> NEW.stock_before - NEW.quantity)
                    )
                )
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el movimiento o sus saldos no son válidos.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER inventory_counts_integrity_insert
            BEFORE INSERT ON inventory_counts
            FOR EACH ROW
            WHEN NEW.stock_before < 0
                OR NEW.stock_before > 1000000
                OR NEW.stock_counted < 0
                OR NEW.stock_counted > 1000000
                OR NEW.difference <> NEW.stock_counted - NEW.stock_before
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el resultado del conteo físico no es consistente.');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER inventory_counts_integrity_update
            BEFORE UPDATE OF stock_before, stock_counted, difference ON inventory_counts
            FOR EACH ROW
            WHEN NEW.stock_before < 0
                OR NEW.stock_before > 1000000
                OR NEW.stock_counted < 0
                OR NEW.stock_counted > 1000000
                OR NEW.difference <> NEW.stock_counted - NEW.stock_before
            BEGIN
                SELECT RAISE(ABORT, 'Inventario WM: el resultado del conteo físico no es consistente.');
            END;
        SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'inventory_counts_integrity_update',
            'inventory_counts_integrity_insert',
            'inventory_movements_integrity_update',
            'inventory_movements_integrity_insert',
            'products_integrity_update',
            'products_integrity_insert',
        ] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
    }
};
