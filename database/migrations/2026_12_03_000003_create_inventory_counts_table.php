<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('inventory_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 64);
            $table->string('product_name', 150);
            $table->unsignedInteger('stock_before');
            $table->unsignedInteger('stock_counted');
            $table->integer('difference');
            $table->string('counted_by', 100);
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at', 'inventory_counts_created_at_index');
            $table->index(['product_id', 'created_at'], 'inventory_counts_product_created_at_index');
            $table->index(['sku', 'created_at'], 'inventory_counts_sku_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_counts');
    }
};
