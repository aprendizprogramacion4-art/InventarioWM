<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\AdminOtp;
use App\Services\Replenishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class OperationalControlsTest extends TestCase
{
    use RefreshDatabase;

    private function order(): PurchaseOrder
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $supplier = Supplier::create(['name' => 'Distribuidor WM']);
        $product = Product::create([
            'sku' => 'P-42', 'name' => 'Prueba de lote', 'category' => 'General',
            'stock' => 2, 'minimum_stock' => 10, 'supplier_id' => $supplier->id,
        ]);
        $this->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'promised_on' => today()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 8, 'unit_cost' => '20.00']],
        ])->assertSessionHasNoErrors();

        return PurchaseOrder::firstOrFail();
    }

    public function test_cancellation_releases_incoming_stock_and_blocks_receipt(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();
        $this->travel(1)->days();
        $this->withSession(['inventory_last_activity' => now()->timestamp]);
        $this->get(route('purchases.index', ['late' => 1]))->assertOk()->assertViewHas('late', 1);
        $this->post(route('purchases.cancel', $order), [])->assertSessionHasErrors('cancel_reason');
        $this->post(route('purchases.cancel', $order), ['cancel_reason' => 'Proveedor sin capacidad']);
        $this->get(route('purchases.show', $order))->assertOk()->assertSee('Cancelada')->assertDontSee('Confirmar recepción');
        $this->get(route('purchases.index', ['status' => 'cancelled']))->assertOk()->assertViewHas('late', 0);
        $this->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 1]])
            ->assertSessionHasErrors('received');
        $this->assertSame(8, app(Replenishment::class)->forProduct($item->product_id)->units_to_order);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_returns_are_linked_to_the_receipt_and_limited_by_its_balance(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();
        $this->post(route('purchases.receive', $order), [
            'received_before' => 0, 'received' => [$item->id => 3],
            'lots' => [$item->id => 'WM-L1'], 'expiry' => [$item->id => '2029-01-01'],
        ])->assertSessionHasNoErrors();
        $this->post(route('purchases.cancel', $order), ['cancel_reason' => 'No corresponde'])->assertSessionHasErrors('cancel_reason');
        $line = $order->receipts()->firstOrFail()->items()->firstOrFail();
        $url = route('purchases.return', [$order, $line]);
        $this->get(route('purchases.show', $order))->assertOk()->assertSee($url);
        $payload = ['returned_before' => 0, 'units' => 2, 'justification' => 'Empaque abierto'];
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasErrors('units');
        $this->post($url, array_replace($payload, ['returned_before' => 2]))->assertSessionHasErrors('units');
        $this->assertSame(3, $item->product->stock);
        $this->assertSame(3, $item->fresh()->quantity_received);
        $this->assertDatabaseHas('inventory_movements', [
            'reason' => 'supplier_return', 'quantity' => 2, 'receipt_line_id' => $line->id, 'lot' => 'WM-L1',
        ]);
        $this->get(route('operations'))->assertOk()->assertSee('Saldo 1');
        $this->get(route('operations', ['tab' => 'history']))->assertOk()->assertSee('Empaque abierto');
    }

    public function test_lot_mismatch_and_overdraw_are_rejected_before_a_write_off(): void
    {
        $order = $this->order();
        $product = $order->items->first()->product;
        $data = ['product_id' => $product->id, 'quantity' => 1, 'lot' => 'L-20', 'notes' => 'Empaque dañado'];
        $this->post(route('movements.store'), $data + ['type' => 'entry', 'expires_on' => '2029-01-01'])->assertSessionHasNoErrors();
        $data += ['type' => 'exit', 'reason' => 'damage'];
        $this->post(route('movements.store'), $data + ['expires_on' => '2029-02-01'])->assertSessionHasErrors('lot');
        $this->post(route('movements.store'), array_replace($data, ['quantity' => 2]))->assertSessionHasErrors('lot');
        $this->post(route('movements.store'), $data)->assertSessionHasNoErrors();
        $this->get(route('operations', ['tab' => 'losses']))->assertOk()->assertSee('Empaque dañado');
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_lot_review_compares_all_positive_balances_with_current_stock(): void
    {
        $product = $this->order()->items->first()->product;
        $data = ['product_id' => $product->id, 'notes' => 'Prueba de saldos'];
        $entry = $data + ['type' => 'entry', 'quantity' => 6];
        $this->post(route('movements.store'), $entry + ['lot' => 'WM-A', 'expires_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('movements.store'), $entry + ['lot' => 'WM-B'])->assertSessionHasNoErrors();
        $review = route('operations', ['filter' => 'review']);
        $this->get($review)->assertOk()->assertDontSee('Lote WM-A');

        $this->post(route('movements.store'), $data + ['type' => 'exit', 'quantity' => 4])->assertSessionHasNoErrors();
        $this->get($review)->assertOk()->assertSee('Lote WM-A')->assertSee('Lote WM-B')
            ->assertSee('suman 12 unidades y superan las existencias por 2.');
        $this->get(route('operations', ['filter' => 'undated']))->assertOk()
            ->assertDontSee('Lote WM-A')->assertSee('Lote WM-B')->assertSee('Revisar saldo del producto');
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_lot_filters_include_today_and_day_thirty_and_exclude_empty_lots(): void
    {
        $this->freezeTime();
        $product = $this->order()->items->first()->product;
        $data = ['product_id' => $product->id, 'quantity' => 1, 'notes' => 'Prueba de fechas'];
        foreach ([-1, 0, 1, 30, 31] as $days) {
            $this->post(route('movements.store'), $data + [
                'type' => 'entry', 'lot' => 'D'.$days, 'expires_on' => today()->addDays($days)->toDateString(),
            ])->assertSessionHasNoErrors();
        }
        $this->post(route('movements.store'), $data + ['type' => 'exit', 'lot' => 'D1'])->assertSessionHasNoErrors();
        $this->get(route('operations', ['filter' => 'soon']))->assertOk()->assertSee('Vence hoy')
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('lot')->all() === ['D0', 'D30']);
        $this->get(route('operations', ['filter' => 'expired']))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('lot')->all() === ['D-1']);
        $this->getJson(route('operations', ['filter' => 'unknown']))->assertUnprocessable()->assertJsonValidationErrors('filter');
    }

    public function test_alerts_group_positive_lots_by_product_and_expiry_window(): void
    {
        $this->freezeTime();
        $product = $this->order()->items->first()->product;
        $data = ['product_id' => $product->id, 'quantity' => 1, 'notes' => 'Validar indicador'];
        foreach ([-1, 0, 1, 30, 31] as $days) {
            $this->post(route('movements.store'), $data + [
                'type' => 'entry', 'lot' => 'WM'.$days, 'expires_on' => today()->addDays($days)->toDateString(),
            ])->assertSessionHasNoErrors();
        }
        $this->post(route('movements.store'), $data + ['type' => 'exit', 'lot' => 'WM1'])->assertSessionHasNoErrors();
        $alerts = collect($this->getJson(route('workspace.alerts'))->assertOk()->json('alerts'))->keyBy('key');
        $this->assertSame('Productos: 1 · Lotes: 2', $alerts['soon']['detail']);
        $this->assertSame('Productos: 1 · Lotes: 1', $alerts['expired']['detail']);
        $this->get(route('dashboard'))->assertOk()->assertSee('Productos en riesgo por vencimiento');
    }

    public function test_losses_and_filtered_history_share_inclusive_dates(): void
    {
        $this->freezeTime();
        $product = $this->order()->items->first()->product;
        $product->update(['buy_price' => 12.35, 'sale_price' => 20]);
        $this->post(route('movements.store'), [
            'product_id' => $product->id, 'quantity' => 2, 'type' => 'exit',
            'reason' => 'damage', 'notes' => 'Envase averiado',
        ])->assertSessionHasNoErrors();

        $period = ['from' => today()->toDateString(), 'until' => today()->toDateString()];
        $this->get(route('operations', ['tab' => 'losses'] + $period))->assertOk()->assertSee('24,70 COP');
        $history = ['tab' => 'history', 'kind' => 'movement'] + $period;
        $this->get(route('operations', ['actor' => 'admin'] + $history))->assertOk()
            ->assertSee('Envase averiado')->assertDontSee('Orden creada #');
        $this->get(route('operations', ['actor' => 'otro'] + $history))->assertOk()->assertDontSee('Envase averiado');
        $this->getJson(route('operations', ['from' => today()->addDay()->toDateString()] + $history))
            ->assertUnprocessable()->assertJsonValidationErrors('until');
    }

    public function test_receipt_review_keeps_partial_returns_separate_from_gross_receipts(): void
    {
        $order = $this->order();
        $item = $order->items->first();
        foreach ([0, 3] as $before) {
            $this->post(route('purchases.receive', $order), [
                'received_before' => $before, 'received' => [$item->id => 3],
            ])->assertSessionHasNoErrors();
        }
        $line = $order->receipts()->firstOrFail()->items()->firstOrFail();
        $url = route('purchases.return', [$order, $line]);
        $this->post($url, ['units' => 1, 'returned_before' => 0, 'justification' => 'Faltan accesorios'])->assertSessionHasNoErrors();
        $this->get(route('operations', ['tab' => 'purchases']))->assertOk()->assertSee('Sin diferencias detectadas');
        $this->post($url, ['units' => 1, 'returned_before' => 1, 'justification' => ''])
            ->assertSessionHasErrors(['justification' => 'Explica la devolución con un texto de 5 a 350 caracteres.']);
        $this->assertSame(7, $item->product->stock);
    }

    public function test_session_filters_distinguish_remote_closure_from_an_open_record(): void
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $data = ['role' => 'employee', 'created_at' => now()];
        DB::table('workspace_accesses')->insert(['username' => 'pendiente.wm'] + $data);
        DB::table('workspace_accesses')->insert(['username' => 'cerrada.wm', 'ended_at' => now(), 'end_reason' => 'revoked'] + $data);
        $this->get(route('settings.edit', ['sessions' => 'open']))->assertOk()
            ->assertSee('pendiente.wm')->assertDontSee('cerrada.wm');
        $this->get(route('settings.edit', ['sessions' => 'closed']))->assertOk()
            ->assertDontSee('pendiente.wm')->assertSee('cerrada.wm');
    }

    public function test_session_with_conflicting_roles_cannot_view_admin_reports(): void
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_role' => 'employee'])
            ->get(route('operations'))->assertRedirect(route('login'))->assertSessionMissing('admin_authenticated');
    }

    public function test_admin_requires_a_fresh_authenticator_code_when_enabled(): void
    {
        $this->travelTo(now()->setTimestamp(2000000000));
        config([
            'inventory.admin_username' => 'admin',
            'inventory.admin_password_hash' => Hash::make('example-secret'),
            'inventory.admin_totp' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',
        ]);
        $credentials = ['username' => 'admin', 'password' => 'example-secret'];
        $this->post(route('login.store'), $credentials)->assertSessionMissing('admin_authenticated');
        $this->post(route('login.store'), $credentials + ['otp' => '279037'])->assertSessionHas('admin_authenticated', true);
        $this->assertFalse(AdminOtp::consume('279037'));
        $this->assertDatabaseCount('otp_uses', 1);
    }

    public function test_category_code_and_dashboard_preferences_are_saved(): void
    {
        Storage::fake('local');
        $category = Category::create(['name' => 'Cables']);
        $this->withSession(['admin_authenticated' => true])->post(route('products.store'), [
            'name' => 'Cable HDMI', 'category_id' => $category->id, 'stock' => 0, 'minimum_stock' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('CABLE-'.$category->id.'-', Product::firstOrFail()->sku);
        $this->postJson(route('profile.update'), ['display_name' => 'Admin', 'indicators' => 'units'])->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee('data-indicators="units"', false);
    }

    public function test_restore_prepares_a_separate_copy_and_does_not_modify_the_source(): void
    {
        Storage::fake('recovery');
        $directory = Storage::disk('recovery')->path('');
        config(['inventory.backup_directory' => $directory]);
        $name = 'inventariowm_20261228_150000_000001_0123456789abcdef.sqlite';
        $file = $directory.DIRECTORY_SEPARATOR.$name;
        $db = new PDO('sqlite:'.$file);
        foreach (['products', 'inventory_movements', 'users', 'purchase_orders', 'purchase_order_items', 'workspace_accesses'] as $table) {
            $db->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY)");
        }
        $db->exec('CREATE TABLE migrations (migration TEXT)');
        $db->exec("INSERT INTO migrations VALUES ('2026_11_11_000001_create_products_table')");
        $db->exec('INSERT INTO products VALUES (1)');
        $db = null;
        $before = file_get_contents($file);
        $old = storage_path();
        try {
            app()->useStoragePath($directory);
            $this->artisan('inventory:restore', ['copy' => $name, '--prepare' => true])->assertSuccessful();
            $copies = glob(storage_path('app/private/restored/*.sqlite'));
            $this->assertCount(1, $copies);
            $this->assertSame($before, file_get_contents($copies[0]));
            $this->assertSame($before, file_get_contents($file));
            $this->assertDatabaseCount('products', 0);
        } finally {
            app()->useStoragePath($old);
        }
    }

    public function test_restore_rejects_invalid_files_and_paths_without_altering_inventory(): void
    {
        Storage::fake('restore');
        $disk = Storage::disk('restore');
        config(['inventory.backup_directory' => $disk->path('')]);
        $name = 'inventariowm_20261228_150000_000001_0123456789abcdef.sqlite';
        $disk->put($name, 'invalid');
        $this->artisan('inventory:restore', ['copy' => $name, '--prepare' => true])->assertFailed();
        $this->artisan('inventory:restore', ['copy' => '../'.$name])->assertFailed();
        $this->assertTrue(DB::table('purchase_orders')->doesntExist());
    }
}
