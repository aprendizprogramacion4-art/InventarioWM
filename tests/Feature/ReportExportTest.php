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

    public function test_excel_export_returns_a_formatted_xlsx_workbook_with_utf8_and_stock_alerts(): void
    {
        $supplier = Supplier::create(['name' => 'PRD-001']);

        Product::create([
            'sku' => 'TS-12345',
            'name' => 'Coca-Cola x 6 & botella',
            'category' => 'Bebidas',
            'supplier_id' => $supplier->id,
            'stock' => 20,
            'minimum_stock' => 5,
            'buy_price' => 80000,
            'sale_price' => 120000,
        ]);

        Product::create([
            'sku' => 'GS-12-PO',
            'name' => 'Caja de quipitos x 10',
            'category' => 'Dulces',
            'stock' => 1,
            'minimum_stock' => 10,
            'buy_price' => 3000,
            'sale_price' => 20000,
        ]);

        Product::create([
            'sku' => 'OUT-001',
            'name' => 'Producto agotado',
            'category' => 'Varios',
            'stock' => 0,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 2000,
        ]);

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.excel'));

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition', 'attachment; filename="inventario-wm.xlsx"');

        $content = $response->getContent();

        $this->assertStringStartsWith("PK\x03\x04", $content);
        $this->assertStringContainsString('[Content_Types].xml', $content);
        $this->assertStringContainsString('xl/worksheets/sheet1.xml', $content);
        $this->assertStringContainsString('xl/styles.xml', $content);
        $this->assertStringContainsString('INVENTARIO WM | REPORTE GENERAL', $content);
        $this->assertStringContainsString('Categoría', $content);
        $this->assertStringContainsString('Stock mínimo', $content);
        $this->assertStringNotContainsString('CategorÃ­a', $content);
        $this->assertStringContainsString('Coca-Cola x 6 &amp; botella', $content);
        $this->assertStringContainsString('1600000.00', $content);
        $this->assertStringContainsString('2400000.00', $content);
        $this->assertStringContainsString('Disponible', $content);
        $this->assertStringContainsString('Stock bajo', $content);
        $this->assertStringContainsString('Agotado', $content);
        $this->assertStringContainsString('<autoFilter ref="A6:K9"/>', $content);
        $this->assertStringContainsString('topLeftCell="A7"', $content);

        // CI enables ZipArchive to inspect the generated Office Open XML package.
        // The application itself does not need this extension to create the file.
        if (class_exists(\ZipArchive::class)) {
            $temporaryFile = tempnam(sys_get_temp_dir(), 'inventario-wm-');

            try {
                file_put_contents($temporaryFile, $content);
                $archive = new \ZipArchive();

                $this->assertSame(true, $archive->open($temporaryFile));
                $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
                $styles = $archive->getFromName('xl/styles.xml');

                $this->assertIsString($worksheet);
                $this->assertIsString($styles);
                $this->assertStringContainsString('Coca-Cola x 6 &amp; botella', $worksheet);
                $this->assertStringContainsString('FFFEE2E2', $styles);
                $archive->close();
            } finally {
                @unlink($temporaryFile);
            }
        }
    }
}
