<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WmOperationalFormsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_forms_render_shared_fields_and_keep_original_names(): void
    {
        $product = $this->product();
        $supplier = Supplier::create(['name' => 'Proveedor Operativo']);

        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'reference' => 'OC-OPS-001',
            'created_by' => 'admin',
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 8,
            'quantity_received' => 0,
            'unit_cost' => 2400,
        ]);

        $session = $this->adminSession();

        $this->withSession($session)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('for="movement-product-search"', false)
            ->assertSee('name="product_id"', false)
            ->assertSee('for="movement-type"', false)
            ->assertSee('for="movement-quantity"', false)
            ->assertSee('for="movement-notes"', false);

        $this->withSession($session)
            ->get(route('purchases.create'))
            ->assertOk()
            ->assertSee('for="purchase-supplier"', false)
            ->assertSee('name="supplier_id"', false)
            ->assertSee('for="purchase-reference"', false)
            ->assertSee('for="purchase-item-0-product-search"', false)
            ->assertSee('data-product-autocomplete', false)
            ->assertSee('name="items[0][product_id]"', false)
            ->assertSee('name="items[0][quantity]"', false)
            ->assertSee('name="items[0][unit_cost]"', false)
            ->assertSee('for="purchase-notes"', false)
            ->assertSee('id="purchase-supplier-hint"', false)
            ->assertSee('aria-describedby="purchase-supplier-hint"', false)
            ->assertSee('id="purchase-item-0-quantity-hint"', false)
            ->assertSee('aria-describedby="purchase-item-0-quantity-hint"', false)
            ->assertSee('id="purchase-item-0-unit-cost-hint"', false)
            ->assertSee('aria-describedby="purchase-item-0-unit-cost-hint"', false);

        $this->withSession($session)
            ->get(route('purchases.show', $order))
            ->assertOk()
            ->assertSee('for="purchase-received-'.$item->id.'"', false)
            ->assertSee('name="received['.$item->id.']"', false);

        $this->withSession($session)
            ->get(route('stock-count.index'))
            ->assertOk()
            ->assertSee('for="stock-count-product-search"', false)
            ->assertSee('name="product_id"', false)
            ->assertSee('for="stock-count-quantity"', false)
            ->assertSee('for="stock-count-notes"', false);
    }

    public function test_purchase_creation_validation_errors_are_displayed_by_the_shared_fields(): void
    {
        $this->from(route('purchases.create'))
            ->withSession($this->adminSession())
            ->post(route('purchases.store'), [
                'supplier_id' => '',
                'items' => [],
            ])
            ->assertRedirect(route('purchases.create'))
            ->assertSessionHasErrors(['supplier_id', 'items']);

        $this->withSession($this->adminSession())
            ->get(route('purchases.create'))
            ->assertOk()
            ->assertSee('id="purchase-supplier-error"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('field-error', false);
    }

    public function test_movement_and_physical_count_validation_errors_are_displayed(): void
    {
        $this->from(route('dashboard'))
            ->withSession($this->adminSession())
            ->post(route('movements.store'), [
                'type' => 'entry',
                'quantity' => 0,
                'notes' => '',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors(['product_id', 'quantity', 'notes']);

        $this->withSession($this->adminSession())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="movement-product-search-error"', false)
            ->assertSee('id="movement-quantity-error"', false)
            ->assertSee('id="movement-notes-error"', false);

        $this->from(route('stock-count.index'))
            ->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => '',
                'stock_counted' => -1,
            ])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHasErrors(['product_id', 'stock_counted']);

        $this->withSession($this->adminSession())
            ->get(route('stock-count.index'))
            ->assertOk()
            ->assertSee('id="stock-count-product-search-error"', false)
            ->assertSee('id="stock-count-quantity-error"', false);
    }

    public function test_purchase_receipt_item_error_is_attached_to_its_quantity_field(): void
    {
        $product = $this->product();
        $supplier = Supplier::create(['name' => 'Proveedor Recepción']);
        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'created_by' => 'admin',
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'quantity_received' => 0,
            'unit_cost' => 1000,
        ]);

        $this->from(route('purchases.show', $order))
            ->withSession($this->adminSession())
            ->post(route('purchases.receive', $order), [
                'received_before' => 0,
                'received' => [$item->id => 4],
            ])
            ->assertRedirect(route('purchases.show', $order))
            ->assertSessionHasErrors('received.'.$item->id);

        $this->withSession($this->adminSession())
            ->get(route('purchases.show', $order))
            ->assertOk()
            ->assertSee('id="purchase-received-'.$item->id.'-error"', false)
            ->assertSee('aria-invalid="true"', false);

        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertSame(5, $product->fresh()->stock);
    }

    private function product(): Product
    {
        return Product::create([
            'sku' => 'WM-OPS-'.uniqid(),
            'name' => 'Producto operativo',
            'category' => 'Pruebas',
            'stock' => 5,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);
    }

    private function adminSession(): array
    {
        return [
            'inventory_authenticated' => true,
            'inventory_role' => 'admin',
            'inventory_username' => 'admin',
            'admin_authenticated' => true,
        ];
    }
}
