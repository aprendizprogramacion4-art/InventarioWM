<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_export_neutralizes_spreadsheet_formulas_in_text_fields(): void
    {
        $supplier = Supplier::create(['name' => '+SUM(2,2)']);

        Product::create([
            'name' => '=HYPERLINK("https://example.com")',
            'supplier_id' => $supplier->id,
            'category' => '+SUM(1,1)',
            'stock' => 4,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.csv'));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString("'=HYPERLINK", $response->getContent());
        $this->assertStringContainsString("'+SUM", $response->getContent());
        $this->assertStringContainsString("'+SUM(2,2)", $response->getContent());
        $this->assertStringContainsString("SKU", $response->getContent());
    }

    public function test_csv_export_is_split_into_excel_friendly_columns_and_includes_inventory_values(): void
    {
        Product::create([
            'sku' => 'WM-TEST-001',
            'name' => 'Teclado mecánico',
            'category' => 'Accesorios',
            'stock' => 4,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.csv'));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = substr($response->getContent(), 3);
        $lines = explode("\r\n", $csv);

        $this->assertSame('sep=;', $lines[0]);

        $headers = str_getcsv($lines[1], ';', '"', '');
        $row = str_getcsv($lines[2], ';', '"', '');

        $this->assertCount(11, $headers);
        $this->assertSame('SKU', $headers[0]);
        $this->assertSame('Valor del inventario (COP)', $headers[8]);
        $this->assertSame('WM-TEST-001', $row[0]);
        $this->assertSame('4', $row[4]);
        $this->assertSame('1000,00', $row[6]);
        $this->assertSame('4000,00', $row[8]);
        $this->assertSame('6000,00', $row[9]);
        $this->assertSame('Disponible', $row[10]);
    }
}
