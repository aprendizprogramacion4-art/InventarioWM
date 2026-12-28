<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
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
