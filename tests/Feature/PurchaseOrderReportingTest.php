<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_purchase_order_listing_indexes_cover_supplier_status_and_date_filters(): void
    {
        $indexes = collect(DB::select("PRAGMA index_list('purchase_orders')"))
            ->pluck('name')
            ->all();

        $this->assertContains('purchase_orders_created_at_index', $indexes);
        $this->assertContains('purchase_orders_supplier_created_at_index', $indexes);
        $this->assertContains('purchase_orders_status_created_at_index', $indexes);
        $this->assertNotContains('purchase_orders_status_index', $indexes);

        $createdAtColumns = collect(DB::select(
            "PRAGMA index_info('purchase_orders_created_at_index')"
        ))->pluck('name')->all();

        $supplierIndexColumns = collect(DB::select(
            "PRAGMA index_info('purchase_orders_supplier_created_at_index')"
        ))->pluck('name')->all();

        $statusIndexColumns = collect(DB::select(
            "PRAGMA index_info('purchase_orders_status_created_at_index')"
        ))->pluck('name')->all();

        $this->assertSame(['created_at'], $createdAtColumns);
        $this->assertSame(['supplier_id', 'created_at'], $supplierIndexColumns);
        $this->assertSame(['status', 'created_at'], $statusIndexColumns);
    }

    public function test_reports_purchase_receipts_by_the_date_the_goods_arrived(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 08:00:00'));

        $supplier = Supplier::create(['name' => 'Proveedor Histórico']);
        $product = Product::create([
            'sku' => 'WM-RECEIPT-001',
            'name' => 'Producto recibido',
            'category' => 'General',
            'stock' => 4,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $receivedOrder = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'reference' => 'OC-NOVIEMBRE',
            'created_by' => 'admin',
        ]);
        $receivedItem = $receivedOrder->items()->create([
            'product_id' => $product->id,
            'quantity' => 5,
            'quantity_received' => 0,
            'unit_cost' => 1200,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->post(route('purchases.receive', $receivedOrder), [
                'received_before' => 0,
                'received' => [$receivedItem->id => 2],
            ])
            ->assertRedirect(route('purchases.show', $receivedOrder));

        $this->assertDatabaseHas('purchase_order_receipts', [
            'purchase_order_id' => $receivedOrder->id,
            'received_by' => 'admin',
            'received_at' => '2026-12-04 10:00:00',
        ]);
        $this->assertDatabaseHas('purchase_order_receipt_items', [
            'purchase_order_item_id' => $receivedItem->id,
            'quantity' => 2,
            'unit_cost' => 1200,
        ]);

        $pendingSupplier = Supplier::create(['name' => 'Proveedor Pendiente']);
        $pendingProduct = Product::create([
            'sku' => 'WM-PENDING-001',
            'name' => 'Producto pendiente',
            'category' => 'General',
            'stock' => 0,
            'minimum_stock' => 2,
            'buy_price' => 500,
            'sale_price' => 900,
        ]);
        $pendingOrder = PurchaseOrder::create([
            'supplier_id' => $pendingSupplier->id,
            'status' => 'pending',
            'reference' => 'OC-DICIEMBRE',
            'created_by' => 'admin',
        ]);
        $pendingItem = $pendingOrder->items()->create([
            'product_id' => $pendingProduct->id,
            'quantity' => 4,
            'quantity_received' => 0,
            'unit_cost' => 500,
        ]);

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->post(route('purchases.receive', $pendingOrder), [
                'received_before' => 0,
                'received' => [$pendingItem->id => 1],
            ])
            ->assertRedirect(route('purchases.show', $pendingOrder));

        $receiptQueries = [];
        DB::listen(static function ($query) use (&$receiptQueries): void {
            $sql = strtolower($query->sql);

            if (
                str_contains($sql, 'purchase_order_receipts')
                && str_contains($sql, 'purchase_order_receipt_items')
            ) {
                $receiptQueries[] = $query->sql;
            }
        });

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', [
                'from' => '2026-12-01',
                'to' => '2026-12-04',
            ]))
            ->assertOk()
            ->assertSee('Abastecimiento y compras')
            ->assertSee('Compras recibidas por proveedor')
            ->assertSee('Proveedor Histórico')
            ->assertSee('Proveedor Pendiente')
            ->assertSee('OC-DICIEMBRE');

        $response->assertViewHas('purchaseReceiptCount', 2);
        $response->assertViewHas('purchaseReceivedUnits', 3);
        $response->assertViewHas('purchaseReceivedValue', 2900.0);
        $response->assertViewHas('purchaseOrdersCreated', 1);
        $response->assertViewHas('pendingPurchaseOrderCount', 2);
        $response->assertViewHas('pendingPurchaseUnits', 6);
        $response->assertViewHas('pendingPurchaseValue', 5100.0);
        $response->assertViewHas('purchaseSuppliers', function ($suppliers) use ($supplier, $pendingSupplier): bool {
            return $suppliers->count() === 2
                && (int) $suppliers->firstWhere('supplier_id', $supplier->id)->receipt_count === 1
                && (int) $suppliers->firstWhere('supplier_id', $pendingSupplier->id)->receipt_count === 1
                && $suppliers->sum('received_units') === 3
                && (float) $suppliers->sum('received_value') === 2900.0;
        });

        $this->assertCount(
            1,
            $receiptQueries,
            'El informe debe obtener totales generales y proveedores con una sola lectura del historial de recepciones.'
        );
    }

    public function test_pending_totals_include_all_orders_in_one_query_even_when_only_ten_are_shown(): void
    {
        Carbon::setTestNow('2026-12-04 10:00:00');
        $supplier = Supplier::create(['name' => 'Proveedor de papelería']);
        $paper = Product::create(['sku' => 'P-01', 'name' => 'Papel', 'category' => 'General', 'stock' => 2]);
        $ink = Product::create(['sku' => 'T-01', 'name' => 'Tinta', 'category' => 'General', 'stock' => 1]);

        foreach (range(1, 11) as $number) {
            $order = PurchaseOrder::create([
                'supplier_id' => $supplier->id,
                'reference' => 'PED-'.$number,
                'status' => 'pending',
                'created_by' => 'admin',
            ]);
            $order->items()->create(['product_id' => $paper->id, 'quantity' => 2, 'unit_cost' => 100]);
            if ($number === 11) {
                $order->items()->create(['product_id' => $ink->id, 'quantity' => 3, 'unit_cost' => 500]);
            }
        }

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'purchase_order_items')) {
                $queries[] = $query->sql;
            }
        });

        $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', ['from' => '2026-11-01', 'to' => '2026-11-30']))
            ->assertOk()
            ->assertViewHas('purchaseOrdersCreated', 0)
            ->assertViewHas('pendingPurchaseOrderCount', 11)
            ->assertViewHas('pendingPurchaseUnits', 25)
            ->assertViewHas('pendingPurchaseValue', 3700.0)
            ->assertViewHas('pendingPurchaseOrders', fn ($orders): bool => $orders->count() === 10
                && $orders->last()->reference === 'PED-10')
            ->assertSee('10 más antiguas de 11')
            ->assertDontSee('PED-11');

        $this->assertCount(1, $queries);
    }

    public function test_purchase_receipt_history_cannot_be_modified_or_deleted(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

        $supplier = Supplier::create(['name' => 'Proveedor Inalterable']);
        $product = Product::create([
            'sku' => 'WM-IMMUTABLE-001',
            'name' => 'Producto trazable',
            'category' => 'General',
            'stock' => 1,
            'minimum_stock' => 0,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);
        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'created_by' => 'admin',
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'quantity_received' => 0,
            'unit_cost' => 1000,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('purchases.receive', $order), [
                'received_before' => 0,
                'received' => [$item->id => 1],
            ])
            ->assertRedirect();

        $receiptId = (int) DB::table('purchase_order_receipts')
            ->where('purchase_order_id', $order->id)
            ->value('id');
        $receiptItemId = (int) DB::table('purchase_order_receipt_items')
            ->where('purchase_order_item_id', $item->id)
            ->value('id');

        try {
            DB::table('purchase_order_receipt_items')
                ->where('id', $receiptItemId)
                ->update(['quantity' => 2]);
            $this->fail('La base de datos debe impedir modificar un detalle histórico.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('inalterables', $exception->getMessage());
        }

        try {
            DB::table('purchase_order_receipts')
                ->where('id', $receiptId)
                ->delete();
            $this->fail('La base de datos debe impedir eliminar una recepción histórica.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('no se puede eliminar', $exception->getMessage());
        }

        $this->assertDatabaseHas('purchase_order_receipts', ['id' => $receiptId]);
        $this->assertDatabaseHas('purchase_order_receipt_items', ['id' => $receiptItemId, 'quantity' => 1]);
    }
}
