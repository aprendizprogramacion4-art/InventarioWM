<?php

namespace Tests\Feature;

use Tests\TestCase;

class WmButtonComponentTest extends TestCase
{
    public function test_component_renders_a_submit_button_with_the_selected_variant(): void
    {
        $this->blade('<x-wm.button type="submit" variant="orange" data-testid="save">Guardar movimiento</x-wm.button>')
            ->assertSee('type="submit"', false)
            ->assertSee('button-orange', false)
            ->assertSee('data-testid="save"', false)
            ->assertSee('Guardar movimiento');
    }

    public function test_component_defaults_to_a_non_submitting_button(): void
    {
        $this->blade('<x-wm.button>Acción</x-wm.button>')
            ->assertSee('type="button"', false)
            ->assertSee('button-dark', false)
            ->assertSee('Acción');
    }

    public function test_component_renders_a_link_and_preserves_accessibility_attributes(): void
    {
        $this->blade('<x-wm.button href="/products" variant="outline" aria-label="Volver a productos">Volver</x-wm.button>')
            ->assertSee('<a', false)
            ->assertSee('href="/products"', false)
            ->assertSee('button-outline', false)
            ->assertSee('aria-label="Volver a productos"', false)
            ->assertSee('Volver');
    }

    public function test_component_merges_custom_classes_and_supports_compact_actions(): void
    {
        $this->blade('<x-wm.button variant="quiet" size="sm" class="w-full" title="Editar registro">Editar</x-wm.button>')
            ->assertSee('quiet', false)
            ->assertSee('min-h-8', false)
            ->assertSee('w-full', false)
            ->assertSee('title="Editar registro"', false);
    }

    public function test_component_falls_back_to_the_default_variant_for_unknown_values(): void
    {
        $this->blade('<x-wm.button variant="unknown">Acción segura</x-wm.button>')
            ->assertSee('button-dark', false)
            ->assertSee('Acción segura');
    }
}
