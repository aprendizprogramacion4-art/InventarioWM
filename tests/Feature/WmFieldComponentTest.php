<?php

namespace Tests\Feature;

use Tests\TestCase;

class WmFieldComponentTest extends TestCase
{
    public function test_component_renders_a_label_connected_to_its_control(): void
    {
        $this->blade('<x-wm.field label="Código SKU" for="product-sku" :required="true"><input id="product-sku" name="sku"></x-wm.field>')
            ->assertSee('<label for="product-sku"', false)
            ->assertSee('Código SKU')
            ->assertSee('id="product-sku"', false)
            ->assertSee('field-required', false)
            ->assertSee('aria-hidden="true"', false);
    }

    public function test_component_renders_hint_and_validation_error_with_associated_ids(): void
    {
        $this->blade('<x-wm.field label="Nombre" for="product-name" hint="Máximo 150 caracteres." error="El nombre es obligatorio."><input id="product-name" name="name" aria-describedby="product-name-error"></x-wm.field>')
            ->assertSee('id="product-name-hint"', false)
            ->assertSee('Máximo 150 caracteres.')
            ->assertSee('id="product-name-error"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('El nombre es obligatorio.')
            ->assertSee('aria-describedby="product-name-error"', false);
    }

    public function test_component_merges_custom_classes_and_html_attributes(): void
    {
        $this->blade('<x-wm.field label="Proveedor" for="supplier-id" class="product-form-field" data-testid="supplier-field"><select id="supplier-id"></select></x-wm.field>')
            ->assertSee('wm-field', false)
            ->assertSee('product-form-field', false)
            ->assertSee('data-testid="supplier-field"', false)
            ->assertSee('<label for="supplier-id"', false)
            ->assertSee('<select id="supplier-id"', false);
    }

    public function test_component_can_render_a_control_without_label_hint_or_error(): void
    {
        $this->blade('<x-wm.field><input name="search"></x-wm.field>')
            ->assertSee('wm-field', false)
            ->assertSee('<input name="search">', false)
            ->assertDontSee('<label', false)
            ->assertDontSee('field-hint', false)
            ->assertDontSee('field-error', false);
    }

    public function test_component_escapes_label_and_validation_text(): void
    {
        $this->blade('<x-wm.field label="<script>" for="safe-field" error="<script>"><input id="safe-field"></x-wm.field>')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>', false);
    }
}
