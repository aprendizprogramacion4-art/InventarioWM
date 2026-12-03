<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_purchase_order_without_changing_stock(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Uno']);
        $product = $this->product();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.store'), [
                'supplier_id' => $supplier->id,
                'reference' => 'OC-100',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 2400],
                ],
            ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', ['supplier_id' => $supplier->id, 'status' => 'pending', 'reference' => 'OC-100']);
        $this->assertDatabaseHas('purchase_order_items', ['product_id' => $product->id, 'quantity' => 10, 'quantity_received' => 0, 'unit_cost' => 2400]);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_admin_can_receive_a_partial_purchase_and_stock_is_updated(): void
    {
        $order = $this->order(quantity: 10);
        $item = $order->items()->first();
        $product = $item->product;

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->post(route('purchases.receive', $order), ['received' => [$item->id => 4]])
            ->assertRedirect(route('purchases.show', $order));

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(4, $item->fresh()->quantity_received);
        $this->assertSame('partially_received', $order->fresh()->status);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 4,
            'stock_before' => 4,
            'stock_after' => 8,
            'created_by' => 'admin',
        ]);
        $this->assertSame('2400.00', $product->fresh()->buy_price);
    }

    public function test_admin_can_finish_a_purchase_in_multiple_receipts(): void
    {
        $order = $this->order(quantity: 5);
        $item = $order->items()->first();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received' => [$item->id => 2]])
            ->assertRedirect();
        $this->post(route('purchases.receive', $order), ['received' => [$item->id => 3]])
            ->assertRedirect();

        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame(5, $item->fresh()->quantity_received);
        $this->assertSame(9, $item->product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_purchase_receipt_cannot_exceed_pending_quantity(): void
    {
        $order = $this->order(quantity: 3);
        $item = $order->items()->first();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received' => [$item->id => 4]])
            ->assertSessionHasErrors();

        $this->assertSame(4, $item->product->fresh()->stock);
        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_employee_cannot_manage_purchase_orders(): void
    {
        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => 'employee',
        ])->get(route('purchases.index'))->assertForbidden();
    }

    private function order(int $quantity): PurchaseOrder
    {
        $supplier = Supplier::create(['name' => 'Proveedor Compra']);
        $product = $this->product();

        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'created_by' => 'admin',
        ]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'quantity_received' => 0, 'unit_cost' => 2400]);

        return $order;
    }

    private function product(): Product
    {
        return Product::create([
            'sku' => 'WM-TEST-'.uniqid(),
            'name' => 'Producto de prueba',
            'category' => 'General',
            'stock' => 4,
            'minimum_stock' => 2,
            'buy_price' => 2000,
            'sale_price' => 3000,
        ]);
    }
}
