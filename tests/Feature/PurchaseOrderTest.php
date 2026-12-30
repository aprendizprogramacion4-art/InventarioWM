<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_purchase_order_without_changing_stock(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Uno']);
        $product = $this->product();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.store'), [
                'supplier_id' => $supplier->id,
                'reference' => 'OC-100',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 2400],
                ],
            ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', ['supplier_id' => $supplier->id, 'status' => 'pending', 'reference' => 'OC-100']);
        $this->assertDatabaseHas('purchase_order_items', ['product_id' => $product->id, 'quantity' => 10, 'quantity_received' => 0, 'unit_cost' => 2400]);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_admin_can_filter_purchase_orders_by_supplier_status_reference_and_dates(): void
    {
        $selectedOrder = $this->order(quantity: 10);
        $selectedOrder->supplier->update(['name' => 'Proveedor Seleccionado']);
        $selectedOrder->update(['reference' => 'OC-FILTER-2026']);

        $otherOrder = $this->order(quantity: 5);
        $otherOrder->update(['reference' => 'OC-OTHER-2026']);

        $item = $selectedOrder->items()->first();

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->post(route('purchases.receive', $selectedOrder), [
                'received_before' => 0,
                'received' => [$item->id => 2],
            ])
            ->assertRedirect(route('purchases.show', $selectedOrder));

        $response = $this->get(route('purchases.index', [
            'supplier_id' => $selectedOrder->supplier_id,
            'status' => 'partially_received',
            'reference' => 'FILTER',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('OC-FILTER-2026')
            ->assertSee('badge-warning">Parcialmente recibida</span>', false)
            ->assertDontSee('OC-OTHER-2026')
            ->assertViewHas('orders', fn ($orders): bool => $orders->total() === 1)
            ->assertViewHas('filters', fn ($filters): bool => $filters['status'] === 'partially_received'
                && $filters['reference'] === 'FILTER');
    }

    public function test_purchase_orders_can_be_filtered_by_product_name_or_sku(): void
    {
        $matchingOrder = $this->order(quantity: 5);
        $matchingOrder->supplier->update(['name' => 'Proveedor filtro Cable']);
        $matchingProduct = $matchingOrder->items()->first()->product;
        $matchingProduct->update([
            'name' => 'Cable industrial reforzado',
            'sku' => 'WM-CABLE-001',
        ]);

        $otherOrder = $this->order(quantity: 4);
        $otherProduct = $otherOrder->items()->first()->product;
        $otherProduct->update([
            'name' => 'Guantes de protección',
            'sku' => 'WM-GUANTE-002',
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('purchases.index', ['product' => ' Cable industrial ']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders): bool => $orders->total() === 1
                && (int) $orders->first()->id === (int) $matchingOrder->id)
            ->assertViewHas('filters', fn ($filters): bool => $filters['product'] === 'Cable industrial');

        $this->get(route('purchases.index', ['product' => 'WM-GUANTE-002']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders): bool => $orders->total() === 1
                && (int) $orders->first()->id === (int) $otherOrder->id)
            ->assertViewHas('filters', fn ($filters): bool => $filters['product'] === 'WM-GUANTE-002');
    }

    public function test_admin_can_export_filtered_purchase_order_lines_as_excel_friendly_csv(): void
    {
        $supplier = Supplier::create([
            'name' => '=HYPERLINK("https://example.com","Proveedor"); Central',
        ]);
        $product = $this->product();
        $product->name = 'Café & azúcar';
        $product->sku = 'CAFE-CSV-90';
        $product->category = 'Bebidas';
        $product->save();

        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'reference' => 'OC-CSV-90',
            'notes' => 'Entrega; revisar "empaque"',
            'created_by' => 'admin',
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 8,
            'quantity_received' => 0,
            'unit_cost' => 2400,
        ]);

        $otherOrder = $this->order(quantity: 3);
        $otherProduct = $otherOrder->items()->first()->product;
        $otherOrder->update(['reference' => 'OC-NO-EXPORT']);

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->post(route('purchases.receive', $order), [
                'received_before' => 0,
                'received' => [$item->id => 3],
            ])
            ->assertRedirect(route('purchases.show', $order));

        $response = $this->get(route('purchases.export', [
            'supplier_id' => $supplier->id,
            'status' => 'partially_received',
            'reference' => 'OC-CSV',
            'product' => 'CAFE-CSV-90',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=ordenes-compra-inventario-wm.csv');

        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringNotContainsString('OC-NO-EXPORT', $content);
        $this->assertStringContainsString('CAFE-CSV-90', $content);
        $this->assertStringNotContainsString($otherProduct->sku, $content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($content, 3));
        rewind($stream);

        $headers = fgetcsv($stream, null, ';', '"', '');
        $row = fgetcsv($stream, null, ';', '"', '');

        fclose($stream);

        $this->assertSame('Orden', $headers[0]);
        $this->assertSame('Proveedor', $headers[2]);
        $this->assertSame('Unidades pendientes', $headers[11]);
        $this->assertSame('Subtotal solicitado (COP)', $headers[13]);
        $this->assertSame((string) $order->id, (string) $row[0]);
        $this->assertSame('OC-CSV-90', $row[1]);
        $this->assertSame("'=HYPERLINK(\"https://example.com\",\"Proveedor\"); Central", $row[2]);
        $this->assertSame('Parcialmente recibida', $row[4]);
        $this->assertSame('Café & azúcar', $row[7]);
        $this->assertSame('8', (string) $row[9]);
        $this->assertSame('3', (string) $row[10]);
        $this->assertSame('5', (string) $row[11]);
        $this->assertSame('2400.00', $row[12]);
        $this->assertSame('19200.00', $row[13]);
        $this->assertSame('Entrega; revisar "empaque"', $row[14]);
    }

    public function test_admin_can_receive_a_partial_purchase_and_stock_is_updated(): void
    {
        $order = $this->order(quantity: 10);
        $item = $order->items()->first();
        $product = $item->product;

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 4]])
            ->assertRedirect(route('purchases.show', $order));

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(4, $item->fresh()->quantity_received);
        $this->assertSame('partially_received', $order->fresh()->status);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 4,
            'stock_before' => 4,
            'stock_after' => 8,
            'created_by' => 'admin',
        ]);
        $this->assertSame('2400.00', $product->fresh()->buy_price);

        $audit = ProductAudit::query()
            ->where('product_id', $product->id)
            ->where('action', 'updated')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('2000.00', $audit->changes['buy_price']['old']);
        $this->assertSame('2400.00', $audit->changes['buy_price']['new']);
    }

    public function test_replaying_a_partial_receipt_does_not_increase_stock_twice(): void
    {
        $order = $this->order(quantity: 10);
        $item = $order->items()->first();
        $url = route('purchases.show', $order);
        $payload = ['received_before' => 0, 'received' => [$item->id => 2]];
        $this->withSession(['admin_authenticated' => true])->get($url)
            ->assertSee('name="received_before" value="0"', false);

        $this->from($url)->post(route('purchases.receive', $order), $payload)->assertSessionHasNoErrors();
        $this->from($url)->post(route('purchases.receive', $order), $payload)
            ->assertRedirect($url)->assertSessionHasErrors('received_before');

        $this->get($url)->assertSee('Ya se registró otra recepción')
            ->assertSee('name="received_before" value="2"', false)
            ->assertSee('max="8" value="0"', false);
        $this->assertSame(6, $item->product->fresh()->stock);
        $this->assertDatabaseCount('purchase_order_receipts', 1);
        $this->assertDatabaseCount('inventory_movements', 1);

        $payload['received_before'] = 2;
        $this->post(route('purchases.receive', $order), $payload)->assertSessionHasNoErrors();
        $this->assertSame(8, $item->product->fresh()->stock);
        $this->assertDatabaseCount('purchase_order_receipts', 2);
    }

    public function test_receipts_require_a_version_and_reject_unrelated_lines_atomically(): void
    {
        $order = $this->order(quantity: 10);
        $item = $order->items()->first();
        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received' => [$item->id => 1]])
            ->assertSessionHasErrors('received_before');
        $this->post(route('purchases.receive', $order), [
            'received_before' => 0,
            'received' => [$item->id => 1, $item->id + 1 => 1],
        ])->assertSessionHasErrors('received');
        $this->assertSame(4, $item->product->fresh()->stock);
        $this->assertDatabaseCount('purchase_order_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_admin_can_finish_a_purchase_in_multiple_receipts(): void
    {
        $order = $this->order(quantity: 5);
        $item = $order->items()->first();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 2]])
            ->assertRedirect();
        $this->post(route('purchases.receive', $order), ['received_before' => 2, 'received' => [$item->id => 3]])
            ->assertRedirect();

        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame(5, $item->fresh()->quantity_received);
        $this->assertSame(9, $item->product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->get(route('purchases.show', $order))
            ->assertOk()
            ->assertSee('badge-good">Recibida</span>', false);
    }

    public function test_purchase_receipt_cannot_exceed_pending_quantity(): void
    {
        $order = $this->order(quantity: 3);
        $item = $order->items()->first();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 4]])
            ->assertSessionHasErrors();

        $this->assertSame(4, $item->product->fresh()->stock);
        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_employee_cannot_manage_purchase_orders(): void
    {
        $employee = User::create([
            'name' => 'Empleado de compras',
            'username' => 'employee.purchase',
            'password' => Hash::make('ClaveSegura123'),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])->get(route('purchases.index'))->assertForbidden();

        $this->get(route('purchases.export'))->assertForbidden();
    }

    public function test_zero_quantity_receipt_is_rejected_without_changes(): void
    {
        $order = $this->order(quantity: 5);
        $item = $order->items()->first();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 0]])
            ->assertSessionHasErrors('received');

        $this->assertSame(4, $item->product->fresh()->stock);
        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_receipt_cannot_exceed_the_inventory_stock_limit(): void
    {
        $order = $this->order(quantity: 2, stock: 999999);
        $item = $order->items()->first();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 2]])
            ->assertSessionHasErrors('received.'.$item->id);

        $this->assertSame(999999, $item->product->fresh()->stock);
        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_failed_movement_rolls_back_stock_and_received_quantity(): void
    {
        $order = $this->order(quantity: 5);
        $item = $order->items()->first();

        InventoryMovement::creating(static function (InventoryMovement $movement): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->withSession(['admin_authenticated' => true])
                ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 2]]);

            $this->fail('La recepción debe revertirse cuando no se puede guardar su movimiento.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo registrar el movimiento de recepción.', $exception->getMessage());
        }

        $this->assertSame(4, $item->product->fresh()->stock);
        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('product_audits', 0);
    }

    public function test_database_rejects_received_quantity_above_the_ordered_quantity(): void
    {
        $order = $this->order(quantity: 3);
        $item = $order->items()->first();

        try {
            DB::table('purchase_order_items')
                ->where('id', $item->id)
                ->update(['quantity_received' => 4]);

            $this->fail('La base de datos debe impedir recibir más unidades de las solicitadas.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('cantidades solicitadas', $exception->getMessage());
        }

        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_received_purchase_history_cannot_be_deleted_from_the_database(): void
    {
        $order = $this->order(quantity: 2);
        $item = $order->items()->first();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$item->id => 1]])
            ->assertRedirect();

        try {
            DB::table('purchase_orders')->where('id', $order->id)->delete();

            $this->fail('La base de datos debe preservar las órdenes con mercancía recibida.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('no se puede eliminar una orden con recepciones registradas', $exception->getMessage());
        }

        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id]);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $item->id, 'quantity_received' => 1]);
    }

    public function test_multi_line_order_status_tracks_all_pending_items(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Multilínea']);
        $firstProduct = $this->product();
        $secondProduct = $this->product();

        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'created_by' => 'admin',
        ]);

        $firstItem = $order->items()->create([
            'product_id' => $firstProduct->id,
            'quantity' => 3,
            'quantity_received' => 0,
            'unit_cost' => 2400,
        ]);
        $secondItem = $order->items()->create([
            'product_id' => $secondProduct->id,
            'quantity' => 2,
            'quantity_received' => 0,
            'unit_cost' => 2500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), ['received_before' => 0, 'received' => [$firstItem->id => 2]])
            ->assertRedirect();
        $this->assertSame('partially_received', $order->fresh()->status);

        $this->post(route('purchases.receive', $order), ['received_before' => 2, 'received' => [$secondItem->id => 2]])
            ->assertRedirect();
        $this->assertSame('partially_received', $order->fresh()->status);

        $this->post(route('purchases.receive', $order), ['received_before' => 4, 'received' => [$firstItem->id => 1]])
            ->assertRedirect();
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame(3, $firstItem->fresh()->quantity_received);
        $this->assertSame(2, $secondItem->fresh()->quantity_received);
        $this->assertDatabaseCount('inventory_movements', 3);
    }

    public function test_product_linked_to_a_purchase_order_cannot_be_deleted(): void
    {
        $order = $this->order(quantity: 2);
        $product = $order->items()->first()->product;

        $this->from(route('dashboard'))
            ->withSession(['admin_authenticated' => true])
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('purchase_order_items', ['product_id' => $product->id]);
    }

    public function test_supplier_with_purchase_history_cannot_be_deleted(): void
    {
        $order = $this->order(quantity: 2);
        $supplier = $order->supplier;

        $this->from(route('suppliers.index'))
            ->withSession(['admin_authenticated' => true])
            ->delete(route('suppliers.destroy', $supplier))
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHasErrors('supplier');

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id]);
    }

    public function test_restock_prefills_only_uncovered_units_and_does_not_change_stock(): void
    {
        $order = $this->order(4, 2);
        $item = $order->items()->firstOrFail();
        $product = $item->product;
        $product->update(['minimum_stock' => 12, 'supplier_id' => $order->supplier_id]);
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $this->post(route('purchases.receive', $order), [
            'received_before' => 0, 'received' => [$item->id => 1],
        ])->assertSessionHasNoErrors();

        $url = route('purchases.create', ['restock' => $product->id]);
        $this->get(route('workspace.notifications'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee(route('purchases.show', $order))
            ->assertSee('name="expected_units" value="6"', false)
            ->assertSee('value="'.$order->supplier_id.'" selected', false)
            ->assertViewHas('lines', fn ($lines) => $lines[0]['quantity'] === 6 && $lines[0]['unit_cost'] === $product->fresh()->buy_price);
        $this->assertDatabaseCount('purchase_orders', 1);

        $payload = [
            'restock' => $product->id, 'expected_units' => 6, 'supplier_id' => $order->supplier_id,
            'items' => [['product_id' => $product->id, 'quantity' => 6, 'unit_cost' => '1999.99']],
        ];
        $this->from($url)->post(route('purchases.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('purchases.store'), $payload)->assertSessionHasErrors('items');
        $this->assertDatabaseCount('purchase_orders', 2);
        $this->assertSame(3, $product->fresh()->stock);
        $this->get($url)->assertRedirect(route('workspace.notifications'));
    }

    public function test_restock_rechecks_demand_and_preserves_other_lines_when_covered(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor de prueba']);
        $product = $this->product(stock: 0);
        $second = $this->product();
        $url = route('purchases.create', ['restock' => $product->id]);
        $this->withSession(['admin_authenticated' => true])->get($url)->assertOk();
        $product->update(['stock' => 2]);
        $this->from($url)->post(route('purchases.store'), [
            'restock' => $product->id, 'expected_units' => 2, 'supplier_id' => $supplier->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 20],
                ['product_id' => $second->id, 'quantity' => 4, 'unit_cost' => 10],
            ],
        ])->assertSessionHasErrors('items');
        $this->get($url)->assertRedirect(route('purchases.create'))
            ->assertSessionHasInput('items.0.product_id', $second->id);
        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_incomplete_duplicate_and_imprecise_lines_do_not_create_orders(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor de prueba']);
        $product = $this->product();
        $line = ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 10];
        $this->withSession(['admin_authenticated' => true]);
        foreach ([
            [[$line, ['unit_cost' => 0]], 'items.1.product_id'],
            [[$line, $line], 'items.1.product_id'],
            [[array_replace($line, ['unit_cost' => '10.001'])], 'items.0.unit_cost'],
        ] as [$items, $field]) {
            $this->post(route('purchases.store'), ['supplier_id' => $supplier->id, 'items' => $items])
                ->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_purchase_form_searches_products_without_loading_the_entire_catalog(): void
    {
        for ($index = 0; $index < 25; $index++) {
            $product = $this->product();
            $product->update(['name' => 'Producto masivo '.$index]);
        }

        $this->withSession(['admin_authenticated' => true])
            ->get(route('purchases.create'))
            ->assertOk()
            ->assertViewMissing('products')
            ->assertViewHas('selectedProducts', fn ($products): bool => $products->isEmpty())
            ->assertSee('data-product-autocomplete', false)
            ->assertDontSee('Producto masivo 24');
    }

    public function test_purchase_form_restores_selected_products_after_validation_error(): void
    {
        $product = $this->product();

        $this->from(route('purchases.create'))
            ->withSession(['admin_authenticated' => true])
            ->post(route('purchases.store'), [
                'supplier_id' => '',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 2000],
                ],
            ])
            ->assertRedirect(route('purchases.create'))
            ->assertSessionHasErrors('supplier_id');

        $this->get(route('purchases.create'))
            ->assertOk()
            ->assertSee('Producto de prueba', false)
            ->assertSee('name="items[0][product_id]"', false)
            ->assertSee('value="'.$product->id.'"', false);
    }

    public function test_receipt_rejects_a_stale_purchase_line_without_partial_records(): void
    {
        $order = $this->order(quantity: 5);
        $item = $order->items()->first();
        $reads = 0;
        $concurrentChangeApplied = false;

        PurchaseOrderItem::retrieved(static function (PurchaseOrderItem $retrieved) use (
            $item,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $item->id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            if ($reads === 1) {
                DB::table('purchase_order_items')
                    ->where('id', $item->id)
                    ->update(['quantity_received' => 2]);

                $concurrentChangeApplied = true;
            }
        });

        $this->withSession(['admin_authenticated' => true])
            ->from(route('purchases.show', $order))
            ->post(route('purchases.receive', $order), [
                'received_before' => 0,
                'received' => [$item->id => 4],
            ])
            ->assertRedirect(route('purchases.show', $order))
            ->assertSessionHasErrors('received.'.$item->id);

        $this->assertTrue($concurrentChangeApplied);
        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(4, $item->product->fresh()->stock);
        $this->assertDatabaseCount('purchase_order_receipts', 0);
        $this->assertDatabaseCount('purchase_order_receipt_items', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('product_audits', 0);
    }

    public function test_receipt_rolls_back_when_product_stock_changes_after_it_is_read(): void
    {
        $order = $this->order(quantity: 5);
        $item = $order->items()->first();
        $reads = 0;
        $concurrentChangeApplied = false;

        Product::retrieved(static function (Product $retrieved) use (
            $item,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $item->product_id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            if ($reads === 1) {
                DB::table('products')
                    ->where('id', $item->product_id)
                    ->update(['stock' => 9]);

                $concurrentChangeApplied = true;
            }
        });

        $this->withSession(['admin_authenticated' => true])
            ->from(route('purchases.show', $order))
            ->post(route('purchases.receive', $order), [
                'received_before' => 0,
                'received' => [$item->id => 3],
            ])
            ->assertRedirect(route('purchases.show', $order))
            ->assertSessionHasErrors('received.'.$item->id);

        $this->assertTrue($concurrentChangeApplied);
        $this->assertSame(0, $item->fresh()->quantity_received);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(4, $item->product->fresh()->stock);
        $this->assertDatabaseCount('purchase_order_receipts', 0);
        $this->assertDatabaseCount('purchase_order_receipt_items', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('product_audits', 0);
    }

    private function order(int $quantity, int $stock = 4): PurchaseOrder
    {
        $supplier = Supplier::create(['name' => 'Proveedor Compra']);
        $product = $this->product(stock: $stock);

        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'created_by' => 'admin',
        ]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'quantity_received' => 0, 'unit_cost' => 2400]);

        return $order;
    }

    private function product(int $stock = 4): Product
    {
        return Product::create([
            'sku' => 'WM-TEST-'.uniqid(),
            'name' => 'Producto de prueba',
            'category' => 'General',
            'stock' => $stock,
            'minimum_stock' => 2,
            'buy_price' => 2000,
            'sale_price' => 3000,
        ]);
    }
}
