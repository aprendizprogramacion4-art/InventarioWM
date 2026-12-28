<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierDelivery;
use App\Models\SupplierDeliveryEvent;
use App\Models\SupplierDeliveryItem;
use App\Models\User;
use App\Services\SupplierDeliveryPendingSummary;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupplierDeliveryAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_supplier_delivery_reporting_indexes_cover_date_and_supplier_queries(): void
    {
        $eventIndexes = collect(DB::select("PRAGMA index_list('supplier_delivery_events')"))
            ->pluck('name')
            ->all();
        $deliveryIndexes = collect(DB::select("PRAGMA index_list('supplier_deliveries')"))
            ->pluck('name')
            ->all();

        $this->assertContains('supplier_delivery_events_created_at_index', $eventIndexes);
        $this->assertContains('supplier_delivery_events_action_created_at_index', $eventIndexes);
        $this->assertContains('supplier_deliveries_submitted_at_index', $deliveryIndexes);
        $this->assertContains('supplier_deliveries_supplier_submitted_at_index', $deliveryIndexes);

        $actionIndexColumns = collect(DB::select(
            "PRAGMA index_info('supplier_delivery_events_action_created_at_index')"
        ))->pluck('name')->all();

        $supplierIndexColumns = collect(DB::select(
            "PRAGMA index_info('supplier_deliveries_supplier_submitted_at_index')"
        ))->pluck('name')->all();

        $this->assertSame(['action', 'created_at'], $actionIndexColumns);
        $this->assertSame(['supplier_id', 'submitted_at'], $supplierIndexColumns);
    }

    public function test_reports_supplier_delivery_activity_for_the_selected_period_and_open_work_as_a_current_snapshot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00'));

        $supplier = Supplier::create(['name' => 'Proveedor Analítica']);
        $supplierUser = $this->supplierUser($supplier);
        $product = $this->createProduct($supplier);

        $approvedDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'approved',
            'REM-ANALYTICS-01',
            '2026-12-02 09:00:00'
        );
        $approvedItem = $this->createItem($approvedDelivery, $product, [
            'quantity_delivered' => 10,
            'quantity_approved' => 6,
            'quantity_closed_missing' => 2,
            'status' => 'closed',
        ]);

        $this->recordEvent($approvedDelivery, $approvedItem, $supplierUser, 'submitted', 10, '2026-12-02 09:00:00');
        $this->recordEvent($approvedDelivery, $approvedItem, $supplierUser, 'quantity_approved', 6, '2026-12-03 10:00:00');
        $this->recordEvent($approvedDelivery, $approvedItem, $supplierUser, 'shortage_closed', 2, '2026-12-04 11:00:00');
        $this->recordEvent($approvedDelivery, $approvedItem, $supplierUser, 'product_proposal_approved', null, '2026-12-04 12:00:00');

        $returnedDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'returned',
            'REM-ANALYTICS-02',
            '2026-12-03 09:00:00'
        );
        $returnedItem = $this->createItem($returnedDelivery, $product, [
            'quantity_delivered' => 4,
            'status' => 'returned',
        ]);
        $this->recordEvent($returnedDelivery, $returnedItem, $supplierUser, 'submitted', 4, '2026-12-03 09:00:00');
        $this->recordEvent($returnedDelivery, $returnedItem, $supplierUser, 'returned_for_correction', null, '2026-12-04 13:00:00');

        // These two deliveries were submitted after the selected period. Their
        // open work must remain visible in the current snapshot regardless of
        // the date filters above.
        $proposalDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'pending',
            'REM-ANALYTICS-03',
            '2026-12-06 09:00:00'
        );
        $this->createItem($proposalDelivery, null, [
            'proposed_name' => 'Producto por aprobar',
            'proposed_category' => 'General',
            'proposal_status' => 'pending',
            'quantity_delivered' => 3,
        ]);

        $partialDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'partially_approved',
            'REM-ANALYTICS-04',
            '2026-12-06 10:00:00'
        );
        $this->createItem($partialDelivery, $product, [
            'quantity_delivered' => 5,
            'quantity_approved' => 2,
            'status' => 'partially_approved',
        ]);

        $response = $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->get(route('reports.index', [
                'from' => '2026-12-01',
                'to' => '2026-12-05',
            ]))
            ->assertOk()
            ->assertSee('Seguimiento de entregas')
            ->assertSee('Unidades aprobadas por proveedor')
            ->assertSee('REM-ANALYTICS-03')
            ->assertSee('REM-ANALYTICS-04')
            ->assertSee('Proveedor Analítica');

        $response->assertViewHas('supplierDeliveriesSubmitted', 2);
        $response->assertViewHas('supplierLinesSubmitted', 2);
        $response->assertViewHas('supplierApprovalDecisions', 1);
        $response->assertViewHas('supplierApprovedUnits', 6);
        $response->assertViewHas('supplierReturnedLines', 1);
        $response->assertViewHas('supplierClosedMissingUnits', 2);
        $response->assertViewHas('supplierApprovedProductProposals', 1);

        $response->assertViewHas('pendingSupplierDeliveryCount', 2);
        $response->assertViewHas('pendingSupplierLineCount', 2);
        $response->assertViewHas('pendingSupplierProposalCount', 1);
        $response->assertViewHas('supplierUnitsAwaitingApproval', 3);
        $response->assertViewHas('returnedSupplierLineCount', 1);

        $response->assertViewHas('supplierDeliveryPerformance', function ($suppliers) use ($supplier): bool {
            return $suppliers->count() === 1
                && (int) $suppliers->first()->supplier_id === $supplier->id
                && (int) $suppliers->first()->approval_decisions === 1
                && (int) $suppliers->first()->approved_units === 6;
        });

        $response->assertViewHas('pendingSupplierDeliveries', function ($deliveries): bool {
            return $deliveries->count() === 3
                && $deliveries->contains('reference', 'REM-ANALYTICS-03')
                && $deliveries->contains('reference', 'REM-ANALYTICS-04')
                && $deliveries->contains('reference', 'REM-ANALYTICS-02');
        });
    }

    public function test_dashboard_and_reports_share_the_same_pending_supplier_units_aggregate(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Unidades Pendientes']);
        $supplierUser = $this->supplierUser($supplier);
        $product = $this->createProduct($supplier);

        $originalDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'partially_approved',
            'REM-PENDING-ORIGINAL',
            now()->subDay()->toDateTimeString()
        );
        $originalItem = $this->createItem($originalDelivery, $product, [
            'quantity_delivered' => 10,
            'quantity_approved' => 3,
            'status' => 'partially_approved',
        ]);

        $activeComplementDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'pending',
            'REM-PENDING-COMPLEMENT',
            now()->toDateTimeString()
        );
        $this->createItem($activeComplementDelivery, $product, [
            'complements_item_id' => $originalItem->id,
            'quantity_delivered' => 2,
            'status' => 'pending',
        ]);

        $returnedComplementDelivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'returned',
            'REM-PENDING-RETURNED',
            now()->toDateTimeString()
        );
        $this->createItem($returnedComplementDelivery, $product, [
            'complements_item_id' => $originalItem->id,
            'quantity_delivered' => 1,
            'status' => 'returned',
        ]);

        // Pending metrics and returned-line totals are served by one aggregate statement.
        $summaryQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$summaryQueries): void {
            if (str_contains($query->sql, 'supplier_delivery_items')) {
                $summaryQueries[] = $query->sql;
            }
        });

        $summary = app(SupplierDeliveryPendingSummary::class)->build();

        $this->assertCount(1, $summaryQueries);
        $this->assertSame(2, (int) $summary->pending_delivery_count);
        $this->assertSame(2, (int) $summary->pending_line_count);
        $this->assertSame(7, (int) $summary->units_awaiting_approval);
        $this->assertSame(1, (int) $summary->returned_line_count);

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('supplierReviewSummary', function ($summary): bool {
                return (int) $summary->pending_delivery_count === 2
                    && (int) $summary->pending_line_count === 2
                    && (int) $summary->pending_proposal_count === 0
                    && (int) $summary->units_awaiting_approval === 7
                    && (int) $summary->returned_line_count === 1;
            });

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('initialAlerts', fn ($alerts): bool => $alerts[0]['key'] === 'deliveries'
                && $alerts[0]['detail'] === 'Pendientes de aprobación: 2')
            ->assertViewHas('pendingSupplierDeliveryCount', 2)
            ->assertViewHas('pendingSupplierLineCount', 2)
            ->assertViewHas('pendingSupplierProposalCount', 0)
            ->assertViewHas('supplierUnitsAwaitingApproval', 7)
            ->assertViewHas('returnedSupplierLineCount', 1);
    }

    public function test_admin_dashboard_highlights_supplier_deliveries_requiring_attention(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Dashboard']);
        $supplierUser = $this->supplierUser($supplier);
        $product = $this->createProduct($supplier);

        $delivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'pending',
            'REM-DASHBOARD-01',
            now()->toDateTimeString()
        );
        $this->createItem($delivery, $product, [
            'quantity_delivered' => 8,
            'quantity_approved' => 3,
            'status' => 'partially_approved',
        ]);

        $response = $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Entregas de proveedores')
            ->assertSee('Entregas recientes que requieren atención')
            ->assertSee('Proveedor Dashboard')
            ->assertSee('REM-DASHBOARD-01');

        $response->assertViewHas('canReviewSupplierDeliveries', true);
        $alerts = $this->getJson(route('workspace.alerts'))->assertOk()
            ->assertJsonPath('alerts.0.key', 'deliveries')
            ->assertJsonPath('alerts.0.detail', 'Pendientes de aprobación: 1')
            ->json('alerts');
        $response->assertViewHas('initialAlerts', $alerts);
        $response->assertViewHas('supplierReviewSummary', function ($summary): bool {
            return (int) $summary->pending_delivery_count === 1
                && (int) $summary->pending_line_count === 1
                && (int) $summary->pending_proposal_count === 0
                && (int) $summary->units_awaiting_approval === 5
                && (int) $summary->returned_line_count === 0;
        });
    }

    public function test_employee_reports_do_not_expose_supplier_delivery_analytics(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Privado Reporte']);
        $supplierUser = $this->supplierUser($supplier);
        $product = $this->createProduct($supplier);
        $delivery = $this->createDelivery(
            $supplier,
            $supplierUser,
            'pending',
            'REM-PRIVATE-REPORT-01',
            now()->toDateTimeString()
        );
        $this->createItem($delivery, $product, ['quantity_delivered' => 5]);

        $employee = User::create([
            'name' => 'Empleado Reportes',
            'username' => 'employee.reports',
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
        ])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('initialAlerts', [])
            ->assertDontSee('Seguimiento de entregas')
            ->assertDontSee('REM-PRIVATE-REPORT-01')
            ->assertViewHas('canReviewSupplierDeliveries', false);
    }

    public function test_employee_dashboard_does_not_expose_supplier_review_queue(): void
    {
        $supplier = Supplier::create(['name' => 'Proveedor Privado Dashboard']);
        $supplierUser = $this->supplierUser($supplier);
        $product = $this->createProduct($supplier);
        $delivery = $this->createDelivery($supplier, $supplierUser, 'pending', 'REM-PRIVATE-01', now()->toDateTimeString());
        $this->createItem($delivery, $product, ['quantity_delivered' => 5]);

        $employee = User::create([
            'name' => 'Empleado Inventario',
            'username' => 'employee.dashboard',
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
        ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('initialAlerts', [])
            ->assertViewHas('categories', fn ($categories) => $categories->isEmpty())
            ->assertViewHas('suppliers', fn ($suppliers) => $suppliers->isEmpty())
            ->assertSee('Proveedor Privado Dashboard')
            ->assertDontSee('Entregas de proveedores')
            ->assertDontSee('REM-PRIVATE-01');
        $this->getJson(route('workspace.alerts'))->assertExactJson(['alerts' => []]);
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

    private function createProduct(Supplier $supplier): Product
    {
        return Product::create([
            'sku' => 'WM-ANALYTICS-'.uniqid(),
            'name' => 'Producto de analítica',
            'category' => 'General',
            'supplier_id' => $supplier->id,
            'stock' => 8,
            'minimum_stock' => 2,
            'buy_price' => 1200,
            'sale_price' => 1800,
        ]);
    }

    private function createDelivery(
        Supplier $supplier,
        User $supplierUser,
        string $status,
        string $reference,
        string $submittedAt
    ): SupplierDelivery {
        return SupplierDelivery::create([
            'supplier_id' => $supplier->id,
            'submitted_by_user_id' => $supplierUser->id,
            'reference' => $reference,
            'status' => $status,
            'notes' => null,
            'submitted_at' => $submittedAt,
        ]);
    }

    private function createItem(
        SupplierDelivery $delivery,
        ?Product $product,
        array $overrides = []
    ): SupplierDeliveryItem {
        return $delivery->items()->create(array_merge([
            'product_id' => $product?->id,
            'proposal_status' => $product ? 'not_applicable' : 'pending',
            'quantity_delivered' => 1,
            'quantity_approved' => 0,
            'quantity_closed_missing' => 0,
            'unit_cost' => 1200,
            'status' => 'pending',
        ], $overrides));
    }

    private function recordEvent(
        SupplierDelivery $delivery,
        SupplierDeliveryItem $item,
        User $actor,
        string $action,
        ?int $quantity,
        string $createdAt
    ): void {
        SupplierDeliveryEvent::create([
            'supplier_delivery_id' => $delivery->id,
            'supplier_delivery_item_id' => $item->id,
            'actor_user_id' => $actor->id,
            'actor_name' => $actor->username,
            'actor_role' => 'supplier',
            'action' => $action,
            'quantity' => $quantity,
            'notes' => $action,
            'created_at' => $createdAt,
        ]);
    }
}
