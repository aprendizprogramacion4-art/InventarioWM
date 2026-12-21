<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_inventory_guides_the_admin_from_category_to_product_to_movement(): void
    {
        Category::where('name', 'General')->delete();

        $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Crear primera categoría')
            ->assertDontSee('id="nuevo-producto"', false)
            ->assertDontSee('id="registrar-movimiento"', false);

        $this->post(route('categories.store'), ['name' => 'Empaque'])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))
            ->assertSee('Registra tu primer producto')
            ->assertSee('id="nuevo-producto"', false)
            ->assertDontSee('class="workspace-forms"', false)
            ->assertDontSee('id="registrar-movimiento"', false);

        $this->post(route('products.store'), [
            'sku' => 'CAJA-01',
            'name' => 'Caja pequeña',
            'category_id' => Category::sole()->id,
            'stock' => 0,
            'minimum_stock' => 8,
        ])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))
            ->assertSee('CAJA-01')
            ->assertSee('class="workspace-forms"', false)
            ->assertSee('id="registrar-movimiento"', false);
    }

    public function test_navigation_groups_operations_and_administration_in_the_same_mobile_menu(): void
    {
        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Operación')
            ->assertSee('Administración')
            ->assertSee('id="workspace-navigation"', false)
            ->assertSee('aria-controls="workspace-navigation"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('aria-label="Cerrar menú"', false)
            ->assertSee('aria-controls="profile-editor"', false)
            ->assertSee('Nombre visible')
            ->assertSee('Elegir foto')
            ->assertSee('aria-current="page"', false);
    }

    public function test_employee_dashboard_shows_guidance_for_their_permissions(): void
    {
        $employee = User::create([
            'name' => 'Empleado de prueba',
            'username' => 'employee-guide',
            'password' => 'ClaveSegura123',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $employee->id,
            'inventory_username' => $employee->username,
            'inventory_auth_version' => $employee->auth_version,
        ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('¿Cómo usar Inventario WM?')
            ->assertSee('Consulta los productos')
            ->assertSee('Registra entradas y salidas')
            ->assertSee('Verificar existencias')
            ->assertDontSee('Registra tus productos')
            ->assertDontSee('Nuevo producto')
            ->assertDontSee('Órdenes de compra');
    }

    public function test_authenticated_layout_has_a_skip_link_and_clear_navigation_labels(): void
    {
        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Saltar al contenido principal')
            ->assertSee('Entradas y salidas')
            ->assertSee('Verificar existencias')
            ->assertSee('Órdenes de compra')
            ->assertSee('Revisar entregas')
            ->assertSee('Historial de cambios')
            ->assertSee('¿Cómo usar Inventario WM?')
            ->assertSee('Registra tus productos');

        $html = $response->getContent();

        $this->assertStringContainsString('href="#main-content"', $html);
        $this->assertMatchesRegularExpression('/<main id="main-content" tabindex="-1"/', $html);
    }

    public function test_theme_picker_is_available_before_and_after_signing_in(): void
    {
        foreach ([$this->get(route('login')), $this->withSession(['admin_authenticated' => true])->get(route('dashboard'))] as $response) {
            $response->assertOk()
                ->assertSee('for="workspace-theme"', false)
                ->assertSee('<option value="system">Sistema</option>', false)
                ->assertSee('<option value="light">Claro</option>', false)
                ->assertSee('<option value="dark">Oscuro</option>', false);
        }
    }
}
