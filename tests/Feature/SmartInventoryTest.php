<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SmartInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_review_scales_and_excludes_recent_activity_and_new_products(): void
    {
        $this->freezeTime();
        $this->withSession(['admin_authenticated' => true]);
        $old = today()->subDays(100);
        foreach (array_chunk(range(1, 2000), 100) as $ids) {
            DB::table('products')->insert(array_map(fn ($id) => [
                'id' => $id, 'name' => 'Artículo '.$id, 'sku' => 'WM-'.$id,
                'created_at' => $id === 1 ? today() : $old, 'stock' => 3,
            ], $ids));
        }
        foreach (array_chunk(range(1, 5000), 100) as $ids) {
            DB::table('inventory_movements')->insert(array_map(fn ($id) => [
                'product_id' => 1 + ($id % 1000), 'quantity' => 1, 'type' => 'entry',
                'created_at' => $id % 1000 === 0 ? $old : today()->subDays(29),
            ], $ids));
        }

        foreach ([30, 60, 90] as $days) {
            DB::enableQueryLog();
            $this->get(route('products.review', ['days' => $days]))->assertOk()
                ->assertViewHas('products', fn ($items) => $items->count() === 20
                    && $items->first()->id === 1001 && $items->hasMorePages());
            $queries = collect(DB::getQueryLog())->filter(fn ($entry) => str_contains($entry['query'], 'inventory_movements'));
            $this->assertCount(1, $queries);
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->getJson(route('products.review', ['days' => 45]))->assertUnprocessable();
    }

    public function test_duplicate_names_are_grouped_without_modifying_products(): void
    {
        foreach (['ÁRBOL   Azul', 'árbol azul', 'Árbol rojo'] as $name) {
            Product::create(['name' => $name, 'category' => 'Decoración']);
        }
        $this->withSession(['admin_authenticated' => true])
            ->get(route('products.review', ['mode' => 'duplicates']))->assertOk()
            ->assertViewHas('products', fn ($items) => $items->count() === 2 && (int) $items->first()->copies === 2)
            ->assertDontSee('Árbol rojo');
        $this->assertDatabaseCount('products', 3);
    }

    public function test_pending_orders_use_calendar_days_and_do_not_include_recent_orders(): void
    {
        $this->freezeTime();
        $supplier = Supplier::create(['name' => 'Proveedor WM']);
        foreach ([6, 7, 15] as $days) {
            $order = PurchaseOrder::create([
                'supplier_id' => $supplier->id, 'created_by' => 'admin',
                'reference' => 'Orden-'.$days, 'status' => 'pending',
            ]);
            DB::table('purchase_orders')->where('id', $order->id)->update(['created_at' => today()->subDays($days)->endOfDay()]);
        }
        $this->withSession(['admin_authenticated' => true])
            ->get(route('purchases.index', ['age' => 7]))->assertOk()
            ->assertViewHas('agingCount', 2)->assertSee('Orden-7')->assertSee('Orden-15')->assertDontSee('Orden-6');
    }

    public function test_custom_csv_limits_columns_and_preserves_requested_order(): void
    {
        Product::create(['sku' => 'WM-123', 'name' => '=Texto', 'category' => 'Privada', 'stock' => 8]);
        $this->withSession(['admin_authenticated' => true]);
        $csv = $this->get(route('reports.columns', ['columns' => ['stock', 'name']]))->assertOk()->streamedContent();
        $this->assertStringContainsString("Existencias;Producto\n8;'=Texto", $csv);
        $this->assertStringNotContainsString('Privada', $csv);
        $this->assertStringNotContainsString('WM-123', $csv);
        foreach ([[], ['name', 'name'], ['id']] as $fields) {
            $this->getJson(route('reports.columns', ['columns' => $fields]))->assertUnprocessable();
        }
    }

    public function test_device_history_reading_preference_and_employee_permissions(): void
    {
        Storage::fake('local');
        $employee = User::create([
            'name' => 'Ana', 'username' => 'ana', 'password' => 'employee-secret',
            'role' => 'employee', 'is_active' => true,
        ]);
        $employee->forceFill(['can_report' => false])->save();
        $this->withHeader('User-Agent', 'Windows Firefox/120 private-marker')
            ->post(route('login.store'), ['username' => 'ana', 'password' => 'employee-secret'])
            ->assertSessionHas('workspace_access_id');
        $this->postJson(route('profile.update'), ['display_name' => 'Ana', 'reading' => 'large'])->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee('data-reading="large"', false)->assertSee('id="wm-find"', false);
        $this->get(route('reports.columns', ['columns' => ['name']]))->assertForbidden();
        $this->post(route('logout'));
        $this->assertDatabaseHas('workspace_accesses', ['username' => 'ana', 'device' => 'Windows · Firefox', 'end_reason' => 'manual']);
        $this->withSession(['admin_authenticated' => true])->get(route('settings.edit'))
            ->assertSee('Windows · Firefox')->assertDontSee('private-marker')->assertSee('data-reading="standard"', false);
    }

    public function test_chart_works_backwards_from_current_stock(): void
    {
        $item = Product::create(['name' => 'Tinta', 'category' => 'Oficina', 'stock' => 9]);
        DB::table('inventory_movements')->insert([
            ['product_id' => $item->id, 'type' => 'entry', 'quantity' => 4, 'created_at' => today()->subDay()],
            ['product_id' => $item->id, 'type' => 'exit', 'quantity' => 2, 'created_at' => today()],
        ]);
        $this->withSession(['admin_authenticated' => true])->get(route('workspace.activity'))->assertOk()
            ->assertViewHas('opening', 7)->assertViewHas('closing', 9)
            ->assertViewHas('series', fn ($series) => $series[5]['stock'] === 11 && $series[6]['stock'] === 9);
    }
}
