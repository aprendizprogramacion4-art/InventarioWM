<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The catalog migration (2026_11_18_000006) already creates this
        // column and its unique index. Keep this migration compatible with
        // databases where that earlier migration has already been applied.
        if (Schema::hasColumn('products', 'sku')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->string('sku', 40)->nullable();
        });

        DB::table('products')
            ->whereNull('sku')
            ->orderBy('id')
            ->chunkById(500, function ($products): void {
                foreach ($products as $product) {
                    DB::table('products')
                        ->where('id', $product->id)
                        ->update(['sku' => 'INV-'.str_pad((string) $product->id, 8, '0', STR_PAD_LEFT)]);
                }
            });

        Schema::table('products', function (Blueprint $table) {
            $table->unique('sku');
        });
    }

    public function down(): void
    {
        // Do not drop the column here: it may have been created by the
        // catalog migration and is still required by the products table.
        // The catalog migration owns the schema for this field.
    }
};
