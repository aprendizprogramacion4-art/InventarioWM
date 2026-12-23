<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company', 100);
            $table->string('nit', 32)->nullable();
            $table->string('address', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->mediumText('logo')->nullable();
        });
        Schema::create('workspace_accesses', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->string('role', 32);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_accesses');
        Schema::dropIfExists('workspace_settings');
    }
};
