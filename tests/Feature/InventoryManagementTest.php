<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_register_a_product(): void
    {
        $this->post(route('products.store'), [
            'name' => 'Arroz',
            'category' => 'Abarrotes',
            'stock' => 10,
            'minimum_stock' => 2,
            'buy_price' => 2500,
            'sale_price' => 3200,
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('products', 0);
    }

    public function test_admin_can_register_a_product_and_its_initial_stock_movement(): void
    {
        $category = Category::create(['name' => 'Abarrotes']);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('products.store'), [
                'sku' => 'wm-arroz-001',
                'name' => 'Arroz',
                'category_id' => $category->id,
                'stock' => 10,
                'minimum_stock' => 2,
                'buy_price' => 2500,
                'sale_price' => 3200,
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('products', [
            'sku' => 'WM-ARROZ-001',
            'name' => 'Arroz',
            'category' => 'Abarrotes',
            'category_id' => $category->id,
            'stock' => 10,
        ]);

        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => Product::where('name', 'Arroz')->value('id'),
            'type' => 'entry',
            'quantity' => 10,
            'notes' => 'Existencia inicial del producto',
            'created_by' => config('inventory.admin_username', 'admin'),
            'stock_before' => 0,
            'stock_after' => 10,
        ]);

        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_admin_can_register_a_product_without_an_initial_stock_movement(): void
    {
        $category = Category::create(['name' => 'Lácteos']);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('products.store'), [
                'sku' => 'WM-LECHE-001',
                'name' => 'Leche',
                'category_id' => $category->id,
                'stock' => 0,
                'minimum_stock' => 2,
                'buy_price' => 2500,
                'sale_price' => 3200,
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('products', [
            'name' => 'Leche',
            'stock' => 0,
        ]);

        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_internal_items_can_be_created_without_prices(): void
    {
        $category = Category::create(['name' => 'Equipos']);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('products.store'), [
                'sku' => 'EQ-001',
                'name' => 'Taladro de uso interno',
                'category_id' => $category->id,
                'stock' => 3,
                'minimum_stock' => 1,
                'buy_price' => '',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('products', [
            'sku' => 'EQ-001',
            'stock' => 3,
            'buy_price' => 0,
            'sale_price' => 0,
        ]);
    }

    public function test_updating_a_product_can_clear_one_price_without_affecting_the_other(): void
    {
        $category = Category::create(['name' => 'Insumos']);
        $product = Product::create([
            'sku' => 'INS-001',
            'name' => 'Papel',
            'category' => $category->name,
            'category_id' => $category->id,
            'stock' => 4,
            'minimum_stock' => 1,
            'buy_price' => 3500,
            'sale_price' => 4500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('products.update', $product), [
                'sku' => $product->sku,
                'name' => $product->name,
                'category_id' => $category->id,
                'minimum_stock' => 1,
                'sale_price' => '',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 4,
            'buy_price' => 3500,
            'sale_price' => 0,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_product_sku_is_unique_without_case_duplicates(): void
    {
        $category = Category::create(['name' => 'Despensa']);

        Product::create([
            'sku' => 'WM-ARROZ-002',
            'name' => 'Arroz existente',
            'category' => 'Despensa',
            'category_id' => $category->id,
            'stock' => 0,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->from(route('dashboard'))
            ->post(route('products.store'), [
                'sku' => 'wm-arroz-002',
                'name' => 'Otro arroz',
                'category_id' => $category->id,
                'stock' => 0,
                'minimum_stock' => 2,
                'buy_price' => 1000,
                'sale_price' => 1500,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('sku');

        $this->assertDatabaseCount('products', 1);
    }

    public function test_product_creation_is_rolled_back_when_initial_movement_cannot_be_saved(): void
    {
        $category = Category::create(['name' => 'Azúcar']);

        InventoryMovement::creating(static function (InventoryMovement $movement): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->withSession(['admin_authenticated' => true])
                ->post(route('products.store'), [
                    'sku' => 'WM-AZUCAR-001',
                    'name' => 'Azúcar',
                    'category_id' => $category->id,
                    'stock' => 8,
                    'minimum_stock' => 2,
                    'buy_price' => 3000,
                    'sale_price' => 3800,
                ]);

            $this->fail('The product creation should fail when the initial movement cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo registrar la existencia inicial.', $exception->getMessage());
        }

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_dashboard_search_matches_supplier_names_and_uses_clear_catalog_labels(): void
    {
        $supplier = Supplier::create(['name' => 'Distribuciones La Central']);

        Product::create([
            'sku' => 'WM-SUPPLIER-001',
            'name' => 'Producto de ejemplo',
            'category' => 'Abarrotes',
            'supplier_id' => $supplier->id,
            'stock' => 7,
            'minimum_stock' => 2,
            'buy_price' => 1200,
            'sale_price' => 1800,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard', ['search' => 'La Central']))
            ->assertOk()
            ->assertSee('Distribuciones La Central')
            ->assertSee('Nombre, código, categoría o proveedor')
            ->assertSee('Producto y código')
            ->assertSee('Unidades disponibles')
            ->assertSee('Costo unitario')
            ->assertSee('Precio de venta');
    }

    public function test_catalog_filters_follow_each_products_minimum_without_changing_inventory_totals(): void
    {
        $empty = $this->createProduct(0);
        $empty->update(['minimum_stock' => 0]);
        $low = $this->createProduct(1);
        $minimum = $this->createProduct(2);
        $available = $this->createProduct(3);

        $this->withSession(['admin_authenticated' => true]);

        foreach ([
            'low' => [$empty->id, $low->id, $minimum->id],
            'empty' => [$empty->id],
            'warning' => [$low->id, $minimum->id],
            'available' => [$available->id],
        ] as $filter => $expectedIds) {
            $this->get(route('dashboard', ['availability' => $filter]))
                ->assertOk()
                ->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === $expectedIds)
                ->assertViewHas('totalProducts', 4)
                ->assertViewHas('totalUnits', 6)
                ->assertViewHas('lowStockCount', 3)
                ->assertViewHas('emptyStockCount', 1)
                ->assertViewHas('inventoryValue', 6000.0)
                ->assertSee('Ver lista');
        }
    }

    public function test_catalog_breakdown_does_not_count_empty_products_twice(): void
    {
        $this->createProduct(0)->update(['minimum_stock' => 0]);
        $this->createProduct(1);
        $this->createProduct(2);
        $this->createProduct(3);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Disponible <strong>1</strong>', false)
            ->assertSee('Stock bajo <strong>2</strong>', false)
            ->assertSee('Agotado <strong>1</strong>', false)
            ->assertSee('badge-danger">Agotado</span>', false)
            ->assertSee('badge-warning">Stock bajo</span>', false)
            ->assertSee('badge-good">Disponible</span>', false)
            ->assertSee('Vista compacta');
    }

    public function test_empty_catalog_has_no_replenishment_link_or_coloured_segments(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('emptyStockCount', 0)
            ->assertViewHas('lowStockCount', 0)
            ->assertDontSee('Ver lista de productos por reponer')
            ->assertDontSee('flex-grow:', false)
            ->assertDontSee('Vista compacta');
    }

    public function test_catalog_combines_search_and_availability_across_pages(): void
    {
        foreach (range(1, 13) as $number) {
            $last = $this->createNamedProduct(sprintf('Caja %02d', $number));
        }
        $this->createNamedProduct('Bolsa');
        $this->createNamedProduct('Caja llena')->update(['stock' => 10]);
        $this->withSession(['admin_authenticated' => true]);

        $filters = ['search' => 'Caja', 'availability' => 'low'];
        $this->get(route('dashboard', $filters))
            ->assertOk()
            ->assertViewHas('products', fn ($products) => $products->total() === 13)
            ->assertSee(route('dashboard', $filters + ['page' => 2]).'#productos')
            ->assertSee('Siguiente')
            ->assertSee('name="availability" value="low"', false)
            ->assertDontSee('Caja llena');

        $this->get(route('dashboard', $filters + ['page' => 2]))
            ->assertOk()
            ->assertSee('Caja 13')
            ->assertSee(route('products.edit', $last))
            ->assertSee(route('movements.index', ['product_id' => $last->id]));

        $this->get(route('dashboard', ['search' => 'Caja llena', 'availability' => 'empty']))
            ->assertOk()
            ->assertSee('Ver todo el catálogo')
            ->assertDontSee('Aún no hay productos registrados.');
    }

    public function test_catalog_preserves_context_after_edit_and_recovers_an_empty_last_page(): void
    {
        $category = Category::create(['name' => 'Pruebas']);
        foreach (range(1, 13) as $number) {
            $product = $this->createNamedProduct(sprintf('Caja %02d', $number));
        }

        $filters = ['search' => 'Caja', 'availability' => 'low', 'page' => 2];
        $params = ['product' => $product] + $filters;
        $catalog = route('dashboard', $filters);
        $this->withSession(['admin_authenticated' => true])
            ->get($catalog)
            ->assertSee(route('products.edit', $params))
            ->assertSee(route('products.destroy', $params));

        $this->get(route('products.edit', $params + ['return_url' => 'ignored']))
            ->assertSee($catalog.'#productos')
            ->assertSee(route('products.update', $params))
            ->assertDontSee('return_url');

        $this->put(route('products.update', $params), [
            'sku' => 'CAJA-13',
            'name' => $product->name,
            'category_id' => $category->id,
            'minimum_stock' => 2,
        ])->assertRedirect($catalog);

        $this->delete(route('products.destroy', $params))->assertRedirect($catalog);
        $filters['page'] = 1;
        $this->get($catalog)->assertRedirect(route('dashboard', $filters));
        $this->get(route('dashboard', $filters))
            ->assertOk()
            ->assertSee('Producto eliminado.')
            ->assertSee('Caja 12')
            ->assertDontSee('Caja 13');
    }

    public function test_catalog_and_lookup_treat_wildcards_literally_and_prioritize_exact_codes(): void
    {
        $this->createNamedProduct('CAJAX01');
        $this->createNamedProduct('CAJA_01 adicional');
        $exact = $this->createNamedProduct('Zinc 10%!');
        $exact->update(['sku' => 'CAJA_01']);
        $this->withSession(['admin_authenticated' => true]);

        $this->get(route('dashboard', ['search' => 'caja_01']))
            ->assertViewHas('products', fn ($products) => $products->total() === 2 && $products->first()->is($exact));
        $this->get(route('dashboard', ['search' => '%!']))
            ->assertViewHas('products', fn ($products) => $products->total() === 1 && $products->first()->is($exact));
        $this->getJson(route('products.lookup', ['q' => 'caja_01']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $exact->id);
        $this->getJson(route('products.lookup', ['q' => ['bad']]))->assertUnprocessable();
    }

    public function test_catalog_rejects_malformed_filters(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->from(route('dashboard'))
            ->get(route('dashboard', ['availability' => 'unknown', 'search' => ['texto']]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors(['availability', 'search']);
    }

    public function test_employee_can_open_a_filtered_product_history_and_start_a_movement_without_catalog_management(): void
    {
        $product = $this->createProduct(0);
        $employee = User::create([
            'name' => 'Empleado de bodega',
            'username' => 'bodega',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])->get(route('dashboard', ['availability' => 'empty']))
            ->assertOk()
            ->assertSee('data-movement-product="'.$product->id.'" data-stock="0"', false)
            ->assertSee('id="movement-preview"', false)
            ->assertSee(route('movements.index', ['product_id' => $product->id]))
            ->assertDontSee(route('products.edit', $product))
            ->assertDontSee('aria-label="Eliminar ', false);

        $this->get(route('products.show', $product))->assertOk()->assertDontSee('Últimas órdenes de compra');
        $this->get(route('settings.edit'))->assertForbidden();
        $this->put(route('settings.update'), ['company' => 'Otro'])->assertForbidden();
        $this->post(route('products.import'), ['sheet' => 'datos'])->assertForbidden();
        $this->get(route('products.edit', $product))->assertForbidden();
        $this->delete(route('products.destroy', $product))->assertForbidden();
    }

    public function test_dashboard_does_not_load_the_entire_catalog_for_movement_entry(): void
    {
        foreach (range(1, 13) as $number) {
            $this->createNamedProduct(sprintf('Producto %02d', $number));
        }

        $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewMissing('allProducts')
            ->assertViewHas('selectedMovementProduct', null)
            ->assertSee('data-product-autocomplete', false)
            ->assertDontSee('Producto 13 (0 disponibles)');
    }

    public function test_product_lookup_finds_products_beyond_the_dashboard_page(): void
    {
        foreach (range(1, 13) as $number) {
            $lastProduct = $this->createNamedProduct(sprintf('Producto %02d', $number));
        }

        $this->withSession(['admin_authenticated' => true])
            ->getJson(route('products.lookup', ['q' => 'Producto 13']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $lastProduct->id)
            ->assertJsonPath('data.0.name', 'Producto 13')
            ->assertJsonPath('data.0.stock', 0);
    }

    public function test_product_lookup_returns_a_maximum_of_twenty_results(): void
    {
        foreach (range(1, 25) as $number) {
            $this->createNamedProduct(sprintf('Abastecimiento %02d', $number));
        }

        $this->withSession(['admin_authenticated' => true])
            ->getJson(route('products.lookup', ['q' => 'Abastecimiento']))
            ->assertOk()
            ->assertJsonCount(20, 'data');
    }

    public function test_product_lookup_can_search_by_sku_prefix(): void
    {
        $product = Product::create([
            'sku' => 'WM-CAFE-500',
            'name' => 'Café molido',
            'category' => 'Bebidas',
            'stock' => 12,
            'minimum_stock' => 2,
            'buy_price' => 2000,
            'sale_price' => 2800,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->getJson(route('products.lookup', ['q' => 'WM-CAFE']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.sku', 'WM-CAFE-500');
    }

    public function test_dashboard_restores_only_the_selected_product_after_movement_validation_error(): void
    {
        $product = $this->createNamedProduct('Producto recuperado');

        $this->withSession([
            'admin_authenticated' => true,
            '_old_input' => ['product_id' => $product->id],
        ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('selectedMovementProduct', fn ($selected): bool => $selected?->is($product) ?? false)
            ->assertSee('Producto recuperado', false);
    }

    public function test_employee_can_use_the_authenticated_product_lookup(): void
    {
        $employee = User::create([
            'name' => 'Empleado de consulta',
            'username' => 'employee.lookup',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $product = $this->createNamedProduct('Producto visible al empleado');

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])
            ->getJson(route('products.lookup', ['q' => 'Producto visible']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id);
    }

    public function test_guest_cannot_use_product_lookup_and_short_searches_are_rejected(): void
    {
        $this->getJson(route('products.lookup', ['q' => 'Arroz']))
            ->assertRedirect(route('login'));

        $this->withSession(['admin_authenticated' => true])
            ->getJson(route('products.lookup', ['q' => 'A']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_inventory_entry_increases_stock_and_creates_a_movement(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 5,
                'notes' => 'Compra de proveedor',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 15,
        ]);

        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 5,
            'notes' => 'Compra de proveedor',
            'created_by' => config('inventory.admin_username', 'admin'),
            'stock_before' => 10,
            'stock_after' => 15,
        ]);
    }

    public function test_inventory_exit_decreases_stock_and_records_before_and_after_balances(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'exit',
                'quantity' => 3,
                'notes' => 'Salida de prueba',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 7,
        ]);

        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'exit',
            'quantity' => 3,
            'stock_before' => 10,
            'stock_after' => 7,
            'created_by' => config('inventory.admin_username', 'admin'),
        ]);
    }

    public function test_inventory_movement_and_stock_are_rolled_back_when_movement_cannot_be_saved(): void
    {
        $product = $this->createProduct(stock: 10);

        InventoryMovement::creating(static function (InventoryMovement $movement): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->withSession(['admin_authenticated' => true])
                ->post(route('movements.store'), [
                    'product_id' => $product->id,
                    'type' => 'entry',
                    'quantity' => 5,
                    'notes' => 'Movimiento de prueba',
                ]);

            $this->fail('The movement should fail when it cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo registrar el movimiento de inventario.', $exception->getMessage());
        }

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 10,
        ]);

        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_exit_larger_than_available_stock_is_rejected(): void
    {
        $product = $this->createProduct(stock: 3);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'exit',
                'quantity' => 4,
                'notes' => 'Salida de prueba',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 3,
        ]);

        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_movement_requires_a_reason_or_observation(): void
    {
        $product = $this->createProduct(stock: 3);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('movements.store'), [
                'product_id' => $product->id,
                'type' => 'exit',
                'quantity' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('notes');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 3]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_product_with_registered_movements_cannot_be_deleted(): void
    {
        $product = $this->createProduct(stock: 5);

        InventoryMovement::create([
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 5,
            'notes' => 'Registro inicial de prueba',
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->delete(route('products.destroy', $product))
            ->assertRedirect()
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_replaying_an_inventory_form_does_not_change_stock_twice(): void
    {
        $product = $this->createProduct(5);
        $payload = [
            'request_id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'type' => 'exit',
            'quantity' => 2,
            'notes' => 'Entrega al equipo',
        ];
        $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard'))->assertSee('name="request_id"', false);
        $this->post(route('movements.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('movements.store'), $payload)->assertSessionHasErrors('quantity');
        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_workspace_activity_separates_periods_and_alerts_link_to_low_stock(): void
    {
        $this->freezeTime();
        $product = $this->createProduct(1);
        foreach ([['entry', 5, 7], ['entry', 4, 6], ['exit', 3, 0]] as [$type, $quantity, $ago]) {
            $movement = new InventoryMovement(['type' => $type, 'quantity' => $quantity, 'product_id' => $product->id, 'notes' => 'Prueba']);
            $movement->created_at = now()->subDays($ago);
            $movement->save();
        }

        $this->withSession(['admin_authenticated' => true])
            ->get(route('workspace.activity', ['days' => 7]))
            ->assertOk()
            ->assertViewHas('incoming', 4)
            ->assertViewHas('outgoing', 3)
            ->assertViewHas('previousIn', 5)
            ->assertViewHas('series', fn ($series) => count($series) === 7 && $series[6]['net'] === 1);
        $this->getJson(route('workspace.activity', ['days' => 365]))->assertUnprocessable();
        $this->getJson(route('workspace.alerts'))->assertOk()
            ->assertJsonPath('alerts.0.url', route('dashboard', ['availability' => 'low']).'#productos');
    }

    public function test_product_detail_shows_location_and_rejects_an_obsolete_edit(): void
    {
        $category = Category::create(['name' => 'Insumos']);
        $product = $this->createProduct(1);
        $product->update(['location' => 'Estante B', 'unit_label' => 'Caja']);
        $this->withSession(['admin_authenticated' => true])
            ->get(route('products.show', $product))
            ->assertOk()->assertSee('Estante B')->assertSee('Caja')->assertViewHas('reorder', 1);
        $revision = $this->get(route('products.edit', $product))->viewData('revision');
        $product->update(['name' => 'Nombre nuevo']);
        $this->put(route('products.update', $product), [
            'sku' => 'CAJA-100',
            'name' => 'Nombre anterior',
            'category_id' => $category->id,
            'minimum_stock' => 3,
            'revision' => $revision,
        ])->assertSessionHasErrors('revision');
        $this->assertSame('Nombre nuevo', $product->fresh()->name);
    }

    public function test_administrator_can_brand_reports(): void
    {
        $this->get(route('settings.edit'))->assertRedirect(route('login'));
        $this->withSession(['admin_authenticated' => true])
            ->put(route('settings.update'), ['company' => 'Bodega de prueba', 'nit' => '123'])
            ->assertRedirect(route('settings.edit'));
        $this->get(route('settings.edit'))->assertOk()->assertSee('Bodega de prueba');
        $this->get(route('reports.index'))->assertOk()->assertSee('Bodega de prueba');
    }

    public function test_sheet_requires_preview_and_rechecks_duplicates_before_writing(): void
    {
        Category::create(['name' => 'Papelería']);
        $url = route('products.import');
        $row = "A-10\tCarpeta\tPapelería\t7\t2";
        $this->withSession(['admin_authenticated' => true])->get($url)->assertOk();
        $this->post($url, ['sheet' => $row."\n".$row])->assertSee('SKU repetido');
        $revision = $this->post($url, ['sheet' => $row])->assertOk()->viewData('revision');
        $this->post($url, ['sheet' => $row, 'approve' => 'invalid'])->assertSee('La información cambió');
        $this->assertDatabaseCount('products', 0);
        $this->post($url, ['sheet' => $row, 'approve' => $revision])->assertRedirect(route('dashboard'));
        $this->post($url, ['sheet' => $row, 'approve' => $revision])->assertSee('ya está registrado');
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_audits', 1);
        $this->assertDatabaseHas('inventory_movements', ['stock_before' => 0, 'stock_after' => 7]);
    }

    public function test_loss_requires_an_exit_and_can_be_traced_by_lot(): void
    {
        $product = $this->createProduct(7);
        $payload = [
            'product_id' => $product->id,
            'quantity' => 3,
            'notes' => 'Verificado',
            'reason' => 'loss',
            'lot' => 'ABC-1',
            'expires_on' => '2028-01-01',
        ];
        $this->withSession(['admin_authenticated' => true])
            ->post(route('movements.store'), $payload + ['type' => 'entry'])->assertSessionHasErrors('reason');
        $this->assertSame(7, $product->fresh()->stock);
        $this->post(route('movements.store'), $payload + ['type' => 'exit'])->assertSessionHasNoErrors();
        $this->assertSame(4, $product->fresh()->stock);
        $this->get(route('movements.index', ['lot' => 'ABC-1', 'reason' => 'loss']))
            ->assertOk()->assertSee('Pérdida · Lote ABC-1 · Vence 2028-01-01');
        $this->get(route('movements.index', ['lot' => 'ABC-2']))->assertDontSee('Verificado');
    }

    public function test_product_photo_can_be_saved_viewed_and_removed(): void
    {
        $category = Category::create(['name' => 'Prueba']);
        $photo = UploadedFile::fake()->createWithContent('producto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        ));
        $data = [
            'sku' => 'FOTO-01',
            'name' => 'Producto con foto',
            'category_id' => $category->id,
            'minimum_stock' => 2,
        ];
        $this->withSession(['admin_authenticated' => true])
            ->post(route('products.store'), $data + ['stock' => 1, 'photo' => $photo])
            ->assertSessionHasNoErrors();
        $product = Product::where('sku', 'FOTO-01')->firstOrFail();
        $this->get(route('products.show', $product))->assertOk()->assertSee('data:image/png;base64,', false);
        $this->put(route('products.update', $product), $data + ['remove_photo' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('product_photos', 0);
    }

    private function createNamedProduct(string $name): Product
    {
        return Product::create([
            'name' => $name,
            'category' => 'Pruebas',
            'stock' => 0,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);
    }

    public function test_summary_supplies_pagination_total_and_location_search_is_literal(): void
    {
        $this->createProduct(0);
        $this->createProduct(1)->update(['location' => 'A_01']);
        $this->createProduct(2)->update(['location' => 'AX01']);
        $this->createProduct(4)->update(['location' => 'A_01']);

        $this->withSession(['admin_authenticated' => true]);
        DB::enableQueryLog();
        $this->get(route('dashboard', ['availability' => 'warning']))->assertOk()
            ->assertViewHas('products', fn ($page) => $page->total() === 2)
            ->assertSee('Falta 1 para el mínimo');
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $this->assertFalse($queries->contains(fn ($sql) => str_contains(strtolower($sql), 'count(*) as aggregate from "products"')));

        $this->get(route('dashboard', ['availability' => 'warning', 'search' => 'A_01']))
            ->assertOk()->assertViewHas('products', fn ($page) => $page->total() === 1)
            ->assertViewHas('totalProducts', 4)->assertDontSee('AX01');
    }

    public function test_invalid_product_input_types_do_not_create_records(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->postJson(route('products.store'), ['sku' => ['SKU'], 'name' => ['Invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors(['sku', 'name']);
        $this->assertDatabaseCount('products', 0);
    }

    public function test_search_counts_all_states_without_extra_pagination_or_pending_delivery_queries(): void
    {
        foreach ([0, 1, 2, 4] as $stock) {
            $this->createProduct($stock)->update(['location' => 'Zona A']);
        }
        $this->createProduct(0)->update(['location' => 'Zona B']);
        DB::enableQueryLog();
        $this->withSession(['admin_authenticated' => true])
            ->get(route('dashboard', ['search' => 'Zona A', 'availability' => 'warning']))
            ->assertOk()->assertViewHas('filterTotals', ['' => 4, 'low' => 3, 'empty' => 1, 'warning' => 2, 'available' => 1])
            ->assertViewHas('totalProducts', 5)->assertSee('Mostrando 1–2 de 2')->assertSee('Quitar filtros');
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $this->assertFalse($queries->contains(fn ($sql) => str_contains(strtolower($sql), 'count(*) as aggregate from "products"')));
        $this->assertFalse($queries->contains(fn ($sql) => str_contains($sql, 'pending_items_count')));
    }

    private function createProduct(int $stock): Product
    {
        return Product::create([
            'name' => 'Producto de prueba',
            'category' => 'Pruebas',
            'stock' => $stock,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);
    }
}
