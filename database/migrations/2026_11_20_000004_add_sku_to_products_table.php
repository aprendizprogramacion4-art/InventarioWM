<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Some existing installations already have SKU from the earlier
        // catalog migration. Do not attempt to add the same column twice.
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
        // Keep SKU data intact to avoid deleting identifiers that may be
        // referenced by products or exports from an existing installation.
    }
};
