<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkspaceInsightsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_modules_are_independent_and_enforced_on_direct_requests(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        $account = [
            'name' => 'María',
            'username' => 'maria',
            'password' => 'employee-pass',
            'password_confirmation' => 'employee-pass',
        ];
        $this->post(route('users.store'), $account + ['modules' => ['admin' => true]])->assertSessionHasErrors('modules');
        $this->post(route('users.store'), $account + ['modules' => [
            'can_move' => '0', 'can_count' => '1', 'can_report' => '0',
        ]])->assertSessionHasNoErrors();
        $user = User::where('username', 'maria')->firstOrFail();
        $this->post(route('logout'));
        $this->post(route('login.store'), $account)->assertSessionHas('inventory_role', 'employee');
        $this->product('Papel', 8);
        $this->product('Cartón', 0);
        $this->get(route('workspace.notifications'))->assertOk()
            ->assertSee('Cartón')->assertDontSee('Por recibir ·')->assertDontSee('Falta por pedir ·');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('id="registrar-movimiento"', false)
            ->assertDontSee(route('reports.index'))->assertSee(route('stock-count.index'));
        $this->get(route('stock-count.index'))->assertOk();
        $this->post(route('movements.store'))->assertForbidden();
        foreach (['reports.index', 'reports.monthly', 'reports.excel'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->post(route('logout'));
        $this->withSession(['admin_authenticated' => true])->put(route('users.update', $user), [
            'name' => 'María', 'username' => 'maria', 'record_version' => 1,
            'modules' => ['can_move' => '1', 'can_count' => '0', 'can_report' => '1'],
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'));
        $this->post(route('login.store'), $account);
        $this->get(route('stock-count.index'))->assertForbidden();
        $this->post(route('stock-count.store'))->assertForbidden();
        $this->get(route('reports.monthly'))->assertOk();
        $this->get(route('dashboard'))->assertSee('id="registrar-movimiento"', false);
    }

    public function test_background_requests_do_not_extend_the_session(): void
    {
        config(['inventory.idle_minutes' => 30]);
        $this->freezeTime();
        $this->withSession(['admin_authenticated' => true])->get(route('dashboard'))->assertOk();
        $this->travel(29)->minutes();
        $this->getJson(route('workspace.alerts'))->assertOk();
        $this->getJson(route('session.remaining'))->assertJsonPath('seconds', 60);
        $this->travel(1)->minute();
        $this->post(route('movements.store'))->assertRedirect(route('login'))
            ->assertSessionHasErrors('username')->assertSessionMissing('admin_authenticated');
    }

    public function test_navigation_resets_the_idle_timer(): void
    {
        config(['inventory.idle_minutes' => 30]);
        $this->freezeTime();
        $this->withSession(['admin_authenticated' => true])->get(route('dashboard'));
        $this->travel(20)->minutes();
        $this->get(route('workspace.notifications'))->assertOk();
        $this->travel(20)->minutes();
        $this->getJson(route('session.remaining'))->assertJsonPath('seconds', 600);
    }

    public function test_risk_filter_uses_only_recent_exits_and_excludes_existing_low_stock(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        $risk = $this->product('Reposición rápida', 5);
        $safe = $this->product('Estable', 8);
        $this->product('Sin unidades', 0);
        $this->product('Mínimo', 2);
        $this->movement($risk, 'exit', 30, today()->subDays(29));
        $this->movement($safe, 'exit', 90, today()->subDays(30));
        $this->movement($safe, 'entry', 90, today());
        DB::enableQueryLog();
        $this->get(route('workspace.notifications', ['priority' => 'risk']))->assertOk()
            ->assertSee('Reposición rápida')->assertSee('Reposición sugerida · 2')
            ->assertDontSee('Estable')->assertDontSee('Sin unidades')
            ->assertViewHas('products', fn ($items) => $items->count() === 1);
        $this->assertCount(1, collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'inventory_movements')));
        DB::disableQueryLog();
        $this->get(route('workspace.activity'))->assertOk()->assertSee('data-days-series', false);
    }

    public function test_monthly_comparison_crosses_year_and_handles_zero_base(): void
    {
        $this->travelTo(now()->setDate(2026, 2, 10));
        $this->withSession(['admin_authenticated' => true]);
        $product = $this->product('Caja', 15);
        $this->movement($product, 'entry', 10, '2025-12-31 23:59:59');
        $this->movement($product, 'entry', 20, '2026-01-01 00:00:00');
        $this->movement($product, 'exit', 5, '2026-01-31 23:59:59');
        $this->movement($product, 'exit', 1, '2026-02-01 00:00:00');
        $this->get(route('reports.monthly', ['month' => '2026-01']))->assertOk()
            ->assertViewHas('metrics', ['Entradas' => [10, 20], 'Salidas' => [0, 5], 'Cambio neto' => [10, 15]])
            ->assertSee('Sin base porcentual');
        $this->getJson(route('reports.monthly', ['month' => '2026-03']))->assertUnprocessable();
    }

    public function test_risk_is_sorted_by_coverage_and_empty_pages_keep_the_filter(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        $this->movement($this->product('Seis días', 12), 'exit', 60, today());
        $this->movement($this->product('Tres días', 3), 'exit', 30, today());
        $this->get(route('workspace.notifications', ['priority' => 'risk']))->assertOk()
            ->assertSeeInOrder(['Tres días', 'Seis días'])->assertDontSee('Páginas de notificaciones');
        $this->get(route('workspace.notifications', ['priority' => 'risk', 'page' => 8]))->assertOk()
            ->assertSee('Ir a la primera página')->assertSee('priority=risk');
    }

    public function test_replenishment_counts_only_outstanding_units_after_partial_receipts(): void
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $product = $this->product('Bobina', 0);
        $product->update(['minimum_stock' => 10]);
        $supplier = Supplier::create(['name' => 'Proveedor de prueba']);
        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id, 'status' => 'pending', 'created_by' => 'admin',
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id, 'quantity' => 7, 'quantity_received' => 0, 'unit_cost' => 100,
        ]);
        $this->post(route('purchases.receive', $order), [
            'received_before' => 0, 'received' => [$item->id => 2],
        ])->assertSessionHasNoErrors();
        $this->product('Otro artículo', 0);
        DB::enableQueryLog();
        $this->get(route('workspace.notifications'))->assertOk()
            ->assertSee('Reposición sugerida · 8')->assertSee('Por recibir · 5')->assertSee('Falta por pedir · 3');
        $this->assertCount(1, collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'purchase_order_items')));
        DB::disableQueryLog();
        $product->update(['minimum_stock' => 3]);
        $this->get(route('workspace.notifications'))->assertOk()->assertSee('Falta por pedir · 0');
    }

    public function test_equal_periods_exclude_later_days_and_handle_leap_years(): void
    {
        $this->travelTo(now()->setDate(2024, 4, 10));
        $this->withSession(['admin_authenticated' => true]);
        $product = $this->product('Bolsa', 4);
        $this->movement($product, 'entry', 7, '2024-02-29 23:59:59');
        $this->movement($product, 'entry', 3, '2024-03-10 23:59:59');
        $this->movement($product, 'exit', 2, '2024-03-29 23:59:59');
        $this->movement($product, 'exit', 1, '2024-03-30 00:00:00');
        $this->movement($product, 'exit', 4, '2024-04-10 00:00:00');
        $this->get(route('reports.monthly', ['month' => '2024-03', 'comparison' => 'equal']))->assertOk()
            ->assertSee('29/02/2024')->assertSee('29/03/2024')
            ->assertViewHas('metrics', ['Entradas' => [7, 3], 'Salidas' => [0, 2], 'Cambio neto' => [7, 1]]);
        $this->get(route('reports.monthly', ['comparison' => 'equal']))->assertOk()
            ->assertSee('10/03/2024')->assertSee('10/04/2024')
            ->assertViewHas('metrics', ['Entradas' => [3, 0], 'Salidas' => [0, 4], 'Cambio neto' => [3, -4]]);
        $this->getJson(route('reports.monthly', ['comparison' => 'unknown']))->assertUnprocessable();
    }

    private function product(string $name, int $stock): Product
    {
        return Product::create([
            'name' => $name, 'category' => 'Prueba', 'stock' => $stock,
            'minimum_stock' => 2, 'buy_price' => 100, 'sale_price' => 200,
        ]);
    }

    private function movement(Product $product, string $type, int $quantity, mixed $date): void
    {
        $movement = new InventoryMovement([
            'product_id' => $product->id, 'type' => $type, 'quantity' => $quantity,
            'stock_before' => 100, 'stock_after' => 100 + ($type === 'entry' ? $quantity : -$quantity),
            'notes' => 'Prueba', 'created_by' => 'admin',
        ]);
        $movement->created_at = $date;
        $movement->save();
    }
}
