<?php

namespace Tests\Feature;

use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Replenishment;
use App\Services\StockReservations;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockReservationTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $stock = 10): Product
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);

        return Product::create(['name' => 'Caja azul', 'sku' => 'WM-R1', 'stock' => $stock, 'minimum_stock' => 2, 'category' => 'General']);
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

    public function test_reservation_separates_units_and_delivers_once_per_revision(): void
    {
        $product = $this->product();
        $url = $this->reserve($product, 7);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(7, StockReservations::held($product->id));
        $this->get(route('dashboard'))->assertOk()->assertSee('3 libres');
        $this->get(route('reservations.index', ['q' => 'sur']))->assertOk()->assertSee('Almacén sur')->assertSee('Confirmar entrega');
        $this->getJson(route('products.lookup', ['q' => 'WM']))->assertOk()->assertJsonPath('data.0.available', 3);
        $this->post(route('movements.store'), [
            'type' => 'exit', 'quantity' => 4, 'notes' => 'Otra salida', 'product_id' => $product->id,
        ])->assertSessionHasErrors('quantity');
        $this->assertDatabaseCount('inventory_movements', 0);

        $payload = ['decision' => 'deliver', 'revision' => 2, 'units' => 4, 'mode' => 'plain'];
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasErrors('revision');
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertSame(3, StockReservations::held($product->id));
        $this->post($url, ['decision' => 'release', 'revision' => 3, 'note' => 'Cambio de plan'])->assertSessionHasNoErrors();
        $this->assertSame(0, StockReservations::held($product->id));
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('reservation_events', 4);
    }

    public function test_fefo_dispatch_reverts_if_dates_are_insufficient_and_splits_when_available(): void
    {
        $product = $this->product(2);
        $url = $this->reserve($product, 2);
        $delivery = ['decision' => 'deliver', 'revision' => 2, 'units' => 2, 'mode' => 'fefo'];
        $this->post($url, $delivery)->assertSessionHasErrors('units');
        $this->assertDatabaseHas('stock_reservations', ['state' => 'reserved', 'revision' => 2, 'delivered' => 0]);
        foreach ([6, 1] as $days) {
            $this->post(route('movements.store'), [
                'type' => 'entry', 'quantity' => 1, 'product_id' => $product->id, 'notes' => 'Reposición',
                'lot' => 'A'.$days, 'expires_on' => today()->addDays($days)->toDateString(),
            ])->assertSessionHasNoErrors();
        }
        $this->post($url, $delivery)->assertSessionHasNoErrors();
        $this->assertSame(['A1', 'A6'], InventoryMovement::where('type', 'exit')->orderBy('id')->pluck('lot')->all());
        $this->assertDatabaseHas('stock_reservations', ['state' => 'completed', 'delivered' => 2]);
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_approval_competes_for_free_stock_and_count_preserves_reservations(): void
    {
        $product = $this->product();
        $this->reserve($product, 8);
        $second = $this->requestUnits($product, 3);
        $this->post(route('reservations.decide', $second), ['decision' => 'reserve', 'revision' => 1])->assertSessionHasErrors('units');
        $this->post(route('stock-count.store'), ['product_id' => $product->id, 'stock_counted' => 7, 'notes' => 'Revisión'])->assertSessionHasNoErrors();
        $this->post(route('stock-count.approve', InventoryCount::firstOrFail()))->assertSessionHasErrors('review');
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', ['status' => 'pending']);
        $this->expectException(QueryException::class);
        DB::table('products')->where('id', $product->id)->update(['stock' => 7]);
    }

    public function test_replenishment_uses_available_units_and_accounts_for_open_orders(): void
    {
        $product = $this->product();
        $supplier = Supplier::create(['name' => 'Abasto']);
        $product->update(['supplier_id' => $supplier->id, 'minimum_stock' => 6]);
        $url = $this->reserve($product, 7);
        $this->get(route('workspace.notifications'))->assertOk()->assertSee('Caja azul');
        $this->get(route('purchases.plan', ['supplier' => $supplier->id]))->assertOk()->assertSee('3 libres de 10');
        $this->get(route('purchases.create', ['restock' => $product->id]))->assertOk()
            ->assertViewHas('restock', fn ($item) => $item->units_to_order === 3);
        $this->post(route('purchases.store'), ['supplier_id' => $supplier->id, 'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 10],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(1, app(Replenishment::class)->forProduct($product->id)->units_to_order);
        $this->post($url, ['decision' => 'release', 'revision' => 2, 'note' => 'Ya no se necesita'])->assertSessionHasNoErrors();
        $this->assertSame(0, app(Replenishment::class)->forProduct($product->id)->units_to_order);
    }

    public function test_reserved_units_cannot_be_returned_to_supplier(): void
    {
        $product = $this->product(0);
        $supplier = Supplier::create(['name' => 'Origen']);
        $this->post(route('purchases.store'), ['supplier_id' => $supplier->id, 'items' => [
            ['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 10],
        ]])->assertSessionHasNoErrors();
        $order = PurchaseOrder::firstOrFail();
        $this->post(route('purchases.receive', $order), [
            'received_before' => 0, 'received' => [$order->items->first()->id => 5],
        ])->assertSessionHasNoErrors();
        $this->reserve($product, 4);
        $line = $order->receipts->first()->items->first();
        $this->post(route('purchases.return', [$order, $line]), [
            'units' => 2, 'returned_before' => 0, 'justification' => 'Error de envío',
        ])->assertSessionHasErrors('units');
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_employee_cannot_see_or_approve_other_requests_or_post_duplicates(): void
    {
        $product = $this->product();
        $id = $this->requestUnits($product, 5);
        $this->post(route('logout'));
        $user = User::create(['name' => 'Ana', 'username' => 'ana', 'password' => 'secret123', 'role' => 'employee', 'is_active' => true]);
        $this->post(route('login.store'), ['username' => 'ana', 'password' => 'secret123'])->assertSessionHas('inventory_role', 'employee');
        $this->get(route('reservations.index'))->assertOk()->assertDontSee('Almacén sur');
        $this->post(route('reservations.decide', $id), ['revision' => 1, 'decision' => 'reserve'])->assertForbidden();
        $payload = ['product_id' => $product->id, 'quantity' => 2, 'token' => (string) Str::uuid(),
            'destination' => 'Oficina', 'needed_on' => today()->toDateString(), 'state' => 'reserved'];
        $this->post(route('reservations.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('reservations.store'), $payload)->assertSessionHasErrors('token');
        $this->assertDatabaseCount('stock_reservations', 2);
        $this->assertDatabaseHas('stock_reservations', ['employee_id' => $user->id, 'state' => 'pending']);
        $user->forceFill(['can_exit' => false])->save();
        $this->get(route('reservations.index'))->assertForbidden();
    }
}
