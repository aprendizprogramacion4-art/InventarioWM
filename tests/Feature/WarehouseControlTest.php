<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WarehouseControlTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $stock = 10): Product
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);

        return Product::create(['name' => 'Caja azul', 'sku' => 'WM-R1', 'buy_price' => 10, 'stock' => $stock, 'minimum_stock' => 2, 'category' => 'General']);
    }

    private function requestUnits(Product $product, int $units): int
    {
        $token = (string) Str::uuid();
        $this->post(route('reservations.store'), [
            'token' => $token, 'needed_on' => today()->toDateString(),
            'product_id' => $product->id, 'quantity' => $units, 'destination' => 'Almacén sur',
        ])->assertSessionHasNoErrors();

        return DB::table('stock_reservations')->where('token', $token)->value('id');
    }

    private function reserve(Product $product, int $units): string
    {
        $url = route('reservations.decide', $this->requestUnits($product, $units));
        $this->post($url, ['decision' => 'reserve', 'revision' => 1])->assertSessionHasNoErrors();

        return $url;
    }

    public function test_weighted_average_preserves_entry_cost_and_values_exits(): void
    {
        $product = $this->product();
        $product->update(['buy_price' => 20]);
        $this->post(route('movements.store'), [
            'type' => 'entry', 'quantity' => 10, 'product_id' => $product->id, 'notes' => 'Compra local',
        ])->assertSessionHasNoErrors();
        $product->update(['buy_price' => 90]);
        $url = $this->reserve($product, 10);
        $this->post($url, ['revision' => 2, 'decision' => 'deliver', 'units' => 10, 'mode' => 'plain'])->assertSessionHasNoErrors();
        $this->get(route('warehouse.ledger', $product))->assertOk()->assertSee('15,00')->assertSee('150,00');
        $this->get(route('warehouse.index'))->assertOk()->assertSee('30 días ·')->assertSee('10 de 20 uds.');
        $this->get(route('warehouse.receipt', 1))->assertNotFound();
        $this->get(route('warehouse.receipt', 3))->assertOk()->assertSee('Unidades recibidas · 10');
        $this->get(route('reservations.index', ['state' => 'completed']))->assertOk()->assertSee('Firmar y descargar PDF');
    }

    public function test_supplier_draft_respects_open_orders_and_filters(): void
    {
        $product = $this->product(3);
        $supplier = Supplier::create(['name' => 'Abasto']);
        $product->update(['supplier_id' => $supplier->id, 'minimum_stock' => 9]);
        $this->post(route('purchases.store'), ['supplier_id' => $supplier->id, 'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 10],
        ]])->assertSessionHasNoErrors();
        $this->get(route('warehouse.index', ['supplier' => $supplier->id, 'days' => 7]))
            ->assertOk()->assertSee('Caja azul · 4 uds.')->assertSee('Sin consumo')->assertSee('data-sticker', false);
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->get(route('warehouse.index', ['days' => 8]))->assertSessionHasErrors('days');
    }

    public function test_location_and_camera_are_scoped(): void
    {
        $this->product();
        $category = DB::table('categories')->insertGetId(['name' => 'Ferretería']);
        $data = ['name' => 'Broca', 'category_id' => $category, 'sku' => 'BRO-1', 'stock' => 2, 'minimum_stock' => 1, 'aisle' => 'b'];
        $this->post(route('products.store'), $data)->assertSessionHasErrors('rack');
        $this->post(route('products.store'), $data + ['rack' => '4', 'level' => '02'])->assertSessionHasNoErrors();
        $this->get(route('warehouse.index', ['term' => 'Nivel 02']))->assertOk()->assertSee('Pasillo B · Estantería 4 · Nivel 02')
            ->assertDontSee('Caja azul')->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=()');
        $this->get(route('warehouse.camera'))->assertOk()->assertHeader('Permissions-Policy', 'camera=(self), geolocation=(), microphone=()');
        $this->get(route('products.scan', ['code' => 'BRO-1']))->assertRedirect(route('products.show', Product::where('sku', 'BRO-1')->first()));
    }

    public function test_critical_dispatch_requires_a_different_active_reviewer_even_for_partial_delivery(): void
    {
        $product = $this->product(120);
        $url = $this->reserve($product, 100);
        $payload = ['decision' => 'deliver', 'revision' => 2, 'units' => 1, 'mode' => 'plain'];
        $this->post($url, $payload)->assertSessionHasErrors('revision');
        $this->get(route('reservations.review'))->assertForbidden();
        $this->post(route('logout'));
        $user = User::create(['name' => 'Ana', 'username' => 'ana', 'password' => 'secret123', 'role' => 'employee', 'is_active' => true]);
        $this->post(route('login.store'), ['username' => 'ana', 'password' => 'secret123'])->assertSessionHas('inventory_role', 'employee');
        $this->get(route('warehouse.index'))->assertForbidden();
        $this->get(route('warehouse.ledger', $product))->assertForbidden();
        $this->get(route('warehouse.receipt', 1))->assertForbidden();
        $this->get(route('reservations.review'))->assertForbidden();
        config(['inventory.reviewer_id' => $user->id]);
        $this->get(route('reservations.review'))->assertOk()->assertSee('Almacén sur');
        $approval = route('reservations.endorse', 1);
        $this->post($approval, ['revision' => 2, 'confirm' => 1])->assertSessionHasNoErrors();
        $this->post($approval, ['revision' => 2, 'confirm' => 1])->assertSessionHasErrors('revision');
        $this->post(route('logout'));
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $user->update(['is_active' => false]);
        $this->post($url, ['revision' => 3] + $payload)->assertSessionHasErrors('revision');
        $this->assertSame(119, $product->fresh()->stock);
    }
}
