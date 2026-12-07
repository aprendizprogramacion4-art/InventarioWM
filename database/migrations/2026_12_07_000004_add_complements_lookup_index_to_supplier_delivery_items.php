<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_delivery_items', function (Blueprint $table): void {
            $table->index('complements_item_id', 'supplier_delivery_items_complements_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_delivery_items', function (Blueprint $table): void {
            $table->dropIndex('supplier_delivery_items_complements_lookup_index');
        });
    }
};
