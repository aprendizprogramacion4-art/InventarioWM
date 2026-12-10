<?php

namespace Tests\Feature;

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
