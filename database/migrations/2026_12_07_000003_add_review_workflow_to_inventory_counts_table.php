<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_counts', function (Blueprint $table): void {
            // Existing records already changed stock before this workflow existed.
            $table->string('status', 24)->default('applied')->index();
            $table->string('reviewed_by', 100)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes', 450)->nullable();
            $table->unsignedInteger('stock_before_adjustment')->nullable();
            $table->unsignedInteger('stock_after_adjustment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_counts', function (Blueprint $table): void {
            $table->dropIndex('inventory_counts_status_index');
            $table->dropColumn([
                'status',
                'reviewed_by',
                'reviewed_at',
                'review_notes',
                'stock_before_adjustment',
                'stock_after_adjustment',
            ]);
        });
    }
};
