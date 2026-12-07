<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_counts', function (Blueprint $table): void {
            // The composite index covers status-filtered history ordered by date.
            $table->dropIndex('inventory_counts_status_index');
            $table->index(['status', 'created_at'], 'inventory_counts_status_created_at_index');

            // Used to prevent more than one pending count for the same product.
            $table->index(['product_id', 'status'], 'inventory_counts_product_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_counts', function (Blueprint $table): void {
            $table->dropIndex('inventory_counts_status_created_at_index');
            $table->dropIndex('inventory_counts_product_status_index');
            $table->index('status');
        });
    }
};
