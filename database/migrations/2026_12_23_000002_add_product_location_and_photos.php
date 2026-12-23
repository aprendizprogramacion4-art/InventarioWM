<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('location', 100)->nullable();
            $table->string('unit_label', 24)->nullable();
        });
        Schema::create('product_photos', function (Blueprint $table) {
            $table->foreignId('product_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('mime', 24);
            $table->mediumText('content');
            $table->string('fingerprint', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_photos');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['location', 'unit_label']);
        });
    }
};
