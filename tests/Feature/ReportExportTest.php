<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_export_uses_excel_friendly_delimiter_and_neutralizes_spreadsheet_formulas(): void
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

        $content = $response->getContent();

        $this->assertStringContainsString('SKU;Producto;Categoría;Proveedor;Existencias;Stock mínimo;Precio compra;Precio venta', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString("'+SUM", $content);
        $this->assertStringContainsString("'+SUM(2,2)", $content);
        $this->assertStringContainsString("SKU", $content);
    }
}
