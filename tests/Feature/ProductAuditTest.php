<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProductAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_creation_records_audit_details_and_initial_stock_stays_in_movement_history(): void
    {
        $category = Category::create(['name' => 'Abarrotes']);

        $this->withSession($this->adminSession('admin.wm'))
            ->post(route('products.store'), [
                'sku' => 'ARROZ-500',
                'name' => 'Arroz 500 gramos',
                'category_id' => $category->id,
                'stock' => 12,
                'minimum_stock' => 3,
                'buy_price' => 1800,
                'sale_price' => 2400,
            ])
            ->assertRedirect(route('dashboard'));

        $product = Product::where('sku', 'ARROZ-500')->firstOrFail();
        $audit = ProductAudit::where('action', 'created')->firstOrFail();

        $this->assertSame($product->id, $audit->product_id);
        $this->assertSame('ARROZ-500', $audit->sku);
        $this->assertSame('Arroz 500 gramos', $audit->product_name);
        $this->assertSame('admin.wm', $audit->changed_by);
        $this->assertSame(['old' => null, 'new' => 'ARROZ-500'], $audit->changes['sku']);
        $this->assertSame(['old' => null, 'new' => 'Abarrotes'], $audit->changes['category']);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'stock_before' => 0,
            'stock_after' => 12,
        ]);
    }

    public function test_product_update_records_only_the_fields_that_changed(): void
    {
        $oldCategory = Category::create(['name' => 'Bebidas']);
        $newCategory = Category::create(['name' => 'Despensa']);
        $supplier = Supplier::create(['name' => 'Proveedor nuevo']);
        $product = $this->createProduct($oldCategory, [
            'sku' => 'CAFE-250',
            'name' => 'Café 250 gramos',
        ]);

        $this->withSession($this->adminSession('jefe.turno'))
            ->put(route('products.update', $product), [
                'sku' => 'CAFE-500',
                'name' => 'Café 500 gramos',
                'category_id' => $newCategory->id,
                'supplier_id' => $supplier->id,
                'minimum_stock' => 4,
                'buy_price' => 3000,
                'sale_price' => 1500,
            ])
            ->assertRedirect(route('dashboard'));

        $audit = ProductAudit::where('action', 'updated')->firstOrFail();

        $this->assertSame('jefe.turno', $audit->changed_by);
        $this->assertSame([
            'old' => 'CAFE-250',
            'new' => 'CAFE-500',
        ], $audit->changes['sku']);
        $this->assertSame([
            'old' => 'Bebidas',
            'new' => 'Despensa',
        ], $audit->changes['category']);
        $this->assertSame(['old' => null, 'new' => 'Proveedor nuevo'], $audit->changes['supplier']);
        $this->assertArrayNotHasKey('sale_price', $audit->changes);
        $this->assertSame('CAFE-500', $product->fresh()->sku);
    }

    public function test_unchanged_product_update_does_not_create_audit_noise(): void
    {
        $category = Category::create(['name' => 'Aseo']);
        $product = $this->createProduct($category);

        $this->withSession($this->adminSession())
            ->put(route('products.update', $product), [
                'sku' => $product->sku,
                'name' => $product->name,
                'category_id' => $category->id,
                'supplier_id' => null,
                'minimum_stock' => $product->minimum_stock,
                'buy_price' => $product->buy_price,
                'sale_price' => $product->sale_price,
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('product_audits', 0);
    }

    public function test_product_deletion_preserves_audit_snapshot_without_breaking_existing_rules(): void
    {
        $category = Category::create(['name' => 'Limpieza']);
        $product = $this->createProduct($category);

        $this->withSession($this->adminSession())
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('dashboard'));

        $audit = ProductAudit::where('action', 'deleted')->firstOrFail();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertNull($audit->product_id);
        $this->assertSame($product->sku, $audit->sku);
        $this->assertSame($product->name, $audit->product_name);
        $this->assertSame('admin', $audit->changed_by);
        $this->assertSame($product->name, $audit->changes['name']['old']);
        $this->assertNull($audit->changes['name']['new']);
    }

    public function test_product_with_movements_cannot_be_deleted_or_audited_as_deleted(): void
    {
        $category = Category::create(['name' => 'Pruebas']);
        $product = $this->createProduct($category);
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
        $this->assertDatabaseCount('product_audits', 0);
    }

    public function test_product_audit_history_cannot_be_modified_or_deleted(): void
    {
        $audit = ProductAudit::create([
            'sku' => 'AUDIT-001',
            'product_name' => 'Producto auditado',
            'action' => 'updated',
            'changes' => ['name' => ['old' => 'Anterior', 'new' => 'Nuevo']],
            'changed_by' => 'admin',
        ]);

        try {
            DB::table('product_audits')
                ->where('id', $audit->id)
                ->update(['changed_by' => 'usuario-alterado']);

            $this->fail('La base de datos debe impedir la modificación de la bitácora.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('La bitácora de productos no se puede modificar', $exception->getMessage());
        }

        try {
            DB::table('product_audits')->where('id', $audit->id)->delete();

            $this->fail('La base de datos debe impedir la eliminación de la bitácora.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('La bitácora de productos no se puede eliminar', $exception->getMessage());
        }

        $this->assertDatabaseHas('product_audits', [
            'id' => $audit->id,
            'sku' => 'AUDIT-001',
            'product_name' => 'Producto auditado',
            'changed_by' => 'admin',
        ]);
    }

    public function test_admin_can_filter_audit_history_and_employee_cannot_open_it(): void
    {
        $audit = ProductAudit::create([
            'sku' => 'LECHE-1L',
            'product_name' => 'Leche entera 1 litro',
            'action' => 'updated',
            'changes' => ['name' => ['old' => 'Leche', 'new' => 'Leche entera 1 litro']],
            'changed_by' => 'admin',
        ]);
        ProductAudit::create([
            'sku' => 'JABON-1',
            'product_name' => 'Jabón de baño',
            'action' => 'created',
            'changes' => ['name' => ['old' => null, 'new' => 'Jabón de baño']],
            'changed_by' => 'admin',
        ]);

        $this->withSession($this->adminSession())
            ->get(route('product-audits.index', ['action' => 'updated', 'search' => 'LECHE']))
            ->assertOk()
            ->assertSee('Bitácora de cambios')
            ->assertSee('Leche entera 1 litro')
            ->assertSee('Actualización')
            ->assertDontSee('Jabón de baño');

        $employee = User::create([
            'name' => 'Empleado de prueba',
            'username' => 'empleado.audit',
            'password' => Hash::make('clave-segura-123'),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])->get(route('product-audits.index'))->assertForbidden();

        $this->assertNotNull($audit->fresh());
    }

    private function createProduct(Category $category, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'sku' => 'PRODUCTO-PRUEBA',
            'name' => 'Producto de prueba',
            'category' => $category->name,
            'category_id' => $category->id,
            'stock' => 0,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ], $overrides));
    }

    private function adminSession(string $username = 'admin'): array
    {
        return [
            'inventory_authenticated' => true,
            'inventory_role' => 'admin',
            'inventory_username' => $username,
            'admin_authenticated' => true,
        ];
    }
}
