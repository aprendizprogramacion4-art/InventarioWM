<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_category(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->post(route('categories.store'), [
                'name' => 'Aseo',
                'description' => 'Productos de limpieza',
            ])
            ->assertRedirect(route('categories.index'));

        $this->assertDatabaseHas('categories', [
            'name' => 'Aseo',
            'description' => 'Productos de limpieza',
        ]);
    }

    public function test_admin_can_update_a_category_and_sync_product_category_names(): void
    {
        $category = Category::create(['name' => 'Abarrotes', 'description' => 'Alimentos']);
        $product = Product::create([
            'sku' => 'WM-ARROZ-003',
            'name' => 'Arroz',
            'category' => 'Abarrotes',
            'category_id' => $category->id,
            'stock' => 0,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('categories.update', $category), [
                'name' => 'Granos',
                'description' => 'Arroz, fríjol y otros granos',
            ])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('status', 'Categoría actualizada correctamente.');

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Granos',
            'description' => 'Arroz, fríjol y otros granos',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
            'category' => 'Granos',
        ]);
    }

    public function test_category_name_must_remain_unique_when_updating(): void
    {
        $first = Category::create(['name' => 'Aseo']);
        Category::create(['name' => 'Bebidas']);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('categories.update', $first), [
                'name' => 'Bebidas',
                'description' => 'Duplicada',
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('categories', ['id' => $first->id, 'name' => 'Aseo']);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::create(['name' => 'Abarrotes']);

        Product::create([
            'sku' => 'WM-ARROZ-004',
            'name' => 'Arroz',
            'category' => 'Abarrotes',
            'category_id' => $category->id,
            'stock' => 0,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->delete(route('categories.destroy', $category))
            ->assertRedirect()
            ->assertSessionHasErrors('category');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_admin_can_create_a_supplier(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->post(route('suppliers.store'), [
                'name' => 'Distribuciones WM',
                'contact_name' => 'María Pérez',
                'phone' => '3001234567',
                'email' => 'ventas@example.com',
                'address' => 'Barranquilla',
            ])
            ->assertRedirect(route('suppliers.index'));

        $this->assertDatabaseHas('suppliers', [
            'name' => 'Distribuciones WM',
            'contact_name' => 'María Pérez',
            'phone' => '3001234567',
            'email' => 'ventas@example.com',
        ]);
    }

    public function test_admin_can_update_a_supplier_without_changing_product_relationships(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor inicial']);
        $category = Category::create(['name' => 'Bebidas']);
        $product = Product::create([
            'sku' => 'WM-JUGO-001',
            'name' => 'Jugo',
            'category' => 'Bebidas',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'stock' => 0,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('suppliers.update', $supplier), [
                'name' => 'Proveedor actualizado',
                'contact_name' => 'Ana Gómez',
                'phone' => '3019876543',
                'email' => 'contacto@example.com',
                'address' => 'Cali',
            ])
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('status', 'Proveedor actualizado correctamente.');

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'name' => 'Proveedor actualizado',
            'contact_name' => 'Ana Gómez',
            'phone' => '3019876543',
            'email' => 'contacto@example.com',
            'address' => 'Cali',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'supplier_id' => $supplier->id,
        ]);
    }

    public function test_supplier_name_must_remain_unique_when_updating(): void
    {
        $first = Supplier::create(['name' => 'Proveedor A']);
        Supplier::create(['name' => 'Proveedor B']);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('suppliers.update', $first), [
                'name' => 'Proveedor B',
                'contact_name' => '',
                'phone' => '',
                'email' => '',
                'address' => '',
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('suppliers', ['id' => $first->id, 'name' => 'Proveedor A']);
    }

    public function test_supplier_with_products_cannot_be_deleted(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor principal']);
        $category = Category::create(['name' => 'Bebidas']);

        Product::create([
            'sku' => 'WM-JUGO-002',
            'name' => 'Jugo',
            'category' => 'Bebidas',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'stock' => 0,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->delete(route('suppliers.destroy', $supplier))
            ->assertRedirect()
            ->assertSessionHasErrors('supplier');

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);
    }

    public function test_employee_cannot_manage_categories_or_suppliers(): void
    {
        $employee = User::create([
            'name' => 'Empleado de catálogo',
            'username' => 'employee.catalog',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $category = Category::create(['name' => 'Categoría protegida']);
        $supplier = Supplier::create(['name' => 'Proveedor protegido']);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ]);

        $this->get(route('categories.index'))->assertForbidden();
        $this->get(route('suppliers.index'))->assertForbidden();
        $this->get(route('categories.edit', $category))->assertForbidden();
        $this->get(route('suppliers.edit', $supplier))->assertForbidden();

        $this->post(route('categories.store'), ['name' => 'No autorizada'])
            ->assertForbidden();
        $this->post(route('suppliers.store'), ['name' => 'No autorizado'])
            ->assertForbidden();
        $this->put(route('categories.update', $category), ['name' => 'Intento empleado'])
            ->assertForbidden();
        $this->put(route('suppliers.update', $supplier), ['name' => 'Intento empleado'])
            ->assertForbidden();

        $this->assertDatabaseMissing('categories', ['name' => 'No autorizada']);
        $this->assertDatabaseMissing('suppliers', ['name' => 'No autorizado']);
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Categoría protegida']);
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'name' => 'Proveedor protegido']);
    }
}
