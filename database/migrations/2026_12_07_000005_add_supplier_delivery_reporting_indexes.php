<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_delivery_events', function (Blueprint $table): void {
            // Reports filter the event timeline by date, and approval rankings
            // filter by both action and date.
            $table->index('created_at', 'supplier_delivery_events_created_at_index');
            $table->index(
                ['action', 'created_at'],
                'supplier_delivery_events_action_created_at_index'
            );
        });

        Schema::table('supplier_deliveries', function (Blueprint $table): void {
            // Reports count deliveries by submission date. The supplier portal
            // lists one supplier's deliveries ordered by that same timestamp.
            $table->index('submitted_at', 'supplier_deliveries_submitted_at_index');
            $table->index(
                ['supplier_id', 'submitted_at'],
                'supplier_deliveries_supplier_submitted_at_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('supplier_delivery_events', function (Blueprint $table): void {
            $table->dropIndex('supplier_delivery_events_created_at_index');
            $table->dropIndex('supplier_delivery_events_action_created_at_index');
        });

        Schema::table('supplier_deliveries', function (Blueprint $table): void {
            $table->dropIndex('supplier_deliveries_submitted_at_index');
            $table->dropIndex('supplier_deliveries_supplier_submitted_at_index');
        });
    }
};
