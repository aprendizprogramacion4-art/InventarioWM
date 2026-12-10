<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_administration_navigation_uses_the_same_stacked_layout_as_operations(): void
    {
        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('OPERACIÓN')
            ->assertSee('ADMINISTRACIÓN');

        $html = $response->getContent();

        $this->assertSame(2, substr_count($html, 'class="nav-group grid gap-2"'));
        $this->assertSame(2, substr_count($html, 'class="nav-items flex flex-wrap gap-1.5"'));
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
            ->assertDontSee('Registra tus productos');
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
}
