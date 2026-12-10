<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WmFieldFormsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_administration_and_product_forms_render_the_shared_field_component(): void
    {
        $category = Category::create([
            'name' => 'Bebidas',
            'description' => 'Productos de prueba',
        ]);

        $supplier = Supplier::create([
            'name' => 'Distribuidora WM',
            'contact_name' => 'Contacto de prueba',
            'phone' => '3000000000',
            'email' => 'contacto@example.com',
            'address' => 'Cali',
        ]);

        $product = Product::create([
            'sku' => 'WM-FIELD-001',
            'name' => 'Producto de prueba',
            'category' => $category->name,
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'stock' => 10,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $employee = User::create([
            'name' => 'Empleado de prueba',
            'username' => 'employee.fields',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $adminSession = ['admin_authenticated' => true];

        $this->withSession($adminSession)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('for="product-sku"', false)
            ->assertSee('for="product-supplier"', false)
            ->assertSee('wm-field', false);

        $this->withSession($adminSession)
            ->get(route('products.edit', $product))
            ->assertOk()
            ->assertSee('for="edit-product-sku"', false)
            ->assertSee('for="edit-product-supplier"', false)
            ->assertSee('id="edit-product-sku-hint"', false)
            ->assertSee('aria-describedby="edit-product-sku-hint"', false)
            ->assertSee('Nivel mínimo de existencias')
            ->assertSee('Unidades disponibles actualmente');

        $this->withSession($adminSession)
            ->get(route('categories.index'))
            ->assertOk()
            ->assertSee('for="category-name"', false)
            ->assertSee('for="category-description"', false);

        $this->withSession($adminSession)
            ->get(route('categories.edit', $category))
            ->assertOk()
            ->assertSee('for="edit-category-name"', false)
            ->assertSee('for="edit-category-description"', false);

        $this->withSession($adminSession)
            ->get(route('suppliers.index'))
            ->assertOk()
            ->assertSee('for="supplier-name"', false)
            ->assertSee('for="supplier-email"', false);

        $this->withSession($adminSession)
            ->get(route('suppliers.edit', $supplier))
            ->assertOk()
            ->assertSee('for="edit-supplier-name"', false)
            ->assertSee('for="edit-supplier-email"', false);

        $this->withSession($adminSession)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('for="new-user-name"', false)
            ->assertSee('for="new-user-password"', false);

        $this->withSession($adminSession)
            ->get(route('users.edit', $employee))
            ->assertOk()
            ->assertSee('for="edit-user-name"', false)
            ->assertSee('for="edit-user-password"', false);
    }

    public function test_category_validation_error_is_rendered_next_to_its_field(): void
    {
        $this->from(route('categories.index'))
            ->withSession(['admin_authenticated' => true])
            ->post(route('categories.store'), [
                'name' => '',
                'description' => 'Descripción de prueba',
            ])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHasErrors('name');

        $this->withSession(['admin_authenticated' => true])
            ->get(route('categories.index'))
            ->assertOk()
            ->assertSee('id="category-name-error"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('role="alert"', false);
    }
}
