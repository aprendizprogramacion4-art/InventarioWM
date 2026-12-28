<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InventoryToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_scan_uses_index_and_labels_preserve_the_product(): void
    {
        $item = Product::create([
            'name' => 'Café', 'sku' => 'WM-0042', 'category' => 'Tienda',
            'stock' => 5, 'minimum_stock' => 2, 'buy_price' => 1000, 'sale_price' => 1500,
        ]);
        $this->get(route('products.scan', ['code' => 'wm-0042']))->assertRedirect(route('login'));
        $this->withSession(['admin_authenticated' => true]);
        $this->get(route('products.scan', ['code' => ' wm-0042 ']))->assertRedirect(route('products.show', $item));
        $this->get(route('products.scan', ['code' => 'WM-00']))->assertSessionHasErrors('code');
        $this->get(route('products.show', $item))->assertOk()->assertSee('data-label-code="WM-0042"', false);
        $this->get(route('dashboard'))->assertOk()->assertViewHas('potentialValue', 7500.0)
            ->assertSee('2.500,00 COP')->assertSee('33,3 %');
        $this->get(route('reports.index'))->assertOk()->assertSee('data-pdf=', false);
        $item->update(['sku' => str_repeat('W', 48)]);
        $this->get(route('products.show', $item))->assertSee('data-label-code="WM:'.$item->id.'"', false);
        $this->get(route('products.scan', ['code' => 'WM:'.$item->id]))->assertRedirect(route('products.show', $item));
        $plan = DB::select('EXPLAIN QUERY PLAN SELECT id FROM products WHERE sku = ? LIMIT 1', ['WM-0042']);
        $this->assertStringContainsString('SEARCH', $plan[0]->detail);
    }

    public function test_failed_accesses_do_not_store_arbitrary_input_or_passwords(): void
    {
        $account = User::create([
            'name' => 'Prueba', 'username' => 'warehouse', 'password' => 'employee-secret',
            'role' => 'employee', 'is_active' => false,
        ]);
        $this->post(route('login.store'), ['username' => 'unknown-text', 'password' => 'secret-1']);
        $this->post(route('login.store'), ['username' => $account->username, 'password' => 'secret-2']);
        $this->post(route('login.store'), ['username' => $account->username, 'password' => 'employee-secret'])
            ->assertSessionHasErrors(['username' => 'Usuario deshabilitado.']);
        $this->assertDatabaseCount('failed_accesses', 3);
        $this->assertDatabaseHas('failed_accesses', ['username' => null, 'reason' => 'invalid']);
        $this->withSession(['admin_authenticated' => true])->get(route('users.activity', ['action' => 'failed']))
            ->assertOk()->assertSee('Cuenta deshabilitada')->assertSee('Sin identificar')->assertSee('warehouse')
            ->assertDontSee('unknown-text')->assertDontSee('secret-2')->assertDontSee('employee-secret');
        $this->get(route('users.activity', ['action' => 'failed', 'employee' => 'warehouse']))
            ->assertOk()->assertDontSee('Sin identificar');
    }

    public function test_backup_list_excludes_private_paths_and_unrecognized_files(): void
    {
        Storage::fake('backuptest');
        $disk = Storage::disk('backuptest');
        config(['inventory.backup_directory' => $disk->path('')]);
        $disk->put('inventariowm_20261228_150000_000001_0123456789abcdef.sqlite', 'fixture');
        $disk->put('unexpected.sqlite', 'private');
        $this->withSession(['admin_authenticated' => true])->get(route('backups.index'))
            ->assertOk()->assertSee('Copias locales · 1')->assertDontSee('unexpected.sqlite')
            ->assertDontSee('0123456789abcdef')->assertDontSee($disk->path(''));
    }

    public function test_employee_preferences_persist_without_admin_access(): void
    {
        Storage::fake('local');
        User::create([
            'name' => 'Ana', 'username' => 'ana', 'password' => 'employee-secret',
            'role' => 'employee', 'is_active' => true,
        ]);
        $this->post(route('login.store'), ['username' => 'ana', 'password' => 'employee-secret'])
            ->assertSessionHas('inventory_role', 'employee');
        $this->postJson(route('profile.update'), ['display_name' => 'Ana', 'area' => 'Bodega 2', 'days' => 90])
            ->assertOk()->assertJsonPath('days', 90);
        $this->postJson(route('profile.update'), ['display_name' => 'Ana', 'days' => 45])->assertUnprocessable();
        $this->get(route('dashboard'))->assertOk()->assertSee('Bodega 2')->assertDontSee('Margen bruto potencial');
        $this->get(route('backups.index'))->assertForbidden();
        $this->post(route('backups.store'))->assertForbidden();
        $this->get(route('users.activity', ['action' => 'failed']))->assertForbidden();
    }
}
