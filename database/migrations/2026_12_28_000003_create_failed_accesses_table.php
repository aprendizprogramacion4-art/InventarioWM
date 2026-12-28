<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('failed_accesses', function (Blueprint $table) {
            $table->id();
            $table->string('username', 100)->nullable();
            $table->string('reason', 20);
            $table->timestamp('created_at')->index();
            $table->index(['username', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_accesses');
    }
};
