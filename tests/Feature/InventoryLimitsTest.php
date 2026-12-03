<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_creation_rejects_unreasonable_stock_and_prices(): void
    {
        $category = Category::create(['name' => 'Límites']);

        $this->withSession(['admin_authenticated' => true])
            ->from(route('dashboard'))
            ->post(route('products.store'), [
                'sku' => 'WM-LIMIT-001',
                'name' => 'Producto fuera de límite',
                'category_id' => $category->id,
                'stock' => 1000001,
                'minimum_stock' => 1,
                'buy_price' => 1000,
                'sale_price' => 1500,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('stock');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_movement_cannot_exceed_maximum_inventory_balance(): void
    {
        $product = Product::create([
            'name' => 'Producto al límite',
            'category' => 'Límites',
            'stock' => 999999,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->from(route('dashboard'))
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 2,
                'notes' => 'Prueba de límite máximo',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 999999,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_movement_quantity_above_one_million_is_rejected(): void
    {
        $product = Product::create([
            'name' => 'Producto cantidad',
            'category' => 'Límites',
            'stock' => 0,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->from(route('dashboard'))
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 1000001,
                'notes' => 'Cantidad fuera del límite',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 0,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
