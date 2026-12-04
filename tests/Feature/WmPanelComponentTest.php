<?php

namespace Tests\Feature;

use Tests\TestCase;

class WmPanelComponentTest extends TestCase
{
    public function test_component_renders_a_panel_with_default_padding(): void
    {
        $this->blade('<x-wm.panel>Contenido del panel</x-wm.panel>')
            ->assertSee('<section', false)
            ->assertSee('panel', false)
            ->assertSee('rounded-2xl', false)
            ->assertSee('border-wm-border', false)
            ->assertSee('bg-wm-panel', false)
            ->assertSee('p-5', false)
            ->assertSee('sm:p-6', false)
            ->assertSee('Contenido del panel');
    }

    public function test_component_supports_compact_padding(): void
    {
        $this->blade('<x-wm.panel padding="sm">Panel compacto</x-wm.panel>')
            ->assertSee('p-4', false)
            ->assertSee('sm:p-5', false)
            ->assertSee('Panel compacto');
    }

    public function test_component_supports_large_padding(): void
    {
        $this->blade('<x-wm.panel padding="lg">Panel amplio</x-wm.panel>')
            ->assertSee('p-6', false)
            ->assertSee('sm:p-8', false)
            ->assertSee('Panel amplio');
    }

    public function test_component_can_render_without_adding_padding(): void
    {
        $this->blade('<x-wm.panel padding="none" data-testid="flush-panel">Sin relleno</x-wm.panel>')
            ->assertSee('data-testid="flush-panel"', false)
            ->assertSee('rounded-2xl', false)
            ->assertDontSee('p-5', false)
            ->assertSee('Sin relleno');
    }

    public function test_component_merges_custom_classes_and_accessibility_attributes(): void
    {
        $this->blade('<x-wm.panel padding="md" class="panel-table" id="supplier-list" aria-labelledby="supplier-heading">Directorio</x-wm.panel>')
            ->assertSee('class="', false)
            ->assertSee('panel-table', false)
            ->assertSee('id="supplier-list"', false)
            ->assertSee('aria-labelledby="supplier-heading"', false)
            ->assertSee('Directorio');
    }

    public function test_component_falls_back_to_default_padding_for_unknown_values(): void
    {
        $this->blade('<x-wm.panel padding="unknown">Panel seguro</x-wm.panel>')
            ->assertSee('p-5', false)
            ->assertSee('sm:p-6', false)
            ->assertSee('Panel seguro');
    }
}
