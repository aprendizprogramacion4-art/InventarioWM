<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryMovementWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_changed_preview_requires_review_before_saving_and_preserves_input(): void
    {
        $product = $this->createProduct(stock: 6);
        $payload = [
            'request_id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'type' => 'exit',
            'quantity' => 3,
            'notes' => 'Retiro para bodega',
            'expected_stock' => 10,
        ];

        $this->from(route('dashboard'))->withSession($this->adminSession())
            ->post(route('movements.store'), $payload)
            ->assertRedirect(route('dashboard'))->assertSessionHasErrors('quantity')
            ->assertSessionHasInput('notes', 'Retiro para bodega');
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->get(route('dashboard'))->assertOk()->assertSee('Las existencias cambiaron de 10 a 6')
            ->assertSee('name="expected_stock" value="6"', false);

        $payload['expected_stock'] = 6;
        $this->post(route('movements.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_zero_is_a_valid_expected_balance_but_an_empty_value_is_not(): void
    {
        $product = $this->createProduct(stock: 0);
        $this->withSession($this->adminSession());
        $payload = ['product_id' => $product->id, 'type' => 'entry', 'quantity' => 2, 'notes' => 'Reposición'];
        $this->post(route('movements.store'), $payload + ['expected_stock' => ''])->assertSessionHasErrors('expected_stock');
        $this->post(route('movements.store'), $payload + ['expected_stock' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_admin_can_register_an_entry_and_stock_balances_are_recorded(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 5,
                'notes' => 'Compra de mercancía',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'Movimiento de inventario registrado.');

        $this->assertSame(15, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 5,
            'stock_before' => 10,
            'stock_after' => 15,
            'notes' => 'Compra de mercancía',
            'created_by' => 'admin',
        ]);
    }

    public function test_admin_can_register_an_exit_without_making_stock_negative(): void
    {
        $product = $this->createProduct(stock: 8);

        $this->withSession($this->adminSession())
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'exit',
                'quantity' => 8,
                'notes' => 'Salida por venta',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'Movimiento de inventario registrado.');

        $this->assertSame(0, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'exit',
            'quantity' => 8,
            'stock_before' => 8,
            'stock_after' => 0,
            'created_by' => 'admin',
        ]);
    }

    public function test_exit_is_rejected_when_requested_quantity_exceeds_stock(): void
    {
        $product = $this->createProduct(stock: 4);

        $this->from(route('dashboard'))
            ->withSession($this->adminSession())
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'exit',
                'quantity' => 5,
                'notes' => 'Salida que no debe registrarse',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseMissing('inventory_movements', [
            'product_id' => $product->id,
            'notes' => 'Salida que no debe registrarse',
        ]);
    }

    public function test_entry_is_rejected_when_it_would_exceed_the_stock_limit(): void
    {
        $product = $this->createProduct(stock: 999999);

        $this->from(route('dashboard'))
            ->withSession($this->adminSession())
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 2,
                'notes' => 'Entrada por encima del límite',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(999999, $product->fresh()->stock);
        $this->assertDatabaseMissing('inventory_movements', [
            'product_id' => $product->id,
            'notes' => 'Entrada por encima del límite',
        ]);
    }

    public function test_manual_movement_is_rejected_when_stock_changes_after_it_was_read(): void
    {
        $product = $this->createProduct(stock: 5);
        $stockChanged = false;

        Product::retrieved(static function (Product $retrieved) use ($product, &$stockChanged): void {
            if (! $stockChanged && $retrieved->getKey() === $product->getKey()) {
                DB::table('products')
                    ->where('id', $product->id)
                    ->update(['stock' => 3]);

                $stockChanged = true;
            }
        });

        $this->from(route('dashboard'))
            ->withSession($this->adminSession())
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 2,
                'notes' => 'Entrada con saldo desactualizado',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('quantity');

        $this->assertTrue($stockChanged);
        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseMissing('inventory_movements', [
            'product_id' => $product->id,
            'notes' => 'Entrada con saldo desactualizado',
        ]);
    }

    public function test_initial_stock_is_recorded_as_an_entry_from_zero(): void
    {
        $category = Category::create(['name' => 'Abarrotes']);

        $this->withSession($this->adminSession())
            ->post(route('products.store'), [
                'sku' => 'ARROZ-500',
                'name' => 'Arroz de 500 gramos',
                'category_id' => $category->id,
                'stock' => 12,
                'minimum_stock' => 3,
                'buy_price' => 1800,
                'sale_price' => 2400,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status');

        $product = Product::where('sku', 'ARROZ-500')->firstOrFail();

        $this->assertSame(12, $product->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 12,
            'stock_before' => 0,
            'stock_after' => 12,
            'notes' => 'Existencia inicial del producto',
            'created_by' => 'admin',
        ]);
    }

    public function test_employee_can_register_movements_but_cannot_create_products(): void
    {
        $employee = User::create([
            'name' => 'Empleado de prueba',
            'username' => 'empleado_prueba',
            'password' => Hash::make('clave-segura-123'),
            'role' => 'employee',
            'is_active' => true,
        ]);
        $product = $this->createProduct(stock: 3);

        $this->withSession($this->employeeSession($employee))
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 2,
                'notes' => 'Reposición realizada por empleado',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'created_by' => 'empleado_prueba',
            'stock_before' => 3,
            'stock_after' => 5,
        ]);

        $this->withSession($this->employeeSession($employee))
            ->post(route('products.store'), [])
            ->assertForbidden();

        $this->assertDatabaseCount('products', 1);
    }

    public function test_inactive_employee_cannot_register_a_movement_with_an_old_session(): void
    {
        $employee = User::create([
            'name' => 'Empleado inactivo',
            'username' => 'empleado_inactivo',
            'password' => Hash::make('clave-segura-123'),
            'role' => 'employee',
            'is_active' => false,
        ]);
        $product = $this->createProduct(stock: 3);

        $this->withSession($this->employeeSession($employee))
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 2,
                'notes' => 'Intento de movimiento con cuenta inactiva',
            ])
            ->assertRedirect(route('login'));

        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseMissing('inventory_movements', [
            'product_id' => $product->id,
            'notes' => 'Intento de movimiento con cuenta inactiva',
        ]);
    }

    public function test_product_with_movement_history_cannot_be_deleted(): void
    {
        $product = $this->createProduct(stock: 5);
        InventoryMovement::create([
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 5,
            'stock_before' => 0,
            'stock_after' => 5,
            'notes' => 'Existencia inicial',
            'created_by' => 'admin',
        ]);

        $this->from(route('dashboard'))
            ->withSession($this->adminSession())
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    private function createProduct(string $name = 'Producto de prueba', int $stock = 10): Product
    {
        return Product::create([
            'sku' => 'SKU-'.strtoupper(str_replace(' ', '-', $name)),
            'name' => $name,
            'category' => 'Pruebas',
            'stock' => $stock,
            'minimum_stock' => 2,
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

    private function employeeSession(User $employee): array
    {
        return [
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ];
    }
}
