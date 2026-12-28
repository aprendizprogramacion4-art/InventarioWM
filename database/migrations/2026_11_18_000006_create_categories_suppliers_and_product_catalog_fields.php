<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->string('description', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->string('contact_name', 120)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('address', 255)->nullable();
                $table->timestamps();
            });
        }

        // SKU is managed by the dedicated 2026_11_20 migration.
        // Keep this migration compatible with databases where that migration
        // has already added the column.
        if (! Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            });
        }

        if (! Schema::hasColumn('products', 'supplier_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            });
        }

        $timestamp = now();

        DB::table('categories')->insertOrIgnore([
            'name' => 'General',
            'description' => 'Categoría predeterminada',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $defaultCategoryId = DB::table('categories')->where('name', 'General')->value('id');

        foreach (DB::table('products')->orderBy('id')->get(['id', 'category', 'category_id']) as $product) {
            $categoryName = trim((string) $product->category);

            if ($categoryName === '') {
                $categoryName = 'General';
            }

            DB::table('categories')->insertOrIgnore([
                'name' => $categoryName,
                'description' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $categoryId = DB::table('categories')->where('name', $categoryName)->value('id');

            DB::table('products')->where('id', $product->id)->update([
                'category_id' => $product->category_id ?: ($categoryId ?: $defaultCategoryId),
                'category' => $categoryName,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'category_id')) {
                $table->dropForeign(['category_id']);
                $table->dropColumn('category_id');
            }

            if (Schema::hasColumn('products', 'supplier_id')) {
                $table->dropForeign(['supplier_id']);
                $table->dropColumn('supplier_id');
            }
        });

        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('categories');
    }
};
