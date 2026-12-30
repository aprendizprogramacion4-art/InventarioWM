<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovementHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_movement_history_by_product_and_type(): void
    {
        $rice = $this->createProduct('Arroz');
        $milk = $this->createProduct('Leche');

        InventoryMovement::create([
            'product_id' => $rice->id,
            'type' => 'entry',
            'quantity' => 10,
            'notes' => 'Compra al proveedor',
            'created_by' => 'admin',
            'stock_before' => 5,
            'stock_after' => 15,
        ]);
        InventoryMovement::create([
            'product_id' => $milk->id,
            'type' => 'exit',
            'quantity' => 2,
            'notes' => 'Venta',
            'created_by' => 'admin',
        ]);

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('movements.index', [
                'product_id' => $rice->id,
                'type' => 'entry',
            ]))
            ->assertOk()
            ->assertSee('Arroz')
            ->assertSee('Compra al proveedor')
            ->assertSee($rice->sku)
            ->assertViewHas('incoming', 10)->assertViewHas('outgoing', 0)
            ->assertSee('admin')
            ->assertSee('Saldo anterior')
            ->assertSee('Saldo posterior')
            ->assertSee('15')
            ->assertViewMissing('products')
            ->assertViewHas('selectedProduct', fn ($selected): bool => $selected?->is($rice) ?? false);

        $this->assertDatabaseHas('products', ['id' => $milk->id]);

        // The filter resolves only the selected product, not the full catalog.
        $this->assertNotSame($milk->id, $rice->id);
        preg_match('/<tbody>(.*?)<\\/tbody>/s', $response->getContent(), $tableBody);
        $this->assertNotEmpty($tableBody[1] ?? null);
        $this->assertStringNotContainsString('Leche', $tableBody[1]);
        $this->assertStringNotContainsString('Venta', $tableBody[1]);
    }

    public function test_admin_can_export_filtered_movements_as_excel_friendly_csv(): void
    {
        $rice = $this->createProduct('Arroz');
        $rice->sku = 'RICE-001';
        $rice->save();

        $milk = $this->createProduct('Leche');

        InventoryMovement::create([
            'product_id' => $rice->id,
            'type' => 'entry',
            'quantity' => 12,
            'notes' => '=HYPERLINK("https://example.com","Abrir"); compra',
            'created_by' => 'admin',
            'stock_before' => 3,
            'stock_after' => 15,
        ]);
        InventoryMovement::create([
            'product_id' => $rice->id,
            'type' => 'exit',
            'quantity' => 2,
            'notes' => 'Venta',
            'created_by' => 'admin',
            'stock_before' => 15,
            'stock_after' => 13,
        ]);
        InventoryMovement::create([
            'product_id' => $milk->id,
            'type' => 'entry',
            'quantity' => 8,
            'notes' => 'Compra leche',
            'created_by' => 'admin',
        ]);

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('movements.export', [
                'product_id' => $rice->id,
                'type' => 'entry',
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=movimientos-inventario-wm.csv');

        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('"Fecha y hora";SKU;Producto;Categoría;"Tipo de movimiento"', $content);
        $this->assertStringContainsString('RICE-001', $content);
        $this->assertStringNotContainsString('Leche', $content);
        $this->assertStringNotContainsString('Venta', $content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($content, 3));
        rewind($stream);

        $headers = fgetcsv($stream, null, ';', '"', '');
        $row = fgetcsv($stream, null, ';', '"', '');

        fclose($stream);

        $this->assertSame('Motivo / observación', $headers[8]);
        $this->assertSame("'=HYPERLINK(\"https://example.com\",\"Abrir\"); compra", $row[8]);
        $this->assertSame('Entrada', $row[4]);
        $this->assertSame('12', (string) $row[5]);
        $this->assertSame('3', (string) $row[6]);
        $this->assertSame('15', (string) $row[7]);
    }

    public function test_guest_cannot_export_movement_history(): void
    {
        $this->get(route('movements.export'))
            ->assertRedirect(route('login'));
    }

    public function test_history_and_export_order_movements_with_the_same_timestamp_identically(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
        $product = $this->createProduct('Café');
        $notes = [];

        foreach (range(1, 16) as $number) {
            $note = sprintf('Movimiento %02d', $number);
            InventoryMovement::create([
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 1,
                'notes' => $note,
            ]);
            $notes[] = $note;
        }

        $expectedOrder = array_reverse($notes);
        $filters = ['product_id' => $product->id, 'type' => 'entry', 'from' => '2026-12-03', 'to' => '2026-12-03'];

        $this->withSession(['admin_authenticated' => true]);

        $this->get(route('movements.index', $filters))
            ->assertOk()
            ->assertViewHas('movements', fn ($movements): bool => $movements->getCollection()->pluck('notes')->all() === array_slice($expectedOrder, 0, 15));

        $this->get(route('movements.index', $filters + ['page' => 2]))
            ->assertOk()
            ->assertViewHas('incoming', 16)->assertViewHas('outgoing', 0)
            ->assertViewHas('movements', fn ($movements): bool => $movements->getCollection()->pluck('notes')->all() === array_slice($expectedOrder, 15));

        $csv = $this->get(route('movements.export', $filters))->assertOk()->streamedContent();
        preg_match_all('/Movimiento \d{2}/', $csv, $matches);

        $this->assertSame($expectedOrder, $matches[0]);
    }

    public function test_legacy_movements_without_balance_snapshots_remain_readable(): void
    {
        $product = $this->createProduct('Producto histórico');

        InventoryMovement::create([
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 5,
            'notes' => 'Movimiento anterior a la trazabilidad',
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('movements.index'))
            ->assertOk()
            ->assertSee('Movimiento anterior a la trazabilidad')
            ->assertSee('No disponible');
    }

    public function test_history_and_csv_support_an_end_date_alone_and_exclude_next_midnight(): void
    {
        $product = $this->createProduct('Cartón');
        $this->withSession(['admin_authenticated' => true]);
        foreach (['2026-12-09 23:59:59', '2026-12-10 00:00:00'] as $index => $time) {
            $movement = new InventoryMovement([
                'product_id' => $product->id, 'type' => 'exit', 'quantity' => 2, 'notes' => 'Retiro '.$index,
            ]);
            $movement->created_at = $time;
            $movement->save();
        }
        $filters = ['to' => '2026-12-09', 'product_id' => $product->id];
        $this->get(route('movements.index', $filters + ['page' => 90]))->assertOk()
            ->assertViewHas('incoming', 0)->assertViewHas('outgoing', 2)
            ->assertSee('Retiro 0')->assertDontSee('Retiro 1')->assertSee('Quitar fechas');
        $csv = $this->get(route('movements.export', $filters))->assertOk()->streamedContent();
        $this->assertStringContainsString('Retiro 0', $csv);
        $this->assertStringNotContainsString('Retiro 1', $csv);

        foreach (['movements.index', 'movements.export'] as $route) {
            $this->getJson(route($route, ['from' => '2026-12-10', 'to' => '2026-12-09']))
                ->assertUnprocessable()->assertJsonValidationErrors('to');
        }
    }

    public function test_guest_cannot_open_movement_history(): void
    {
        $this->get(route('movements.index'))
            ->assertRedirect(route('login'));
    }

    public function test_movement_filters_have_associated_labels_and_help_text(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->get(route('movements.index'))
            ->assertOk()
            ->assertSee('for="movement-filter-type"', false)
            ->assertSee('id="movement-filter-type"', false)
            ->assertSee('id="movement-filter-type-hint"', false)
            ->assertSee('aria-describedby="movement-filter-type-hint"', false)
            ->assertSee('for="movement-filter-from"', false)
            ->assertSee('aria-describedby="movement-filter-from-hint"', false)
            ->assertSee('for="movement-filter-to"', false)
            ->assertSee('aria-describedby="movement-filter-to-hint"', false);
    }

    private function createProduct(string $name): Product
    {
        return Product::create([
            'name' => $name,
            'category' => 'Pruebas',
            'stock' => 5,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);
    }
}
