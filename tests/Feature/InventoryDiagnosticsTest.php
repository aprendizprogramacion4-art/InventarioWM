<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InventoryDiagnostics;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class InventoryDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_and_admin_panel_check_the_installed_schema(): void
    {
        $this->artisan('inventory:doctor')->expectsOutput('Diagnóstico correcto.')->assertSuccessful();
        $this->get(route('settings.diagnostics'))->assertRedirect(route('login'));
        $this->withSession(['admin_authenticated' => true])->get(route('settings.edit'))
            ->assertOk()->assertSee('Esquema al día')->assertSee(route('settings.diagnostics'));

        DB::enableQueryLog();
        $this->get(route('settings.diagnostics'))->assertOk()
            ->assertSee('Claves foráneas activas')->assertDontSee(database_path())
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString('integrity_check', implode(' ', array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();
    }

    public function test_missing_access_log_and_pending_migration_are_reported_without_repairing_them(): void
    {
        $migration = '2026_12_28_000003_create_failed_accesses_table';
        DB::table('migrations')->where('migration', $migration)->delete();
        Schema::drop('failed_accesses');

        $output = new BufferedOutput;
        event(new CommandStarting('serve', new ArrayInput([]), $output));
        $this->assertStringContainsString('inventory:doctor', $output->fetch());

        $this->artisan('inventory:doctor')->expectsOutputToContain($migration)
            ->expectsOutputToContain('Falta la tabla · failed_accesses')->assertFailed();
        $this->withSession(['admin_authenticated' => true])->get(route('settings.diagnostics'))
            ->assertOk()->assertSee('Se requiere revisión')->assertSee($migration);
        $this->assertFalse(Schema::hasTable('failed_accesses'));
        $this->assertDatabaseMissing('migrations', ['migration' => $migration]);
    }

    public function test_missing_columns_are_detected_even_if_migrations_are_current(): void
    {
        DB::statement('ALTER TABLE failed_accesses RENAME COLUMN reason TO old_reason');
        $result = app(InventoryDiagnostics::class)->inspect();
        $this->assertFalse($result['healthy']);
        $this->assertSame([], $result['pending']);
        $this->assertContains('failed_accesses.reason', $result['columns']);
    }

    public function test_missing_settings_table_keeps_diagnostics_accessible(): void
    {
        Schema::drop('workspace_settings');
        $this->withSession(['admin_authenticated' => true])->get(route('settings.edit'))
            ->assertRedirect(route('settings.diagnostics'));
        $this->get(route('settings.diagnostics'))->assertOk()->assertSee('workspace_settings');
    }

    public function test_employees_cannot_read_diagnostics(): void
    {
        User::create([
            'name' => 'Ana', 'username' => 'ana', 'password' => 'employee-secret',
            'role' => 'employee', 'is_active' => true,
        ]);
        $this->post(route('login.store'), ['username' => 'ana', 'password' => 'employee-secret'])
            ->assertSessionHas('inventory_role', 'employee');
        $this->get(route('settings.diagnostics'))->assertForbidden()
            ->assertSee('Acceso restringido')->assertDontSee('inventory:doctor');
    }

    public function test_error_pages_and_json_do_not_disclose_exception_or_request_data(): void
    {
        config(['app.debug' => true]);
        Route::post('/test-doctor-error', function () {
            throw new RuntimeException('SQLSTATE private-value');
        });
        Route::get('/test-doctor-expired', fn () => abort(419, 'private-value'));

        $this->get('/test-doctor-missing')->assertNotFound()->assertSee('Página no encontrada');
        $this->get('/test-doctor-expired')->assertStatus(419)->assertSee('Sesión vencida')->assertDontSee('private-value');
        $this->post('/test-doctor-error', ['password' => 'secret-input'])->assertStatus(500)
            ->assertSee('No pudimos completar la operación')->assertDontSee('SQLSTATE')
            ->assertDontSee('secret-input')->assertDontSee('private-value')->assertDontSee(base_path());
        $this->postJson('/test-doctor-error')->assertStatus(500)
            ->assertExactJson(['message' => 'No pudimos completar la operación']);
    }

    public function test_settings_reject_conflicting_logo_actions_and_explain_validation_errors(): void
    {
        $this->withSession(['admin_authenticated' => true])->put(route('settings.update'), [
            'company' => ' ', 'remove_logo' => '1',
            'logo' => UploadedFile::fake()->create('logo.png', 257, 'image/png'),
        ])->assertSessionHasErrors([
            'company' => 'Escribe el nombre de la empresa.',
            'logo' => 'Elige entre subir un logotipo o quitar el actual.',
        ]);
        $this->get(route('settings.edit'))->assertSee('company-logo-error')->assertSee('company-company-error');
    }
}
