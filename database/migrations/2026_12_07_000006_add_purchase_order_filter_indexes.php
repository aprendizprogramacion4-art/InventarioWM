<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropIndex('purchase_orders_status_index');
            $table->index('created_at', 'purchase_orders_created_at_index');
            $table->index(['supplier_id', 'created_at'], 'purchase_orders_supplier_created_at_index');
            $table->index(['status', 'created_at'], 'purchase_orders_status_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropIndex('purchase_orders_created_at_index');
            $table->dropIndex('purchase_orders_supplier_created_at_index');
            $table->dropIndex('purchase_orders_status_created_at_index');
            $table->index('status');
        });
    }
};
