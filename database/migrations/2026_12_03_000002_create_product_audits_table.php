<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 64);
            $table->string('product_name', 150);
            $table->string('action', 20);
            $table->json('changes')->nullable();
            $table->string('changed_by', 100);
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at', 'product_audits_created_at_index');
            $table->index(['action', 'created_at'], 'product_audits_action_created_at_index');
            $table->index(['product_id', 'created_at'], 'product_audits_product_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_audits');
    }
};
