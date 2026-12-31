<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LossReport;
use App\Services\ReceiptReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class InventoryControlsTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);

        return Product::create([
            'sku' => 'WM-LOT', 'name' => 'Prueba', 'category' => 'General', 'stock' => 0,
            'minimum_stock' => 1, 'buy_price' => 12.35, 'sale_price' => 50,
        ]);
    }

    public function test_fefo_splits_in_order_excludes_expired_and_is_atomic(): void
    {
        $product = $this->product();
        $data = ['product_id' => $product->id, 'notes' => 'Control FEFO'];
        foreach ([8, -1, 2] as $days) {
            $this->post(route('movements.store'), $data + [
                'type' => 'entry', 'lot' => 'L'.$days, 'quantity' => 3, 'expires_on' => today()->addDays($days)->toDateString(),
            ])->assertSessionHasNoErrors();
        }
        $exit = $data + ['type' => 'exit', 'fefo' => 1, 'request_id' => '7fc51766-b357-40ac-b681-2529c42782b5'];
        $this->post(route('movements.store'), $exit + ['quantity' => 7])->assertSessionHasErrors('quantity');
        $this->assertSame(9, $product->fresh()->stock);
        $this->post(route('movements.store'), $exit + ['quantity' => 4])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'L2 (3), L8 (1)'));
        $this->assertSame(['L2' => 3, 'L8' => 1], $product->movements()->where('type', 'exit')->orderBy('id')->pluck('quantity', 'lot')->all());
        $this->post(route('movements.store'), $exit + ['quantity' => 1])->assertSessionHasErrors('quantity');
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_loss_keeps_recorded_cost_after_catalog_changes(): void
    {
        $product = $this->product();
        $data = ['product_id' => $product->id, 'notes' => 'Prueba de costo', 'quantity' => 2];
        $this->post(route('movements.store'), $data + ['type' => 'entry'])->assertSessionHasNoErrors();
        $this->post(route('movements.store'), $data + ['type' => 'exit', 'reason' => 'damage'])->assertSessionHasNoErrors();
        $product->update(['buy_price' => 30]);
        $this->assertDatabaseCount('product_cost_history', 2);
        $this->assertEquals(24.70, LossReport::months()[today()->format('Y-m')]);
        $this->get(route('operations', ['tab' => 'losses']))->assertOk()->assertSee('24,70 COP');
        $this->get(route('operations', ['tab' => 'losses', 'export' => 'xlsx']))->assertOk()->assertDownload('perdidas-wm.xlsx');
    }

    public function test_preferences_change_lot_horizon_and_catalog_columns(): void
    {
        $product = $this->product();
        $this->post(route('movements.store'), [
            'product_id' => $product->id, 'quantity' => 3, 'lot' => 'WM', 'type' => 'entry',
            'notes' => 'Ingreso de prueba', 'expires_on' => today()->addDays(35)->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->getJson(route('workspace.alerts'))->assertJsonMissing(['key' => 'soon']);
        $this->postJson(route('profile.update'), [
            'display_name' => 'admin', 'expiry_days' => 40, 'columns_present' => 1, 'hidden_columns' => ['cost'],
        ])->assertOk();
        $this->getJson(route('workspace.alerts'))->assertJsonFragment(['key' => 'soon']);
        $this->get(route('dashboard'))->assertOk()->assertSee('data-hide="cost"', false);
        $this->get(route('operations', ['filter' => 'soon']))->assertOk()->assertSee('Lote WM');
    }

    public function test_employee_can_read_without_exporting_or_posting_disabled_actions(): void
    {
        $employee = User::create(['name' => 'Ana', 'username' => 'ana', 'password' => 'secret123', 'role' => 'employee', 'is_active' => true]);
        $employee->forceFill(['can_export_reports' => false, 'can_export_movements' => false, 'can_exit' => false, 'can_submit_count' => false])->save();
        $this->post(route('login.store'), ['username' => 'ana', 'password' => 'secret123'])->assertSessionHas('inventory_role', 'employee');
        $this->get(route('reports.index'))->assertOk()->assertDontSee(route('reports.excel'));
        $this->get(route('reports.excel'))->assertForbidden();
        $this->get(route('movements.export'))->assertForbidden();
        $this->post(route('movements.store'), ['type' => 'exit'])->assertForbidden();
        $this->post(route('stock-count.store'))->assertForbidden();
        $this->post(route('movements.store'), ['type' => 'entry'])->assertSessionHasErrors('quantity');
    }

    public function test_legacy_receipt_requires_confirmation_and_never_reposts_stock(): void
    {
        $this->freezeTime();
        $product = $this->product();
        $supplier = Supplier::create(['name' => 'Origen']);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'status' => 'pending', 'created_by' => 'admin']);
        $item = $order->items()->create(['product_id' => $product->id, 'quantity' => 6, 'quantity_received' => 0, 'unit_cost' => 12]);
        $item->increment('quantity_received', 3);
        $receipt = $order->receipts()->create(['received_at' => now(), 'received_by' => 'admin']);
        $line = $receipt->items()->create(['purchase_order_item_id' => $item->id, 'quantity' => 3, 'unit_cost' => 12]);
        $this->post(route('movements.store'), [
            'product_id' => $product->id, 'quantity' => 3, 'type' => 'entry', 'notes' => 'Recepción de orden de compra #'.$order->id,
        ])->assertSessionHasNoErrors();
        $url = route('operations.reconcile', $line);
        $payload = ['movement_id' => $product->movements()->firstOrFail()->id];
        $this->get(route('operations', ['tab' => 'purchases']))->assertOk()->assertSee('Vincular entrada');
        $this->post($url, $payload)->assertSessionHasErrors('verified');
        $this->post($url, $payload + ['verified' => 1])->assertSessionHasNoErrors();
        $this->post($url, $payload + ['verified' => 1])->assertSessionHasErrors('movement_id');
        $this->assertFalse(ReceiptReview::discrepancies()->exists());
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_xlsx_preview_and_confirmation_and_formula_rejection(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        Category::firstOrCreate(['name' => 'General']);
        $file = UploadedFile::fake()->create('prueba.xlsx');
        $zip = new ZipArchive;
        $zip->open($file->getPathname(), ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $xml = '<worksheet><sheetData><row r="1">';
        foreach (['WM-XL', 'Ejemplo', 'General', '3', '2'] as $i => $value) {
            $xml .= '<c t="inlineStr" r="'.chr(65 + $i).'1"><is><t>'.$value.'</t></is></c>';
        }
        $xml .= '</row></sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
        $url = route('products.import');
        $preview = $this->post($url, ['workbook' => $file])->assertOk()->assertSee('WM-XL');
        $this->assertDatabaseCount('products', 0);
        $this->post($url, ['sheet' => $preview->viewData('source'), 'approve' => $preview->viewData('revision'), 'bulk' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['sku' => 'WM-XL', 'stock' => 3]);
        $zip->open($file->getPathname());
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<is>', '<f>1+2</f><is>', $xml));
        $zip->close();
        $this->post($url, ['workbook' => $file])->assertSessionHasErrors('workbook');
    }
}
