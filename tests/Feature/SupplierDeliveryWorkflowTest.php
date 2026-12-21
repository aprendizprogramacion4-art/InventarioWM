<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\Supplier;
use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryEvent;
use App\Models\SupplierDeliveryItem;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupplierDeliveryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_delivery_detail_preloads_active_complementary_units_for_admin_and_supplier(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Resumen Complementos']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier);

        $delivery = SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $user->id,
            'reference' => 'REM-PRELOAD-PARENT',
            'status' => 'partially_approved',
            'submitted_at' => now(),
        ]);

        $firstParent = $delivery->items()->create([
            'product_id' => $product->id,
            'proposal_status' => 'not_applicable',
            'quantity_delivered' => 10,
            'quantity_approved' => 2,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2400,
            'status' => 'partially_approved',
        ]);
        $secondParent = $delivery->items()->create([
            'product_id' => $product->id,
            'proposal_status' => 'not_applicable',
            'quantity_delivered' => 8,
            'quantity_approved' => 2,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2400,
            'status' => 'partially_approved',
        ]);

        $complementDelivery = SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $user->id,
            'reference' => 'REM-PRELOAD-COMPLEMENTS',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $complementDelivery->items()->create([
            'product_id' => $product->id,
            'complements_item_id' => $firstParent->id,
            'proposal_status' => 'not_applicable',
            'quantity_delivered' => 3,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2400,
            'status' => 'pending',
        ]);
        $complementDelivery->items()->create([
            'product_id' => $product->id,
            'complements_item_id' => $firstParent->id,
            'proposal_status' => 'not_applicable',
            'quantity_delivered' => 4,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2400,
            'status' => 'returned',
        ]);
        $complementDelivery->items()->create([
            'product_id' => $product->id,
            'complements_item_id' => $secondParent->id,
            'proposal_status' => 'not_applicable',
            'quantity_delivered' => 2,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2400,
            'status' => 'pending',
        ]);

        $aggregateQueries = [];
        DB::listen(static function (QueryExecuted $query) use (&$aggregateQueries): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'sum(') && str_contains($sql, 'supplier_delivery_items')) {
                $aggregateQueries[] = $query->sql;
            }
        });

        $adminResponse = $this->asAdmin()
            ->get(route('supplier-deliveries.show', $delivery))
            ->assertOk()
            ->assertViewHas('delivery', function (SupplierDelivery $loaded) use ($firstParent, $secondParent): bool {
                $items = $loaded->items->keyBy('id');

                return (int) $items[$firstParent->id]->active_complementary_units === 3
                    && $items[$firstParent->id]->quantityPending() === 5
                    && (int) $items[$secondParent->id]->active_complementary_units === 2
                    && $items[$secondParent->id]->quantityPending() === 4;
            });

        $this->assertCount(
            1,
            $aggregateQueries,
            'El detalle administrativo debe calcular los complementos activos en una sola consulta agregada.'
        );

        $aggregateQueries = [];

        $supplierResponse = $this->asSupplier($user, $supplier)
            ->get(route('supplier.deliveries.show', $delivery))
            ->assertOk()
            ->assertViewHas('delivery', function (SupplierDelivery $loaded) use ($firstParent, $secondParent): bool {
                $items = $loaded->items->keyBy('id');

                return (int) $items[$firstParent->id]->active_complementary_units === 3
                    && $items[$firstParent->id]->quantityPending() === 5
                    && (int) $items[$secondParent->id]->active_complementary_units === 2
                    && $items[$secondParent->id]->quantityPending() === 4;
            });

        $this->assertCount(
            1,
            $aggregateQueries,
            'El detalle del proveedor debe calcular los complementos activos en una sola consulta agregada.'
        );
    }

    public function test_admin_can_create_a_separate_supplier_portal_account(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Portal']);

        $this->asAdmin()->get(route('suppliers.edit', $supplier))
            ->assertOk()
            ->assertSee('Crear acceso al portal')
            ->assertSee('action="'.route('suppliers.portal-access', $supplier).'"', false)
            ->assertSee('name="password_confirmation"', false);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('suppliers.portal-access', $supplier), [
                'name' => 'Contacto proveedor',
                'username' => 'portal.proveedor',
                'password' => 'supplier-secret-2026',
                'password_confirmation' => 'supplier-secret-2026',
            ])
            ->assertRedirect(route('suppliers.edit', $supplier));

        $user = User::query()->where('username', 'portal.proveedor')->firstOrFail();

        $this->assertSame('supplier', $user->role);
        $this->assertSame($supplier->id, $user->supplier_id);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('supplier-secret-2026', $user->password));
    }

    public function test_portal_errors_do_not_replace_supplier_details_or_echo_passwords(): void
    {
        $supplier = Supplier::create(['name' => 'Empresa de prueba']);
        $edit = route('suppliers.edit', $supplier);

        $this->asAdmin()->from($edit)
            ->post(route('suppliers.portal-access', $supplier), [
                'name' => 'Nombre de la cuenta',
                'username' => config('inventory.admin_username'),
                'password' => 'prueba-no-mostrar',
                'password_confirmation' => 'otra-confirmacion',
            ])
            ->assertRedirect($edit)
            ->assertSessionHasErrorsIn('portal', ['username', 'password'])
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');

        $this->get($edit)->assertOk()
            ->assertSee('id="edit-supplier-name" name="name" value="Empresa de prueba"', false)
            ->assertSee('id="portal-name" name="name" value="Nombre de la cuenta"', false)
            ->assertSee('id="portal-username-error"', false)
            ->assertSee('Las contraseñas no coinciden.')
            ->assertDontSee('prueba-no-mostrar');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_new_credentials_revoke_supplier_sessions_and_cannot_reactivate_an_account(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor de prueba']);
        $user = $this->supplierUser($supplier);
        $credentials = [
            'name' => 'Nuevo contacto',
            'username' => 'nuevo.contacto',
            'password' => 'credencial-nueva',
            'password_confirmation' => 'credencial-nueva',
        ];

        $this->asAdmin()->post(route('suppliers.portal-access', $supplier), $credentials)
            ->assertRedirect(route('suppliers.edit', $supplier))->assertSessionHasNoErrors();
        $this->assertSame(2, $user->fresh()->auth_version);
        $this->assertTrue(Hash::check($credentials['password'], $user->fresh()->password));
        $this->asSupplier($user, $supplier)->get(route('supplier.dashboard'))->assertRedirect(route('login'));

        $this->asAdmin()->patch(route('suppliers.portal-access.status', $supplier))->assertRedirect();
        $this->post(route('suppliers.portal-access', $supplier), $credentials + ['is_active' => true])
            ->assertSessionHasNoErrors();
        $this->get(route('suppliers.edit', $supplier))
            ->assertSee('Actualizar credenciales')
            ->assertSee('El acceso seguirá inactivo')
            ->assertSee('nuevo.contacto');
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame(4, $user->fresh()->auth_version);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_only_the_admin_can_manage_supplier_credentials(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor privado']);
        $endpoint = route('suppliers.portal-access', $supplier);
        $this->post($endpoint)->assertRedirect(route('login'));
        $employee = User::create([
            'name' => 'Empleado',
            'username' => 'empleado',
            'role' => 'employee',
            'password' => 'clave-prueba',
        ]);
        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])->get(route('suppliers.edit', $supplier))->assertForbidden();
        $this->post($endpoint)->assertForbidden();

        $other = Supplier::create(['name' => 'Otro proveedor']);
        $this->asSupplier($this->supplierUser($other), $other)
            ->post($endpoint)->assertRedirect(route('supplier.dashboard'));
        $this->assertNull($supplier->portalUser);
    }

    public function test_admin_can_disable_a_supplier_portal_and_invalidate_its_sessions(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Estado']);
        $user = $this->supplierUser($supplier);

        $this->asAdmin()
            ->patch(route('suppliers.portal-access.status', $supplier))
            ->assertRedirect(route('suppliers.edit', $supplier));

        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame(2, $user->fresh()->auth_version);

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'supplier-password',
        ])->assertSessionHasErrors('username');

        $this->asSupplier($user, $supplier)
            ->get(route('supplier.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_supplier_login_is_confined_to_its_own_portal(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Uno']);
        $user = $this->supplierUser($supplier);

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'supplier-password',
        ])
            ->assertRedirect(route('supplier.dashboard'))
            ->assertSessionHas('inventory_role', 'supplier')
            ->assertSessionHas('inventory_supplier_id', $supplier->id);

        $this->get(route('supplier.dashboard'))->assertOk();
        $this->get(route('purchases.index'))->assertRedirect(route('supplier.dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('supplier.dashboard'));
    }

    public function test_supplier_can_submit_multiple_lines_and_propose_a_new_product_without_changing_stock(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Entregas']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 5);

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'reference' => 'REM-2026-100',
                'notes' => 'Entrega de la mañana',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity_delivered' => 20,
                        'unit_cost' => 2400,
                    ],
                    [
                        'proposed_name' => 'Producto nuevo propuesto',
                        'proposed_sku' => 'NEW-WM-100',
                        'proposed_category' => 'Aseo',
                        'quantity_delivered' => 4,
                        'unit_cost' => 1100,
                    ],
                ],
            ])
            ->assertRedirect();

        $delivery = SupplierDelivery::query()->where('reference', 'REM-2026-100')->firstOrFail();
        $items = $delivery->items()->orderBy('id')->get();

        $this->assertSame('pending', $delivery->status);
        $this->assertCount(2, $items);
        $this->assertSame($product->id, $items[0]->product_id);
        $this->assertSame(20, $items[0]->quantity_delivered);
        $this->assertSame('pending', $items[0]->status);
        $this->assertNull($items[1]->product_id);
        $this->assertSame('pending', $items[1]->proposal_status);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('supplier_delivery_events', 2);
    }

    public function test_supplier_product_lookup_only_returns_its_products_and_shared_catalog_products(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Consulta Propia']);
        $otherSupplier = Supplier::create(['name' => 'Proveedor Consulta Ajena']);
        $user = $this->supplierUser($supplier);

        $ownProduct = $this->product($supplier);
        $otherProduct = $this->product($otherSupplier);
        $sharedProduct = Product::create([
            'sku' => 'SHARED-LOOKUP-001',
            'name' => 'Producto compartido del catálogo',
            'category' => 'General',
            'supplier_id' => null,
            'stock' => 0,
            'minimum_stock' => 1,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);

        $response = $this->asSupplier($user, $supplier)
            ->getJson(route('supplier.products.lookup', ['q' => 'Producto']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'id' => $ownProduct->id,
                'name' => $ownProduct->name,
                'sku' => $ownProduct->sku,
            ])
            ->assertJsonFragment([
                'id' => $sharedProduct->id,
                'name' => $sharedProduct->name,
                'sku' => $sharedProduct->sku,
            ]);

        $returnedProductIds = collect($response->json('data'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing(
            [$ownProduct->id, $sharedProduct->id],
            $returnedProductIds
        );
        $this->assertNotContains($otherProduct->id, $returnedProductIds);
    }

    public function test_supplier_cannot_submit_a_product_owned_by_another_supplier(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Sin Acceso Ajeno']);
        $otherSupplier = Supplier::create(['name' => 'Proveedor Dueño Producto']);
        $user = $this->supplierUser($supplier);
        $otherProduct = $this->product($otherSupplier);

        $this->from(route('supplier.deliveries.create'))
            ->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'items' => [[
                    'product_id' => $otherProduct->id,
                    'quantity_delivered' => 3,
                    'unit_cost' => 2400,
                ]],
            ])
            ->assertRedirect(route('supplier.deliveries.create'))
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('supplier_deliveries', 0);
        $this->assertSame(4, $otherProduct->fresh()->stock);
    }

    public function test_supplier_cannot_create_a_complement_for_another_suppliers_delivery_line(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Complemento Propio']);
        $otherSupplier = Supplier::create(['name' => 'Proveedor Complemento Ajeno']);
        $user = $this->supplierUser($supplier);
        $otherUser = $this->supplierUser($otherSupplier);
        $otherProduct = $this->product($otherSupplier);
        [, $otherItem] = $this->deliveryLine($otherSupplier, $otherUser, $otherProduct, 5);

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'items' => [[
                    'complements_item_id' => $otherItem->id,
                    'quantity_delivered' => 1,
                    'unit_cost' => 2400,
                ]],
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('supplier_deliveries', 1);
        $this->assertDatabaseMissing('supplier_delivery_items', [
            'complements_item_id' => $otherItem->id,
            'quantity_delivered' => 1,
        ]);
    }

    public function test_supplier_cannot_spoof_supplier_or_submitter_ids_when_creating_a_delivery(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Identidad Real']);
        $otherSupplier = Supplier::create(['name' => 'Proveedor Identidad Falsa']);
        $user = $this->supplierUser($supplier);
        $otherUser = $this->supplierUser($otherSupplier);
        $product = $this->product($supplier);

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'supplier_id' => $otherSupplier->id,
                'submitted_by_user_id' => $otherUser->id,
                'reference' => 'REM-IDENTIDAD-SEGURA',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity_delivered' => 2,
                    'unit_cost' => 2400,
                ]],
            ])
            ->assertRedirect();

        $delivery = SupplierDelivery::query()
            ->where('reference', 'REM-IDENTIDAD-SEGURA')
            ->firstOrFail();

        $this->assertSame($supplier->id, $delivery->supplier_id);
        $this->assertSame($user->id, $delivery->submitted_by_user_id);
    }

    public function test_employee_cannot_use_supplier_portal_and_supplier_cannot_read_another_supplier_delivery(): void
    {
        $firstSupplier = Supplier::create(['name' => 'Proveedor A']);
        $secondSupplier = Supplier::create(['name' => 'Proveedor B']);
        $employee = User::create([
            'name' => 'Empleado interno',
            'username' => 'employee.internal',
            'password' => 'employee-password',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $supplierUser = $this->supplierUser($firstSupplier);
        $otherDelivery = SupplierDelivery::create([
            'supplier_id' => $secondSupplier->id,
            'submitted_by_user_id' => $this->supplierUser($secondSupplier)->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])->get(route('supplier.dashboard'))->assertForbidden();

        $this->asSupplier($supplierUser, $firstSupplier)
            ->get(route('supplier.deliveries.show', $otherDelivery))
            ->assertNotFound();
    }

    public function test_admin_can_approve_part_of_a_delivery_and_close_the_missing_balance_with_a_reason(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Parcial']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 5);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 20);

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.approve', [$delivery, $item]), [
                'quantity' => 18,
                'notes' => 'Se recibieron 18 unidades en buen estado.',
            ])
            ->assertRedirect();

        $approved = $item->fresh();
        $this->assertSame(18, $approved->quantity_approved);
        $this->assertSame(2, $approved->quantityPending());
        $this->assertSame('partially_approved', $approved->status);
        $this->assertSame(23, $product->fresh()->stock);
        $this->assertSame('2400.00', (string) $product->fresh()->buy_price);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 18,
            'stock_before' => 5,
            'stock_after' => 23,
        ]);

        $costAudit = ProductAudit::query()
            ->where('product_id', $product->id)
            ->where('action', 'updated')
            ->firstOrFail();

        $this->assertSame([
            'buy_price' => ['old' => '2000.00', 'new' => '2400.00'],
        ], $costAudit->changes);
        $this->assertSame('admin', $costAudit->changed_by);

        $approvalEvent = SupplierDeliveryEvent::query()
            ->where('supplier_delivery_item_id', $item->id)
            ->where('action', 'quantity_approved')
            ->firstOrFail();

        $this->assertNull($approvalEvent->actor_user_id);
        $this->assertSame('admin', $approvalEvent->actor_name);
        $this->assertSame('admin', $approvalEvent->actor_role);
        $this->assertSame([
            'quantity_approved' => 0,
            'quantity_pending' => 20,
            'stock_before' => 5,
        ], $approvalEvent->before_data);
        $this->assertSame([
            'quantity_approved' => 18,
            'quantity_pending' => 2,
            'stock_after' => 23,
        ], $approvalEvent->after_data);

        $this->post(route('supplier-deliveries.items.close-missing', [$delivery, $item]), [
            'notes' => 'Las dos unidades restantes no fueron entregadas por el proveedor.',
        ])->assertRedirect();

        $closed = $item->fresh();
        $this->assertSame(2, $closed->quantity_closed_missing);
        $this->assertSame(0, $closed->quantityPending());
        $this->assertSame('closed', $closed->status);
        $this->assertSame(23, $product->fresh()->stock);
        $this->assertDatabaseHas('supplier_delivery_events', [
            'supplier_delivery_item_id' => $item->id,
            'action' => 'shortage_closed',
            'quantity' => 2,
            'notes' => 'Las dos unidades restantes no fueron entregadas por el proveedor.',
        ]);
    }

    public function test_supplier_delivery_approval_rolls_back_when_delivery_status_sync_fails(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Integridad Transaccional']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 4);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 10);

        // Simulate a failure in the derived delivery-status update. The stock,
        // movement, audit and event must roll back with the approval itself.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_supplier_delivery_status_update
            BEFORE UPDATE OF status ON supplier_deliveries
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Simulated delivery status update failure.');
            END;
        SQL);

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.approve', [$delivery, $item]), [
                'quantity' => 3,
                'notes' => 'Prueba de atomicidad de la aprobación.',
            ])
            ->assertServerError();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 4,
        ]);
        $this->assertSame('2000.00', (string) $product->fresh()->buy_price);
        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'quantity_approved' => 0,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('supplier_deliveries', [
            'id' => $delivery->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('product_audits', 0);
        $this->assertDatabaseCount('supplier_delivery_events', 1);
    }

    public function test_supplier_delivery_missing_quantity_closure_rolls_back_when_status_sync_fails(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Cierre Atómico']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 4);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 5);

        // The shortage closure and audit event must roll back if status sync fails.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_supplier_delivery_status_update
            BEFORE UPDATE OF status ON supplier_deliveries
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Simulated delivery status update failure.');
            END;
        SQL);

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.close-missing', [$delivery, $item]), [
                'notes' => 'Las unidades pendientes no fueron recibidas.',
            ])
            ->assertServerError();

        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'quantity_closed_missing' => 0,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('supplier_deliveries', [
            'id' => $delivery->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('supplier_delivery_events', 1);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_proposed_product_must_be_approved_before_its_delivered_units_can_increase_stock(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Propuestas']);
        $user = $this->supplierUser($supplier);
        $category = Category::create(['name' => 'Limpieza']);
        $delivery = SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $user->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
        $item = $delivery->items()->create([
            'proposed_name' => 'Detergente industrial',
            'proposed_sku' => 'DET-IND-01',
            'proposed_category' => 'Limpieza',
            'proposal_status' => 'pending',
            'quantity_delivered' => 7,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 3500,
            'status' => 'pending',
        ]);

        $this->asAdmin()
            ->from(route('supplier-deliveries.show', $delivery))
            ->post(route('supplier-deliveries.items.approve', [$delivery, $item]), ['quantity' => 7])
            ->assertRedirect(route('supplier-deliveries.show', $delivery))
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->post(route('supplier-deliveries.items.approve-product', [$delivery, $item]), [
            'sku' => 'DET-IND-01',
            'category_id' => $category->id,
            'minimum_stock' => 3,
            'sale_price' => 5200,
        ])->assertRedirect();

        $approvedProduct = Product::query()->where('sku', 'DET-IND-01')->firstOrFail();
        $this->assertSame(0, $approvedProduct->stock);
        $this->assertSame('approved', $item->fresh()->proposal_status);
        $this->assertSame($approvedProduct->id, $item->fresh()->product_id);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->post(route('supplier-deliveries.items.approve', [$delivery, $item]), [
            'quantity' => 7,
        ])->assertRedirect();

        $this->assertSame(7, $approvedProduct->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $approvedProduct->id,
            'type' => 'entry',
            'quantity' => 7,
            'stock_before' => 0,
            'stock_after' => 7,
        ]);
    }

    public function test_product_proposal_approval_rejects_a_line_that_changes_after_it_is_read(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Propuesta Concurrente']);
        $user = $this->supplierUser($supplier);
        $category = Category::create(['name' => 'Aseo']);
        $delivery = SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $user->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
        $item = $delivery->items()->create([
            'proposed_name' => 'Jabón industrial',
            'proposed_sku' => 'JAB-IND-01',
            'proposed_category' => 'Aseo',
            'proposal_status' => 'pending',
            'quantity_delivered' => 5,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2500,
            'status' => 'pending',
        ]);

        $reads = 0;
        $concurrentChangeApplied = false;

        SupplierDeliveryItem::retrieved(static function (SupplierDeliveryItem $retrieved) use (
            $item,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $item->id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            // The route binding is the first read; simulate another request
            // changing the line before the controller's transactional read.
            if ($reads === 2) {
                DB::table('supplier_delivery_items')
                    ->where('id', $item->id)
                    ->update(['status' => 'returned']);

                $concurrentChangeApplied = true;
            }
        });

        $this->asAdmin()
            ->from(route('supplier-deliveries.show', $delivery))
            ->post(route('supplier-deliveries.items.approve-product', [$delivery, $item]), [
                'sku' => 'JAB-IND-01',
                'category_id' => $category->id,
                'minimum_stock' => 2,
                'sale_price' => 3800,
            ])
            ->assertRedirect(route('supplier-deliveries.show', $delivery))
            ->assertSessionHasErrors('proposal');

        $this->assertTrue($concurrentChangeApplied);
        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'product_id' => null,
            'proposal_status' => 'pending',
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_audits', 0);
        $this->assertDatabaseCount('supplier_delivery_events', 0);
    }

    public function test_quantity_approval_rejects_a_line_returned_after_it_is_read(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Aprobación Concurrente']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 0);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 6);

        $reads = 0;
        $concurrentChangeApplied = false;

        SupplierDeliveryItem::retrieved(static function (SupplierDeliveryItem $retrieved) use (
            $item,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $item->id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            if ($reads === 2) {
                DB::table('supplier_delivery_items')
                    ->where('id', $item->id)
                    ->update(['status' => 'returned']);

                $concurrentChangeApplied = true;
            }
        });

        $this->asAdmin()
            ->from(route('supplier-deliveries.show', $delivery))
            ->post(route('supplier-deliveries.items.approve', [$delivery, $item]), [
                'quantity' => 4,
            ])
            ->assertRedirect(route('supplier-deliveries.show', $delivery))
            ->assertSessionHasErrors('quantity');

        $this->assertTrue($concurrentChangeApplied);
        $this->assertSame(0, $product->fresh()->stock);
        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'quantity_approved' => 0,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('supplier_delivery_events', 1);
    }

    public function test_admin_can_return_a_line_for_correction_and_supplier_can_resubmit_only_that_line(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Correcciones']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 3);

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.return', [$delivery, $item]), [
                'notes' => 'La referencia del empaque no coincide; verifica la información.',
            ])
            ->assertRedirect();

        $this->assertSame('returned', $item->fresh()->status);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.items.resubmit', [$delivery, $item]), [
                'product_id' => $product->id,
                'quantity_delivered' => 4,
                'unit_cost' => 2100,
            ])
            ->assertRedirect(route('supplier.deliveries.show', $delivery));

        $this->assertSame('pending', $item->fresh()->status);
        $this->assertSame(4, $item->fresh()->quantity_delivered);
        $this->assertSame('not_applicable', $item->fresh()->proposal_status);
        $this->assertDatabaseHas('supplier_delivery_events', [
            'supplier_delivery_item_id' => $item->id,
            'action' => 'returned_for_correction',
        ]);
        $this->assertDatabaseHas('supplier_delivery_events', [
            'supplier_delivery_item_id' => $item->id,
            'action' => 'resubmitted',
        ]);
    }

    public function test_supplier_delivery_return_rolls_back_when_delivery_status_sync_fails(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Devolución Atómica']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 4);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 5);

        // The return event and line update must roll back if derived status sync fails.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_supplier_delivery_status_update
            BEFORE UPDATE OF status ON supplier_deliveries
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Simulated delivery status update failure.');
            END;
        SQL);

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.return', [$delivery, $item]), [
                'notes' => 'La referencia necesita corrección.',
            ])
            ->assertServerError();

        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'status' => 'pending',
            'return_notes' => null,
            'quantity_approved' => 0,
        ]);
        $this->assertDatabaseHas('supplier_deliveries', [
            'id' => $delivery->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('supplier_delivery_events', 1);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_supplier_delivery_form_only_lists_shortages_with_units_still_to_deliver(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Formulario Faltantes']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 0);
        [$originalDelivery, $originalItem] = $this->deliveryLine($supplier, $user, $product, 10);

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.approve', [$originalDelivery, $originalItem]), [
                'quantity' => 8,
            ])
            ->assertRedirect();

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'reference' => 'REM-COMP-FORM',
                'items' => [
                    [
                        'complements_item_id' => $originalItem->id,
                        'quantity_delivered' => 2,
                        'unit_cost' => 2400,
                    ],
                ],
            ])
            ->assertRedirect();

        $complementItem = SupplierDelivery::query()
            ->where('reference', 'REM-COMP-FORM')
            ->firstOrFail()
            ->items()
            ->firstOrFail();

        $response = $this->asSupplier($user, $supplier)
            ->get(route('supplier.deliveries.create'))
            ->assertOk();

        $response->assertSee('value="'.$complementItem->id.'"', false);
        $response->assertDontSee('value="'.$originalItem->id.'"', false);
        $response->assertSee('faltan 2');

        $pendingItems = $response->viewData('pendingItems');
        $this->assertCount(1, $pendingItems);
        $this->assertArrayHasKey('active_complementary_units', $pendingItems->first()->getAttributes());

        // The preloaded aggregate must make the displayed shortage available
        // without issuing another query for the complementary items relation.
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->assertSame(2, $pendingItems->first()->quantityToDeliver());
        $this->assertSame([], $queries);
    }

    public function test_complementary_delivery_reserves_shortage_and_cannot_be_approved_twice(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Complementos']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 0);
        [$originalDelivery, $originalItem] = $this->deliveryLine($supplier, $user, $product, 20);

        $this->asAdmin()->post(route('supplier-deliveries.items.approve', [$originalDelivery, $originalItem]), [
            'quantity' => 18,
        ])->assertRedirect();

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'reference' => 'REM-COMP-01',
                'items' => [
                    [
                        'complements_item_id' => $originalItem->id,
                        'quantity_delivered' => 2,
                        'unit_cost' => 2400,
                    ],
                ],
            ])
            ->assertRedirect();

        $complementDelivery = SupplierDelivery::query()->where('reference', 'REM-COMP-01')->firstOrFail();
        $complementItem = $complementDelivery->items()->firstOrFail();

        $this->assertSame($originalItem->id, $complementItem->complements_item_id);
        $this->assertSame(0, $originalItem->fresh()->quantityPending());
        $this->assertSame(0, $originalItem->fresh()->quantityToDeliver());

        $this->asAdmin()
            ->from(route('supplier-deliveries.show', $originalDelivery))
            ->post(route('supplier-deliveries.items.approve', [$originalDelivery, $originalItem]), [
                'quantity' => 2,
            ])
            ->assertRedirect(route('supplier-deliveries.show', $originalDelivery))
            ->assertSessionHasErrors('quantity');

        $this->post(route('supplier-deliveries.items.approve', [$complementDelivery, $complementItem]), [
            'quantity' => 2,
        ])->assertRedirect();

        $this->assertSame(20, $product->fresh()->stock);
        $this->assertSame('approved', $originalItem->fresh()->status);
        $this->assertSame('approved', $complementItem->fresh()->status);
        $this->assertSame('approved', $originalDelivery->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_complementary_status_sync_batches_parent_reads_and_updates_both_delivery_headers(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Estado Agrupado']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 0);

        $parentDelivery = SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $user->id,
            'reference' => 'REM-PADRES-AGRUPADOS',
            'status' => 'partially_approved',
            'submitted_at' => now(),
        ]);

        $parentItems = collect(range(1, 10))->map(
            fn (int $index) => $parentDelivery->items()->create([
                'product_id' => $product->id,
                'proposal_status' => 'not_applicable',
                'quantity_delivered' => 2,
                'quantity_approved' => 1,
                'quantity_closed_missing' => 0,
                'unit_cost' => 2400,
                'status' => 'partially_approved',
            ])
        );

        $complementDelivery = SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $user->id,
            'reference' => 'REM-COMPLEMENTOS-AGRUPADOS',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $complementItems = $parentItems->map(
            fn (SupplierDeliveryItem $parent) => $complementDelivery->items()->create([
                'product_id' => $product->id,
                'complements_item_id' => $parent->id,
                'proposal_status' => 'not_applicable',
                'quantity_delivered' => 1,
                'quantity_approved' => 0,
                'quantity_closed_missing' => 0,
                'unit_cost' => 2400,
                'status' => 'pending',
            ])
        );

        $supplierDeliveryReads = [];
        DB::listen(static function ($query) use (&$supplierDeliveryReads): void {
            $sql = strtolower(ltrim($query->sql));

            if (str_starts_with($sql, 'select') && str_contains($sql, 'supplier_delivery_items')) {
                $supplierDeliveryReads[] = $query->sql;
            }
        });

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.approve', [$complementDelivery, $complementItems->first()]), [
                'quantity' => 1,
            ])
            ->assertRedirect();

        $this->assertLessThanOrEqual(
            8,
            count($supplierDeliveryReads),
            'La sincronización debe consultar en lote las líneas principales y los estados de ambas entregas.'
        );

        $this->assertSame('approved', $parentItems->first()->fresh()->status);
        $this->assertSame('partially_approved', $parentItems->last()->fresh()->status);
        $this->assertSame('partially_approved', $parentDelivery->fresh()->status);
        $this->assertSame('partially_approved', $complementDelivery->fresh()->status);
        $this->assertSame(1, $complementItems->first()->fresh()->quantity_approved);
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_returned_complementary_delivery_releases_the_shortage_for_resubmission(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Reenvio Complementario']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 0);
        [$originalDelivery, $originalItem] = $this->deliveryLine($supplier, $user, $product, 10);

        $this->asAdmin()->post(route('supplier-deliveries.items.approve', [$originalDelivery, $originalItem]), [
            'quantity' => 8,
        ])->assertRedirect();

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'reference' => 'REM-COMP-RETURN',
                'items' => [
                    [
                        'complements_item_id' => $originalItem->id,
                        'quantity_delivered' => 2,
                        'unit_cost' => 2400,
                    ],
                ],
            ])
            ->assertRedirect();

        $complementDelivery = SupplierDelivery::query()->where('reference', 'REM-COMP-RETURN')->firstOrFail();
        $complementItem = $complementDelivery->items()->firstOrFail();

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.return', [$complementDelivery, $complementItem]), [
                'notes' => 'La cantidad física reportada requiere confirmación.',
            ])
            ->assertRedirect();

        $this->assertSame('returned', $complementItem->fresh()->status);
        $this->assertSame(2, $originalItem->fresh()->quantityToDeliver());

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.items.resubmit', [$complementDelivery, $complementItem]), [
                'product_id' => $product->id,
                'quantity_delivered' => 2,
                'unit_cost' => 2400,
            ])
            ->assertRedirect(route('supplier.deliveries.show', $complementDelivery));

        $this->assertSame('pending', $complementItem->fresh()->status);
        $this->assertSame(0, $originalItem->fresh()->quantityToDeliver());
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_supplier_cannot_complement_more_units_than_the_original_shortage(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Sin Exceso']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier, stock: 0);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 10);

        $this->asAdmin()->post(route('supplier-deliveries.items.approve', [$delivery, $item]), [
            'quantity' => 8,
        ])->assertRedirect();

        $this->asSupplier($user, $supplier)
            ->post(route('supplier.deliveries.store'), [
                'items' => [
                    [
                        'complements_item_id' => $item->id,
                        'quantity_delivered' => 3,
                        'unit_cost' => 1900,
                    ],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('supplier_deliveries', 1);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_product_linked_to_supplier_delivery_cannot_be_deleted(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Producto Protegido']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier);
        [$delivery] = $this->deliveryLine($supplier, $user, $product, 3);

        $this->from(route('dashboard'))
            ->withSession(['admin_authenticated' => true])
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('supplier_delivery_items', [
            'supplier_delivery_id' => $delivery->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_supplier_delivery_events_cannot_be_edited_or_deleted(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Auditoría']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier);
        [$delivery] = $this->deliveryLine($supplier, $user, $product, 2);
        $event = SupplierDeliveryEvent::query()->where('supplier_delivery_id', $delivery->id)->firstOrFail();

        try {
            DB::table('supplier_delivery_events')->where('id', $event->id)->update(['notes' => 'Intento de modificación']);
            $this->fail('El historial de eventos debe ser inalterable.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('no se puede modificar', $exception->getMessage());
        }

        try {
            DB::table('supplier_delivery_events')->where('id', $event->id)->delete();
            $this->fail('El historial de eventos no debe poder eliminarse.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('no se puede eliminar', $exception->getMessage());
        }
    }

    public function test_return_is_rejected_when_supplier_line_changes_after_it_is_read(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Devolución Concurrente']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 6);

        $reads = 0;
        $concurrentChangeApplied = false;

        SupplierDeliveryItem::retrieved(static function (SupplierDeliveryItem $retrieved) use (
            $item,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $item->id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            if ($reads === 2) {
                DB::table('supplier_delivery_items')
                    ->where('id', $item->id)
                    ->update(['quantity_delivered' => 9]);

                $concurrentChangeApplied = true;
            }
        });

        $this->asAdmin()
            ->from(route('supplier-deliveries.show', $delivery))
            ->post(route('supplier-deliveries.items.return', [$delivery, $item]), [
                'notes' => 'La referencia necesita corrección.',
            ])
            ->assertRedirect(route('supplier-deliveries.show', $delivery))
            ->assertSessionHasErrors('item');

        $this->assertTrue($concurrentChangeApplied);
        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'quantity_delivered' => 6,
            'quantity_approved' => 0,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('supplier_delivery_events', 1);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_closing_missing_units_is_rejected_when_supplier_line_changes_after_it_is_read(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Cierre Concurrente']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 6);

        $reads = 0;
        $concurrentChangeApplied = false;

        SupplierDeliveryItem::retrieved(static function (SupplierDeliveryItem $retrieved) use (
            $item,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $item->id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            if ($reads === 2) {
                DB::table('supplier_delivery_items')
                    ->where('id', $item->id)
                    ->update(['quantity_delivered' => 9]);

                $concurrentChangeApplied = true;
            }
        });

        $this->asAdmin()
            ->from(route('supplier-deliveries.show', $delivery))
            ->post(route('supplier-deliveries.items.close-missing', [$delivery, $item]), [
                'notes' => 'Las unidades pendientes no fueron recibidas.',
            ])
            ->assertRedirect(route('supplier-deliveries.show', $delivery))
            ->assertSessionHasErrors('item');

        $this->assertTrue($concurrentChangeApplied);
        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'quantity_delivered' => 6,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('supplier_delivery_events', 1);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_supplier_resubmit_is_rejected_when_the_line_changes_after_it_is_read(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Reenvío Concurrente']);
        $user = $this->supplierUser($supplier);
        $product = $this->product($supplier);
        [$delivery, $item] = $this->deliveryLine($supplier, $user, $product, 6);

        $this->asAdmin()
            ->post(route('supplier-deliveries.items.return', [$delivery, $item]), [
                'notes' => 'La cantidad reportada requiere verificación.',
            ])
            ->assertRedirect();

        $reads = 0;
        $concurrentChangeApplied = false;

        SupplierDeliveryItem::retrieved(static function (SupplierDeliveryItem $retrieved) use (
            $item,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $item->id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            if ($reads === 2) {
                DB::table('supplier_delivery_items')
                    ->where('id', $item->id)
                    ->update([
                        'status' => 'pending',
                        'quantity_delivered' => 8,
                    ]);

                $concurrentChangeApplied = true;
            }
        });

        $this->asSupplier($user, $supplier)
            ->from(route('supplier.deliveries.show', $delivery))
            ->post(route('supplier.deliveries.items.resubmit', [$delivery, $item]), [
                'product_id' => $product->id,
                'quantity_delivered' => 7,
                'unit_cost' => 2100,
            ])
            ->assertRedirect(route('supplier.deliveries.show', $delivery))
            ->assertSessionHasErrors('item');

        $this->assertTrue($concurrentChangeApplied);
        $this->assertDatabaseHas('supplier_delivery_items', [
            'id' => $item->id,
            'status' => 'returned',
            'quantity_delivered' => 6,
            'quantity_approved' => 0,
        ]);
        $this->assertDatabaseCount('supplier_delivery_events', 2);
        $this->assertDatabaseMissing('supplier_delivery_events', [
            'supplier_delivery_item_id' => $item->id,
            'action' => 'resubmitted',
        ]);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function supplierUser(Supplier $supplier): User
    {
        return User::create([
            'name' => 'Usuario '.$supplier->name,
            'username' => 'supplier.'.strtolower(str_replace(' ', '.', $supplier->name)).'.'.uniqid(),
            'password' => Hash::make('supplier-password'),
            'role' => 'supplier',
            'supplier_id' => $supplier->id,
            'is_active' => true,
        ]);
    }

    private function asSupplier(User $user, Supplier $supplier): self
    {
        return $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'supplier',
            'inventory_username' => $user->username,
            'inventory_user_id' => $user->id,
            'inventory_auth_version' => $user->auth_version,
            'inventory_supplier_id' => $supplier->id,
        ]);
    }

    private function asAdmin(): self
    {
        return $this->withSession([
            'admin_authenticated' => true,
            'inventory_role' => 'admin',
            'inventory_username' => 'admin',
            'inventory_user_id' => null,
            'inventory_supplier_id' => null,
        ]);
    }

    private function product(Supplier $supplier, int $stock = 4): Product
    {
        return Product::create([
            'sku' => 'SUP-TEST-'.uniqid(),
            'name' => 'Producto de proveedor',
            'category' => 'General',
            'supplier_id' => $supplier->id,
            'stock' => $stock,
            'minimum_stock' => 2,
            'buy_price' => 2000,
            'sale_price' => 3000,
        ]);
    }

    private function deliveryLine(
        Supplier $supplier,
        User $user,
        Product $product,
        int $quantity
    ): array {
        $delivery = SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $user->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $item = $delivery->items()->create([
            'product_id' => $product->id,
            'proposal_status' => 'not_applicable',
            'quantity_delivered' => $quantity,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 2400,
            'status' => 'pending',
        ]);

        SupplierDeliveryEvent::create([
            'supplier_delivery_id' => $delivery->id,
            'supplier_delivery_item_id' => $item->id,
            'actor_user_id' => $user->id,
            'actor_name' => $user->username,
            'actor_role' => 'supplier',
            'action' => 'submitted',
            'quantity' => $quantity,
            'notes' => 'Entrega registrada por el proveedor.',
            'after_data' => [
                'quantity_delivered' => $quantity,
                'status' => 'pending',
            ],
            'created_at' => now(),
        ]);

        return [$delivery, $item];
    }
}
