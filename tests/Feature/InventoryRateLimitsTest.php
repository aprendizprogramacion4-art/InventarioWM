<?php

namespace Tests\Feature;

use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryRateLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lookups_do_not_block_portal_management_exports_or_login(): void
    {
        $supplier = Supplier::create(['name' => 'Empaques']);
        $this->withSession(['admin_authenticated' => true]);

        foreach (range(1, 10) as $attempt) {
            $this->getJson(route('products.lookup', ['q' => 'CAJA']))->assertOk();
        }

        $this->post(route('suppliers.portal-access', $supplier), [
            'username' => 'portal.empaques',
            'password' => 'clave-temporal',
            'password_confirmation' => 'clave-temporal',
        ])->assertRedirect(route('suppliers.edit', $supplier))->assertSessionHasNoErrors();
        $this->get(route('movements.export'))->assertOk()->assertHeader('X-RateLimit-Remaining', '4');
        $this->post(route('logout'))->assertRedirect();
        $this->post(route('login.store'), [
            'username' => 'portal.empaques',
            'password' => 'clave-temporal',
        ])->assertRedirect(route('supplier.dashboard'))->assertHeader('X-RateLimit-Remaining', '9');
    }

    public function test_exports_still_share_the_five_per_minute_limit_and_recover_after_a_minute(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        foreach (range(1, 5) as $attempt) {
            $this->get(route('movements.export'))->assertOk();
        }

        $this->get(route('reports.excel'))->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertSee('Demasiadas solicitudes')
            ->assertSee('antes de volver a intentarlo.');
        $this->getJson(route('products.lookup', ['q' => 'CAJA']))->assertOk()
            ->assertHeader('X-RateLimit-Remaining', '59');
        $this->travel(61)->seconds();
        $this->get(route('movements.export'))->assertOk();
    }
}
