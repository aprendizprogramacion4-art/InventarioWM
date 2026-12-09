<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierDelivery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupplierDeliveryExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_supplier_deliveries_by_product_supplier_status_and_dates(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Filtros']);
        $supplierUser = $this->supplierUser($supplier);
        $product = $this->createProduct($supplier, 'FILTER-SKU-001', 'Producto filtrado');

        $matchingDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'REM-FILTER-001',
            'partially_approved',
            now()->toDateTimeString()
        );
        $this->createItem($matchingDelivery, $product);

        $outsideDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'REM-FILTER-002',
            'approved',
            now()->subDay()->toDateTimeString()
        );
        $this->createItem($outsideDelivery, $product);

        $response = $this->withSession($this->adminSession())
            ->get(route('supplier-deliveries.index', [
                'search' => 'FILTER-SKU-001',
                'supplier_id' => $supplier->id,
                'status' => 'partially_approved',
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('REM-FILTER-001')
            ->assertDontSee('REM-FILTER-002')
            ->assertSee('Exportar historial CSV');

        $response->assertViewHas('filters', function (array $filters) use ($supplier): bool {
            return $filters['search'] === 'FILTER-SKU-001'
                && (int) $filters['supplier_id'] === $supplier->id
                && $filters['status'] === 'partially_approved';
        });

        $exportUrl = route('supplier-deliveries.export', [
            'search' => 'FILTER-SKU-001',
            'status' => 'partially_approved',
            'supplier_id' => $supplier->id,
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]);

        $response->assertSee(str_replace('&', '&amp;', $exportUrl), false);
    }

    public function test_admin_can_export_filtered_supplier_delivery_lines_as_excel_friendly_csv(): void
    {
        $supplier = Supplier::create(['name' => '@Proveedor CSV']);
        $supplierUser = $this->supplierUser($supplier);
        $product = $this->createProduct(
            $supplier,
            'CSV-EXPORT-001',
            '=HYPERLINK("https://example.com","Producto")'
        );

        $delivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'REM-CSV-001',
            'partially_approved',
            now()->toDateTimeString(),
            '=2+2'
        );
        $this->createItem($delivery, $product, [
            'quantity_delivered' => 12,
            'quantity_approved' => 5,
            'quantity_closed_missing' => 2,
            'unit_cost' => 2500.99,
            'status' => 'partially_approved',
            'return_notes' => '@revisar',
        ]);

        $otherSupplier = Supplier::create(['name' => 'Proveedor excluido']);
        $otherUser = $this->supplierUser($otherSupplier);
        $otherProduct = $this->createProduct($otherSupplier, 'CSV-OTHER-002', 'Producto fuera del filtro');
        $otherDelivery = $this->createDelivery(
            $otherSupplier,
            $otherUser,
            'REM-CSV-OTHER',
            'approved',
            now()->toDateTimeString()
        );
        $this->createItem($otherDelivery, $otherProduct, [
            'quantity_delivered' => 3,
            'quantity_approved' => 3,
            'status' => 'approved',
        ]);

        $response = $this->withSession($this->adminSession())
            ->get(route('supplier-deliveries.export', [
                'search' => 'CSV-EXPORT-001',
                'supplier_id' => $supplier->id,
                'status' => 'partially_approved',
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=entregas-proveedores-inventario-wm.csv');

        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString("'@Proveedor CSV", $content);
        $this->assertStringContainsString("'=2+2", $content);
        $this->assertStringContainsString("'@revisar", $content);
        $this->assertStringNotContainsString('CSV-OTHER-002', $content);
        $this->assertStringNotContainsString('REM-CSV-OTHER', $content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($content, 3));
        rewind($stream);

        $headers = fgetcsv($stream, null, ';', '"', '');
        $row = fgetcsv($stream, null, ';', '"', '');

        fclose($stream);

        $this->assertSame('Fecha y hora de envío', $headers[0]);
        $this->assertSame('Unidades pendientes', $headers[15]);
        $this->assertSame('Costo de unidades aprobadas', $headers[17]);
        $this->assertSame('REM-CSV-001', $row[2]);
        $this->assertSame('Aprobación parcial', $row[3]);
        $this->assertSame('CSV-EXPORT-001', $row[4]);
        $this->assertSame("'=HYPERLINK(\"https://example.com\",\"Producto\")", $row[5]);
        $this->assertSame('12', (string) $row[11]);
        $this->assertSame('5', (string) $row[12]);
        $this->assertSame('2', (string) $row[13]);
        $this->assertSame('5', (string) $row[15]);
        $this->assertSame('2500.99', $row[16]);
        $this->assertSame('12504.95', $row[17]);
    }

    public function test_employee_cannot_export_supplier_delivery_history(): void
    {
        $employee = User::create([
            'name' => 'Empleado de prueba',
            'username' => 'employee.supplier.export',
            'password' => Hash::make('employee-password'),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])->get(route('supplier-deliveries.export'))->assertForbidden();

        $this->get(route('supplier-deliveries.export'))->assertForbidden();
    }

    private function supplierUser(Supplier $supplier): User
    {
        return User::create([
            'name' => 'Usuario '.$supplier->name,
            'username' => 'supplier.'.uniqid(),
            'password' => Hash::make('supplier-password'),
            'role' => 'supplier',
            'supplier_id' => $supplier->id,
            'is_active' => true,
        ]);
    }

    private function createProduct(Supplier $supplier, string $sku, string $name): Product
    {
        return Product::create([
            'sku' => $sku,
            'name' => $name,
            'category' => 'Pruebas',
            'supplier_id' => $supplier->id,
            'stock' => 4,
            'minimum_stock' => 2,
            'buy_price' => 2000,
            'sale_price' => 3000,
        ]);
    }

    private function createDelivery(
        Supplier $supplier,
        User $supplierUser,
        string $reference,
        string $status,
        string $submittedAt,
        ?string $notes = null
    ): SupplierDelivery {
        return SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $supplierUser->id,
            'reference' => $reference,
            'status' => $status,
            'notes' => $notes,
            'submitted_at' => $submittedAt,
        ]);
    }

    private function createItem(
        SupplierDelivery $delivery,
        Product $product,
        array $overrides = []
    ): void {
        $delivery->items()->create(array_merge([
            'product_id' => $product->id,
            'proposal_status' => 'not_applicable',
            'quantity_delivered' => 1,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2000,
            'status' => 'pending',
        ], $overrides));
    }

    private function adminSession(): array
    {
        return [
            'inventory_authenticated' => true,
            'inventory_role' => 'admin',
            'inventory_username' => 'admin',
            'admin_authenticated' => true,
        ];
    }
}
