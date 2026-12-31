<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE warehouse_costs (
                movement_id INTEGER PRIMARY KEY REFERENCES inventory_movements(id) ON DELETE CASCADE,
                cents INTEGER NOT NULL
            );
            CREATE TRIGGER warehouse_entry AFTER INSERT ON inventory_movements WHEN NEW.type = 'entry'
            BEGIN
                INSERT INTO warehouse_costs SELECT NEW.id, ROUND(COALESCE(buy_price,0)*100) FROM products WHERE id=NEW.product_id;
            END;
            CREATE TABLE warehouse_opening (
                product_id INTEGER PRIMARY KEY REFERENCES products(id) ON DELETE CASCADE,
                cents INTEGER NOT NULL, estimated INTEGER NOT NULL
            );
            INSERT INTO warehouse_opening SELECT id, ROUND(COALESCE(buy_price,0)*100), 1 FROM products;
            CREATE TRIGGER warehouse_initial AFTER INSERT ON products
            BEGIN
                INSERT INTO warehouse_opening VALUES(NEW.id,ROUND(COALESCE(NEW.buy_price,0)*100),0);
            END;
            CREATE TABLE reservation_reviews (
                reservation_id INTEGER PRIMARY KEY REFERENCES stock_reservations(id) ON DELETE CASCADE,
                reviewer_id INTEGER NOT NULL, reviewer_version INTEGER NOT NULL, created_at TEXT NOT NULL
            );
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER warehouse_entry; DROP TRIGGER warehouse_initial; DROP TABLE warehouse_costs; DROP TABLE warehouse_opening; DROP TABLE reservation_reviews;');
    }
};
