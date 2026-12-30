<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_grouped_order_rechecks_all_lines_and_does_not_duplicate_a_purchase(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        $supplier = Supplier::create(['name' => 'Bodega norte']);
        $a = $this->product('AA', $supplier->id);
        $b = $this->product('BB', $supplier->id);
        $other = $this->product('CC', Supplier::create(['name' => 'Bodega sur'])->id);
        $plan = route('purchases.plan', ['supplier' => $supplier->id]);
        $this->get($plan)->assertOk()->assertSee('Producto AA')->assertDontSee('Producto CC');
        $this->get(route('purchases.create', ['group' => $supplier->id, 'products' => [$other->id]]))
            ->assertRedirect($plan);
        $url = route('purchases.create', ['group' => $supplier->id, 'products' => [$a->id, $b->id]]);
        $this->get($url)->assertOk()->assertViewHas('lines', fn ($lines) => $lines->pluck('expected')->all() === [4, 4]);
        $payload = [
            'supplier_id' => $supplier->id, 'group' => $supplier->id,
            'items' => [
                ['product_id' => $a->id, 'quantity' => 4, 'expected' => 4, 'unit_cost' => '12.50'],
                ['product_id' => $b->id, 'quantity' => 4, 'expected' => 4, 'unit_cost' => '14.00'],
            ],
        ];
        $b->update(['minimum_stock' => 7]);
        $this->from($url)->post(route('purchases.store'), $payload)->assertSessionHasErrors('items');
        $this->assertDatabaseCount('purchase_orders', 0);
        $payload['items'][1]['expected'] = 6;
        $this->get($url)->assertOk()->assertViewHas('lines', fn ($lines) => $lines[1]['quantity'] === 6);
        $this->post(route('purchases.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('purchases.store'), $payload)->assertSessionHasErrors('items');
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseCount('purchase_order_items', 2);
        $this->assertSame(1, $b->fresh()->stock);
        $this->get($plan)->assertOk()->assertDontSee('Producto AA')
            ->assertViewHas('products', fn ($page) => $page->first()->units_to_order === 2);
    }

    public function test_performance_and_costs_use_actual_receipts_and_one_price_per_supplier(): void
    {
        $this->freezeTime();
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $supplier = Supplier::create(['name' => 'Bodega norte']);
        $other = Supplier::create(['name' => 'Bodega sur']);
        $product = $this->product('WM', $supplier->id);
        foreach ([[$supplier, 30, 20], [$supplier, 15, 5], [$other, 20, 2]] as [$vendor, $price, $days]) {
            $order = PurchaseOrder::create(['supplier_id' => $vendor->id, 'created_by' => 'admin', 'status' => 'pending']);
            DB::table('purchase_orders')->where('id', $order->id)->update(['created_at' => now()->subDays($days)]);
            $line = $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'quantity_received' => 0, 'unit_cost' => $price]);
            $this->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$line->id => 1]])
                ->assertSessionHasNoErrors();
        }
        $this->get(route('purchases.show', $order))->assertOk()->assertSee('Descargar orden en PDF');
        $this->get(route('purchases.performance', ['days' => 7]))->assertOk()->assertSee('50,0 %')->assertSee('12,5 días');
        $this->get(route('purchases.costs', $product))->assertOk()
            ->assertViewHas('prices', fn ($page) => $page->pluck('unit_cost')->map(fn ($n) => (int) $n)->all() === [15, 20])
            ->assertViewHas('history', fn ($rows) => $rows->count() === 3);
    }

    public function test_abc_and_idle_capital_exclude_recent_stock_from_idle_totals_only(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        foreach ([80, 15, 5, 0] as $cost) {
            $product = $this->product('WM-'.$cost, null, $cost);
            if ($cost === 80) {
                DB::table('products')->where('id', $product->id)->update(['created_at' => today()->subDays(91)]);
            }
        }
        $this->get(route('dashboard'))->assertOk()->assertSee('Guía rápida')
            ->assertViewHas('idleCapital', fn ($row) => (int) $row->amount === 80 && $row->items_count === 1);
        $this->get(route('inventory.abc'))->assertOk()
            ->assertViewHas('products', fn ($page) => $page->pluck('grade')->all() === ['A', 'B', 'C', 'C']);
        $this->get(route('inventory.abc', ['grade' => 'B']))->assertOk()->assertSee('Producto WM-15')->assertDontSee('Producto WM-80');
    }

    public function test_revocation_is_per_access_and_blocks_the_next_request(): void
    {
        $session = ['admin_authenticated' => true, 'inventory_role' => 'admin', 'inventory_username' => 'admin'];
        $row = ['role' => 'admin', 'username' => 'admin', 'created_at' => now()];
        $mine = DB::table('workspace_accesses')->insertGetId($row);
        $other = DB::table('workspace_accesses')->insertGetId($row);
        $this->withSession($session + ['workspace_access_id' => $mine]);
        $this->post(route('settings.revoke', $mine))->assertForbidden();
        $this->post(route('settings.revoke', $other))->assertRedirect(route('settings.edit'));
        $this->assertDatabaseHas('workspace_accesses', ['id' => $other, 'end_reason' => 'revoked']);
        $this->get(route('dashboard'))->assertOk();
        $this->withSession(['workspace_access_id' => $other])->get(route('dashboard'))
            ->assertRedirect(route('login'))->assertSessionMissing('admin_authenticated');
    }

    public function test_employees_cannot_see_admin_analytics_or_revoke_access(): void
    {
        User::create(['name' => 'Ana', 'username' => 'ana', 'password' => 'employee-secret', 'role' => 'employee', 'is_active' => true]);
        $this->post(route('login.store'), ['username' => 'ana', 'password' => 'employee-secret']);
        foreach (['purchases.plan', 'purchases.performance', 'inventory.abc'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->post(route('settings.revoke', 123))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Capital inmovilizado')->assertDontSee('Agrupar por proveedor');
    }

    private function product(string $sku, ?int $supplier, int $cost = 10): Product
    {
        return Product::create([
            'name' => 'Producto '.$sku, 'sku' => $sku, 'category' => 'General', 'supplier_id' => $supplier,
            'stock' => 1, 'minimum_stock' => 5, 'buy_price' => $cost, 'sale_price' => 100,
        ]);
    }
}
