<?php

namespace Tests\Feature;

use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class PhysicalInventoryCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_count_above_system_stock_creates_entry_and_preserves_count_record(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 14,
                'notes' => 'Conteo de estantería',
            ])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHas('status');

        $this->assertSame(14, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 4,
            'stock_before' => 10,
            'stock_after' => 14,
            'notes' => 'Ajuste por conteo físico: Conteo de estantería',
            'created_by' => 'admin',
        ]);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'product_name' => $product->name,
            'stock_before' => 10,
            'stock_counted' => 14,
            'difference' => 4,
            'counted_by' => 'admin',
            'notes' => 'Conteo de estantería',
        ]);
    }

    public function test_admin_count_below_system_stock_creates_exit_and_updates_balance(): void
    {
        $product = $this->createProduct(stock: 15);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 12,
                'notes' => 'Faltante encontrado durante el conteo',
            ])
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(12, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'exit',
            'quantity' => 3,
            'stock_before' => 15,
            'stock_after' => 12,
            'created_by' => 'admin',
        ]);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'stock_before' => 15,
            'stock_counted' => 12,
            'difference' => -3,
        ]);
    }

    public function test_count_without_difference_is_saved_without_creating_a_movement(): void
    {
        $product = $this->createProduct(stock: 8);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 8,
                'notes' => 'Verificación sin novedades',
            ])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHas('status', 'Conteo registrado para Producto de prueba. Las existencias coinciden y no se creó un movimiento.');

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 1);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'stock_before' => 8,
            'stock_counted' => 8,
            'difference' => 0,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_employee_can_record_a_count_and_is_saved_as_responsible_user(): void
    {
        $employee = User::create([
            'name' => 'Empleado de conteo',
            'username' => 'employee.count',
            'password' => Hash::make('clave-segura-123'),
            'role' => 'employee',
            'is_active' => true,
        ]);
        $product = $this->createProduct(stock: 4);

        $this->withSession($this->employeeSession($employee))
            ->get(route('stock-count.index'))
            ->assertOk()
            ->assertSee('Conteo físico');

        $this->withSession($this->employeeSession($employee))
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 6,
            ])
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'counted_by' => 'employee.count',
            'difference' => 2,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'created_by' => 'employee.count',
            'type' => 'entry',
            'quantity' => 2,
        ]);
    }

    public function test_count_rejects_negative_or_unreasonable_physical_stock(): void
    {
        $product = $this->createProduct(stock: 10);

        foreach ([-1, 1000001] as $quantity) {
            $this->from(route('stock-count.index'))
                ->withSession($this->adminSession())
                ->post(route('stock-count.store'), [
                    'product_id' => $product->id,
                    'stock_counted' => $quantity,
                ])
                ->assertRedirect(route('stock-count.index'))
                ->assertSessionHasErrors('stock_counted');
        }

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_guest_cannot_open_or_submit_physical_stock_counts(): void
    {
        $product = $this->createProduct(stock: 5);

        $this->get(route('stock-count.index'))->assertRedirect(route('login'));
        $this->post(route('stock-count.store'), [
            'product_id' => $product->id,
            'stock_counted' => 8,
        ])->assertRedirect(route('login'));

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 0);
    }

    public function test_count_record_failure_rolls_back_movement_and_stock_update(): void
    {
        $product = $this->createProduct(stock: 10);

        InventoryCount::creating(static function (InventoryCount $count): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->withSession($this->adminSession())
                ->post(route('stock-count.store'), [
                    'product_id' => $product->id,
                    'stock_counted' => 13,
                    'notes' => 'Prueba de reversión',
                ]);

            $this->fail('The count should fail when its audit record cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo guardar el registro del conteo físico.', $exception->getMessage());
        }

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_failed_movement_rolls_back_the_physical_count_record(): void
    {
        $product = $this->createProduct(stock: 10);

        InventoryMovement::creating(static function (InventoryMovement $movement): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->withSession($this->adminSession())
                ->post(route('stock-count.store'), [
                    'product_id' => $product->id,
                    'stock_counted' => 7,
                ]);

            $this->fail('The count should fail when the adjustment movement cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo registrar el ajuste del conteo físico.', $exception->getMessage());
        }

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_count_history_can_be_filtered_by_product_sku_and_responsible(): void
    {
        $product = $this->createProduct(stock: 10);
        InventoryCount::create([
            'product_id' => $product->id,
            'sku' => $product->sku,
            'product_name' => $product->name,
            'stock_before' => 10,
            'stock_counted' => 10,
            'difference' => 0,
            'counted_by' => 'admin',
            'notes' => 'Conteo de control',
        ]);
        InventoryCount::create([
            'sku' => 'OTRO-SKU',
            'product_name' => 'Otro producto',
            'stock_before' => 2,
            'stock_counted' => 1,
            'difference' => -1,
            'counted_by' => 'otro.usuario',
        ]);

        $this->withSession($this->adminSession())
            ->get(route('stock-count.index', ['search' => $product->sku]))
            ->assertOk()
            ->assertSee('Producto de prueba')
            ->assertSee('admin')
            ->assertDontSee('Otro producto');
    }

    public function test_count_snapshot_survives_product_deletion(): void
    {
        $product = $this->createProduct(stock: 3);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 3,
            ])
            ->assertRedirect(route('stock-count.index'));

        $count = InventoryCount::firstOrFail();

        $this->withSession($this->adminSession())
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertNull($count->fresh()->product_id);
        $this->assertSame($product->sku, $count->fresh()->sku);
        $this->assertSame($product->name, $count->fresh()->product_name);
    }

    private function createProduct(int $stock): Product
    {
        return Product::create([
            'sku' => 'WM-PRODUCTO-COUNT',
            'name' => 'Producto de prueba',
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
