<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_events', function (Blueprint $table) {
            $table->id();
            $table->string('actor');
            $table->string('action', 32);
            // Snapshots must survive deletion or reuse of a username.
            $table->unsignedBigInteger('employee_id');
            $table->string('username');
            $table->string('previous_username')->nullable();
            $table->timestamp('created_at');
            $table->index(['employee_id', 'id']);
            $table->index(['action', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_events');
    }
};
