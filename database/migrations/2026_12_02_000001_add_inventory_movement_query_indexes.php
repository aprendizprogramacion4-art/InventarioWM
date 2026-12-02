<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            // Supports the recent-movements list and date-ordered history pages.
            $table->index('created_at', 'inventory_movements_created_at_index');

            // Helps filtered history queries that combine product and movement type.
            $table->index(
                ['product_id', 'type', 'created_at'],
                'inventory_movements_product_type_created_at_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropIndex('inventory_movements_created_at_index');
            $table->dropIndex('inventory_movements_product_type_created_at_index');
        });
    }
};
