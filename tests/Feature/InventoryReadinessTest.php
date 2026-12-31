<?php

namespace Tests\Feature;

use App\Services\InventoryDiagnostics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_reports_missing_production_configuration_without_printing_secrets(): void
    {
        config(['app.debug' => true, 'inventory.admin_password_hash' => 'hidden-example']);
        $this->artisan('inventory:preflight', ['--production' => true])
            ->expectsOutputToContain('[OK] Importador Excel')
            ->expectsOutputToContain('[REVISAR] APP_DEBUG')
            ->doesntExpectOutputToContain('hidden-example')
            ->assertFailed();
    }

    public function test_full_diagnostics_identify_a_missing_loss_trigger(): void
    {
        DB::statement('DROP TRIGGER wm_loss_cost');
        $result = app(InventoryDiagnostics::class)->inspect(true);
        $this->assertFalse($result['healthy']);
        $this->assertFalse($result['checks']['Registro automático de costos y bajas']);
    }
}
