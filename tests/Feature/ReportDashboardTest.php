<?php

namespace Tests\Feature;

use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_reports_show_current_valuation_and_rotation_for_the_selected_period(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00:00'));

        $noExits = $this->createProduct(
            sku: 'SN-SALIDAS',
            name: 'Producto sin salidas',
            category: 'Bebidas',
            stock: 3,
            minimumStock: 3,
            buyPrice: 1000,
            salePrice: 1500,
        );
        $withExits = $this->createProduct(
            sku: 'CON-SALIDAS',
            name: 'Producto con salidas',
            category: 'Aseo',
            stock: 10,
            minimumStock: 2,
            buyPrice: 2000,
            salePrice: 3000,
        );

        $this->createMovement($withExits, 'entry', 6, '2026-12-02 09:00:00');
        $this->createMovement($withExits, 'exit', 4, '2026-12-02 10:00:00');
        $this->createMovement($noExits, 'exit', 25, '2026-11-30 10:00:00');

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', [
                'from' => '2026-12-01',
                'to' => '2026-12-03',
            ]))
            ->assertOk()
            ->assertSee('Valor al costo')
            ->assertSee('Venta potencial')
            ->assertSee('Productos con menor salida')
            ->assertSee('Cobertura estimada')
            ->assertSee('7,5 días')
            ->assertSee('2026-12-01 al 2026-12-03');

        $response->assertViewHas('totalProducts', 2);
        $response->assertViewHas('totalUnits', 13);
        $response->assertViewHas('lowStockCount', 1);
        $response->assertViewHas('inventoryCost', 23000.0);
        $response->assertViewHas('potentialSalesValue', 34500.0);
        $response->assertViewHas('totalEntries', 6);
        $response->assertViewHas('totalExits', 4);
        $response->assertViewHas('categories', function ($categories): bool {
            return $categories->count() === 2
                && (int) $categories->firstWhere('category', 'Bebidas')->product_count === 1;
        });
        $response->assertViewHas('rotation', function ($rotation) use ($noExits, $withExits): bool {
            return $rotation->count() === 2
                && (int) $rotation[0]->id === $noExits->id
                && (int) $rotation[0]->exits === 0
                && $rotation[0]->estimated_coverage_days === null
                && (int) $rotation[1]->id === $withExits->id
                && (int) $rotation[1]->entries === 6
                && (int) $rotation[1]->exits === 4
                && (float) $rotation[1]->estimated_coverage_days === 7.5;
        });
    }

    public function test_report_reuses_one_movement_scan_for_totals_and_product_rotation(): void
    {
        $noMovements = $this->createProduct(
            sku: 'A-SIN-MOVIMIENTOS',
            name: 'A Producto sin movimientos',
            category: 'General',
            stock: 5,
            minimumStock: 2,
            buyPrice: 1000,
            salePrice: 1500,
        );
        $withMovements = $this->createProduct(
            sku: 'Z-CON-MOVIMIENTOS',
            name: 'Z Producto con movimientos',
            category: 'General',
            stock: 12,
            minimumStock: 2,
            buyPrice: 1000,
            salePrice: 1500,
        );

        $this->createMovement($withMovements, 'entry', 7, now()->toDateTimeString());
        $this->createMovement($withMovements, 'exit', 3, now()->toDateTimeString());

        $movementQueries = [];
        DB::listen(static function (QueryExecuted $query) use (&$movementQueries): void {
            if (str_contains(strtolower($query->sql), 'inventory_movements')) {
                $movementQueries[] = $query->sql;
            }
        });

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertViewHas('totalEntries', 7)
            ->assertViewHas('totalExits', 3)
            ->assertViewHas('rotation', function ($rotation) use ($noMovements, $withMovements): bool {
                return $rotation->count() === 2
                    && (int) $rotation[0]->id === $noMovements->id
                    && (int) $rotation[0]->entries === 0
                    && (int) $rotation[0]->exits === 0
                    && (int) $rotation[0]->total_entries === 7
                    && (int) $rotation[0]->total_exits === 3
                    && (int) $rotation[1]->id === $withMovements->id
                    && (int) $rotation[1]->entries === 7
                    && (int) $rotation[1]->exits === 3;
            });

        $this->assertCount(1, $movementQueries, 'El informe debe consultar inventory_movements una sola vez para el período.');
    }

    public function test_report_suggests_only_the_units_needed_to_reach_minimum_stock(): void
    {
        $belowMinimum = $this->createProduct(
            sku: 'STOCK-BAJO-01',
            name: 'Producto por debajo',
            category: 'Aseo',
            stock: 1,
            minimumStock: 5,
            buyPrice: 700,
            salePrice: 1000,
        );
        $atMinimum = $this->createProduct(
            sku: 'STOCK-MIN-01',
            name: 'Producto en mínimo',
            category: 'Bebidas',
            stock: 3,
            minimumStock: 3,
            buyPrice: 2000,
            salePrice: 2500,
        );
        $aboveMinimum = $this->createProduct(
            sku: 'STOCK-OK-01',
            name: 'Producto disponible',
            category: 'Despensa',
            stock: 12,
            minimumStock: 4,
            buyPrice: 1000,
            salePrice: 1500,
        );

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Plan de reposición sugerido')
            ->assertSee('Unidades para recuperar el mínimo')
            ->assertSee('Costo estimado de reposición')
            ->assertSee('badge-warning">Stock bajo</span>', false)
            ->assertSee('badge-warning">En el mínimo</span>', false)
            ->assertSee('Producto por debajo')
            ->assertSee('Producto en mínimo');

        $response->assertViewHas('replenishmentProductCount', 2);
        $response->assertViewHas('replenishmentUnits', 4);
        $response->assertViewHas('replenishmentCost', 2800.0);
        $response->assertViewHas('replenishment', function ($replenishment) use ($belowMinimum, $atMinimum, $aboveMinimum): bool {
            $items = $replenishment->getCollection();
            $first = $items->first();
            $last = $items->last();

            return $replenishment->total() === 2
                && (int) $first->id === $belowMinimum->id
                && (int) $first->suggested_quantity === 4
                && (float) $first->estimated_cost === 2800.0
                && (int) $last->id === $atMinimum->id
                && (int) $last->suggested_quantity === 0
                && ! $items->contains(fn ($item): bool => (int) $item->id === $aboveMinimum->id);
        });
    }

    public function test_replenishment_identifies_zero_units_as_empty_even_at_a_zero_minimum(): void
    {
        $this->createProduct('SIN-STOCK', 'Cartón', 'Empaques', 0, 0, 100, 200);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('initialAlerts', fn ($alerts): bool => $alerts[0]['detail'] === '1 en total · 1 agotados')
            ->assertSee('badge-danger">Agotado</span>', false)
            ->assertDontSee('badge-warning">En el mínimo</span>', false);
    }

    public function test_replenishment_plan_shows_an_empty_state_when_all_products_are_above_minimum(): void
    {
        $this->createProduct(
            sku: 'STOCK-SANO-01',
            name: 'Producto disponible',
            category: 'Despensa',
            stock: 10,
            minimumStock: 3,
            buyPrice: 1000,
            salePrice: 1500,
        );

        $response = $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('data-initial-alerts="[]"', false)
            ->assertSee('No hay productos en el mínimo ni por debajo.');

        $response->assertViewHas('replenishmentProductCount', 0);
        $response->assertViewHas('replenishmentUnits', 0);
        $response->assertViewHas('replenishmentCost', 0.0);
        $response->assertViewHas('replenishment', fn ($replenishment): bool => $replenishment->total() === 0);
    }

    public function test_replenishment_reuses_inventory_totals_on_the_second_page(): void
    {
        $productIds = [];

        foreach (range(1, 22) as $number) {
            $productIds[] = $this->createProduct(
                sku: 'REPOSICION-'.$number,
                name: 'Producto de reposición',
                category: 'General',
                stock: 1,
                minimumStock: 3,
                buyPrice: 1000,
                salePrice: 1500,
            )->id;
        }

        $replenishmentQueries = [];
        DB::listen(static function (QueryExecuted $query) use (&$replenishmentQueries): void {
            if (str_contains($query->sql, 'where "stock" <= "minimum_stock"')) {
                $replenishmentQueries[] = $query->sql;
            }
        });

        $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', ['replenishment_page' => 2]))
            ->assertOk()
            ->assertSee('Productos 21 a 22 de 22')
            ->assertSee('replenishment_page=1#reposicion')
            ->assertViewHas('lowStockCount', 22)
            ->assertViewHas('replenishmentProductCount', 22)
            ->assertViewHas('replenishmentUnits', 44)
            ->assertViewHas('replenishmentCost', 44000.0)
            ->assertViewHas('replenishment', fn ($replenishment): bool => $replenishment->total() === 22
                && $replenishment->getCollection()->pluck('id')->all() === array_slice($productIds, 20));

        $this->assertCount(1, $replenishmentQueries);
    }

    public function test_replenishment_returns_to_an_available_page_after_stock_changes(): void
    {
        $this->createProduct('PAPEL', 'Papel', 'General', 1, 3, 1000, 1500);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', ['replenishment_page' => 2]))
            ->assertOk()
            ->assertViewHas('replenishment', fn ($plan): bool => $plan->currentPage() === 1 && $plan->count() === 1)
            ->assertDontSee('No hay productos en el mínimo ni por debajo.');
    }

    public function test_report_defaults_to_the_last_thirty_calendar_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00:00'));

        $this->withSession(['admin_authenticated' => true])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('pendingPurchaseOrderCount', 0)
            ->assertViewHas('pendingPurchaseUnits', 0)
            ->assertViewHas('pendingPurchaseValue', 0.0)
            ->assertViewHas('fromDate', '2026-11-04')
            ->assertViewHas('toDate', '2026-12-03');
    }

    public function test_report_rejects_a_date_range_where_end_precedes_start(): void
    {
        $this->from(route('reports.index'))
            ->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', [
                'from' => '2026-12-04',
                'to' => '2026-12-01',
            ]))
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors('to');
    }

    public function test_report_rejects_a_future_start_date_when_the_default_end_date_is_earlier(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00:00'));

        $this->from(route('reports.index'))
            ->withSession(['admin_authenticated' => true])
            ->get(route('reports.index', ['from' => '2026-12-04']))
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors('to');
    }

    public function test_guest_cannot_open_reports(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));
    }

    private function createProduct(
        string $sku,
        string $name,
        string $category,
        int $stock,
        int $minimumStock,
        float $buyPrice,
        float $salePrice
    ): Product {
        return Product::create([
            'sku' => $sku,
            'name' => $name,
            'category' => $category,
            'stock' => $stock,
            'minimum_stock' => $minimumStock,
            'buy_price' => $buyPrice,
            'sale_price' => $salePrice,
        ]);
    }

    private function createMovement(Product $product, string $type, int $quantity, string $createdAt): void
    {
        $timestamp = Carbon::parse($createdAt);

        DB::table('inventory_movements')->insert([
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $quantity,
            'notes' => 'Movimiento de prueba',
            'created_by' => 'admin',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
