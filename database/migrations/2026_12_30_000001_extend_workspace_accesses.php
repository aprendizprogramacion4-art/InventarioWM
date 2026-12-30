<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_accesses', function (Blueprint $table) {
            $table->string('device', 80)->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 24)->nullable();
        });
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->index(['product_id', 'created_at'], 'movements_product_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropIndex('movements_product_date_index');
        });
        Schema::table('workspace_accesses', function (Blueprint $table) {
            $table->dropColumn(['device', 'ended_at', 'end_reason']);
        });
    }
};
