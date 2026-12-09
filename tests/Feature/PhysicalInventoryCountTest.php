<?php

namespace Tests\Feature;

use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class PhysicalInventoryCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_count_review_indexes_cover_status_history_and_pending_product_lookup(): void
    {
        $indexes = collect(DB::select("PRAGMA index_list('inventory_counts')"))
            ->pluck('name')
            ->all();

        $this->assertContains('inventory_counts_status_created_at_index', $indexes);
        $this->assertContains('inventory_counts_product_status_index', $indexes);
        $this->assertNotContains('inventory_counts_status_index', $indexes);

        $statusColumns = collect(DB::select(
            "PRAGMA index_info('inventory_counts_status_created_at_index')"
        ))->pluck('name')->all();

        $productStatusColumns = collect(DB::select(
            "PRAGMA index_info('inventory_counts_product_status_index')"
        ))->pluck('name')->all();

        $this->assertSame(['status', 'created_at'], $statusColumns);
        $this->assertSame(['product_id', 'status'], $productStatusColumns);
    }

    public function test_count_above_system_stock_waits_for_admin_approval_before_creating_entry(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 14,
                'notes' => 'Conteo de estantería',
            ])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHas('status');

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'product_name' => $product->name,
            'stock_before' => 10,
            'stock_counted' => 14,
            'difference' => 4,
            'counted_by' => 'admin',
            'notes' => 'Conteo de estantería',
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);

        $count = InventoryCount::firstOrFail();

        $this->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count), ['review_notes' => 'Verificado'])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHas('status');

        $this->assertSame(14, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 4,
            'stock_before' => 10,
            'stock_after' => 14,
            'notes' => 'Ajuste por conteo físico #'.$count->id.': Conteo de estantería',
            'created_by' => 'admin',
        ]);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'approved',
            'reviewed_by' => 'admin',
            'review_notes' => 'Verificado',
            'stock_before_adjustment' => 10,
            'stock_after_adjustment' => 14,
        ]);
    }

    public function test_count_below_system_stock_waits_for_approval_before_creating_exit(): void
    {
        $product = $this->createProduct(stock: 15);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 12,
                'notes' => 'Faltante encontrado durante el conteo',
            ])
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(15, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);

        $count = InventoryCount::firstOrFail();

        $this->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count))
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(12, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'exit',
            'quantity' => 3,
            'stock_before' => 15,
            'stock_after' => 12,
            'created_by' => 'admin',
        ]);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'approved',
            'difference' => -3,
        ]);
    }

    public function test_count_without_difference_requires_approval_but_creates_no_movement(): void
    {
        $product = $this->createProduct(stock: 8);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 8,
                'notes' => 'Verificación sin novedades',
            ])
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'stock_before' => 8,
            'stock_counted' => 8,
            'difference' => 0,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);

        $count = InventoryCount::firstOrFail();

        $this->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count))
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHas('status', 'Conteo de Producto de prueba aprobado. Las existencias ya coincidían y no se creó un movimiento.');

        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'approved',
            'stock_before_adjustment' => 8,
            'stock_after_adjustment' => 8,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_employee_can_record_a_count_but_cannot_approve_it(): void
    {
        $employee = User::create([
            'name' => 'Empleado de conteo',
            'username' => 'employee.count',
            'password' => Hash::make('clave-segura-123'),
            'role' => 'employee',
            'is_active' => true,
        ]);
        $product = $this->createProduct(stock: 4);

        $this->withSession($this->employeeSession($employee))
            ->get(route('stock-count.index'))
            ->assertOk()
            ->assertSee('Conteo físico');

        $this->withSession($this->employeeSession($employee))
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 6,
            ])
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'counted_by' => 'employee.count',
            'difference' => 2,
            'status' => 'pending',
        ]);
        $count = InventoryCount::firstOrFail();

        $this->withSession($this->employeeSession($employee))
            ->post(route('stock-count.approve', $count))
            ->assertForbidden();

        $this->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count))
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'reviewed_by' => 'admin',
            'status' => 'approved',
        ]);
    }

    public function test_rejected_count_keeps_stock_unchanged_and_requires_a_reason(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 7,
            ])
            ->assertRedirect(route('stock-count.index'));

        $count = InventoryCount::firstOrFail();

        $this->withSession($this->adminSession())
            ->post(route('stock-count.reject', $count), ['review_notes' => 'No'])
            ->assertSessionHasErrors('review_notes');

        $this->withSession($this->adminSession())
            ->post(route('stock-count.reject', $count), [
                'review_notes' => 'Repetir conteo con supervisión',
            ])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHas('status');

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'rejected',
            'reviewed_by' => 'admin',
            'review_notes' => 'Repetir conteo con supervisión',
        ]);
    }

    public function test_rejection_does_not_overwrite_a_review_completed_after_the_count_was_read(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 7,
            ])
            ->assertRedirect(route('stock-count.index'));

        $count = InventoryCount::firstOrFail();
        $reads = 0;
        $concurrentReviewApplied = false;
        $concurrentReviewAt = now();

        InventoryCount::retrieved(static function (InventoryCount $retrieved) use (
            $count,
            &$reads,
            &$concurrentReviewApplied,
            $concurrentReviewAt
        ): void {
            if ((int) $retrieved->getKey() !== (int) $count->id || $concurrentReviewApplied) {
                return;
            }

            $reads++;

            // The route binding is the first read. Simulate another administrator
            // completing the review after the rejection transaction reads it.
            if ($reads === 2) {
                DB::table('inventory_counts')
                    ->where('id', $count->id)
                    ->update([
                        'status' => 'rejected',
                        'reviewed_by' => 'other.admin',
                        'reviewed_at' => $concurrentReviewAt,
                        'review_notes' => 'Revisión realizada por otro administrador',
                    ]);

                $concurrentReviewApplied = true;
            }
        });

        $this->from(route('stock-count.index'))
            ->withSession($this->adminSession())
            ->post(route('stock-count.reject', $count), [
                'review_notes' => 'Intento de rechazo tardío',
            ])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHasErrors('review');

        $this->assertTrue($concurrentReviewApplied);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'rejected',
            'reviewed_by' => 'other.admin',
            'review_notes' => 'Revisión realizada por otro administrador',
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_a_second_pending_count_for_the_same_product_is_not_allowed(): void
    {
        $product = $this->createProduct(stock: 10);

        $payload = [
            'product_id' => $product->id,
            'stock_counted' => 9,
        ];

        $this->withSession($this->employeeSession($this->createEmployee()))
            ->post(route('stock-count.store'), $payload)
            ->assertRedirect(route('stock-count.index'));

        $this->withSession($this->adminSession())
            ->from(route('stock-count.index'))
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 8,
            ])
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHasErrors('product_id');

        $this->assertDatabaseCount('inventory_counts', 1);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_approval_applies_the_count_difference_to_the_latest_stock_balance(): void
    {
        $product = $this->createProduct(stock: 50);

        $this->withSession($this->employeeSession($this->createEmployee()))
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 46,
            ])
            ->assertRedirect(route('stock-count.index'));

        // A later, valid movement must not be overwritten by the older count snapshot.
        $product->refresh();
        $product->stock = 55;
        $product->save();
        InventoryMovement::create([
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 5,
            'stock_before' => 50,
            'stock_after' => 55,
            'notes' => 'Entrada posterior al conteo',
            'created_by' => 'admin',
        ]);

        $count = InventoryCount::firstOrFail();

        $this->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count))
            ->assertRedirect(route('stock-count.index'));

        $this->assertSame(51, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'exit',
            'quantity' => 4,
            'stock_before' => 55,
            'stock_after' => 51,
            'created_by' => 'admin',
        ]);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'stock_before' => 50,
            'stock_counted' => 46,
            'difference' => -4,
            'stock_before_adjustment' => 55,
            'stock_after_adjustment' => 51,
        ]);
    }

    public function test_count_rejects_negative_or_unreasonable_physical_stock(): void
    {
        $product = $this->createProduct(stock: 10);

        foreach ([-1, 1000001] as $quantity) {
            $this->from(route('stock-count.index'))
                ->withSession($this->adminSession())
                ->post(route('stock-count.store'), [
                    'product_id' => $product->id,
                    'stock_counted' => $quantity,
                ])
                ->assertRedirect(route('stock-count.index'))
                ->assertSessionHasErrors('stock_counted');
        }

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_guest_cannot_open_or_submit_physical_stock_counts(): void
    {
        $product = $this->createProduct(stock: 5);

        $this->get(route('stock-count.index'))->assertRedirect(route('login'));
        $this->post(route('stock-count.store'), [
            'product_id' => $product->id,
            'stock_counted' => 8,
        ])->assertRedirect(route('login'));

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 0);
    }

    public function test_count_record_failure_does_not_change_stock_or_create_movement(): void
    {
        $product = $this->createProduct(stock: 10);

        InventoryCount::creating(static function (InventoryCount $count): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->withSession($this->adminSession())
                ->post(route('stock-count.store'), [
                    'product_id' => $product->id,
                    'stock_counted' => 13,
                ]);

            $this->fail('The count should fail when its audit record cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo guardar el registro del conteo físico.', $exception->getMessage());
        }

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_counts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_approval_is_rejected_when_count_status_changes_after_it_is_read(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 13,
            ])
            ->assertRedirect(route('stock-count.index'));

        $count = InventoryCount::firstOrFail();
        $reads = 0;
        $concurrentChangeApplied = false;

        InventoryCount::retrieved(static function (InventoryCount $retrieved) use (
            $count,
            &$reads,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $count->id || $concurrentChangeApplied) {
                return;
            }

            $reads++;

            // The route binding is the first read; change the status after the
            // controller reads it inside the approval transaction.
            if ($reads === 2) {
                DB::table('inventory_counts')
                    ->where('id', $count->id)
                    ->update(['status' => 'rejected']);

                $concurrentChangeApplied = true;
            }
        });

        $this->from(route('stock-count.index'))
            ->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count))
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHasErrors('review');

        $this->assertTrue($concurrentChangeApplied);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'pending',
            'reviewed_by' => null,
            'stock_before_adjustment' => null,
            'stock_after_adjustment' => null,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_approval_is_rejected_when_product_stock_changes_after_it_is_read(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 13,
            ])
            ->assertRedirect(route('stock-count.index'));

        $count = InventoryCount::firstOrFail();
        $concurrentChangeApplied = false;

        Product::retrieved(static function (Product $retrieved) use (
            $product,
            &$concurrentChangeApplied
        ): void {
            if ((int) $retrieved->getKey() !== (int) $product->id || $concurrentChangeApplied) {
                return;
            }

            // Simulate a stock update after the approval has read its product.
            DB::table('products')
                ->where('id', $product->id)
                ->update(['stock' => 12]);

            $concurrentChangeApplied = true;
        });

        $this->from(route('stock-count.index'))
            ->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count))
            ->assertRedirect(route('stock-count.index'))
            ->assertSessionHasErrors('review');

        $this->assertTrue($concurrentChangeApplied);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'pending',
            'reviewed_by' => null,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_failed_movement_rolls_back_approval_and_keeps_count_pending(): void
    {
        $product = $this->createProduct(stock: 10);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 13,
            ])
            ->assertRedirect(route('stock-count.index'));

        $count = InventoryCount::firstOrFail();

        InventoryMovement::creating(static function (InventoryMovement $movement): bool {
            return false;
        });

        $this->withoutExceptionHandling();

        try {
            $this->withSession($this->adminSession())
                ->post(route('stock-count.approve', $count));

            $this->fail('The approval should fail when the adjustment movement cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo registrar el movimiento de aprobación del conteo físico.', $exception->getMessage());
        }

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_counts', [
            'id' => $count->id,
            'status' => 'pending',
            'reviewed_by' => null,
        ]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_count_history_can_be_filtered_by_product_sku_responsible_and_status(): void
    {
        $product = $this->createProduct(stock: 10);
        InventoryCount::create([
            'product_id' => $product->id,
            'sku' => $product->sku,
            'product_name' => $product->name,
            'stock_before' => 10,
            'stock_counted' => 10,
            'difference' => 0,
            'counted_by' => 'admin',
            'notes' => 'Conteo de control',
            'status' => 'approved',
            'reviewed_by' => 'admin',
        ]);
        InventoryCount::create([
            'sku' => 'OTRO-SKU',
            'product_name' => 'Otro producto',
            'stock_before' => 2,
            'stock_counted' => 1,
            'difference' => -1,
            'counted_by' => 'otro.usuario',
            'status' => 'rejected',
            'reviewed_by' => 'admin',
            'review_notes' => 'Revisar nuevamente',
        ]);

        $this->withSession($this->adminSession())
            ->get(route('stock-count.index', ['search' => $product->sku, 'status' => 'approved']))
            ->assertOk()
            ->assertSee('Producto de prueba')
            ->assertSee('admin')
            ->assertSee('Aprobado')
            ->assertSee('Exportar historial CSV')
            ->assertDontSee('Otro producto');
    }

    public function test_admin_can_export_filtered_count_history_as_excel_friendly_csv(): void
    {
        $dangerousNote = '=HYPERLINK("https://example.com","Revisar")';

        InventoryCount::create([
            'sku' => 'CONTEO-CSV-001',
            'product_name' => 'Arroz 500 gramos',
            'stock_before' => 10,
            'stock_counted' => 13,
            'difference' => 3,
            'counted_by' => '@auditor',
            'notes' => $dangerousNote,
            'status' => 'approved',
            'reviewed_by' => 'admin.wm',
            'reviewed_at' => now(),
            'review_notes' => 'Verificado; lote confirmado',
            'stock_before_adjustment' => 12,
            'stock_after_adjustment' => 15,
        ]);

        InventoryCount::create([
            'sku' => 'CONTEO-CSV-OTRO',
            'product_name' => 'Producto fuera del filtro',
            'stock_before' => 4,
            'stock_counted' => 2,
            'difference' => -2,
            'counted_by' => 'otro.usuario',
            'status' => 'rejected',
            'reviewed_by' => 'admin.wm',
            'reviewed_at' => now(),
            'review_notes' => 'Conteo no validado',
        ]);

        $response = $this->withSession($this->adminSession())
            ->get(route('stock-count.export', [
                'search' => 'CONTEO-CSV-001',
                'status' => 'approved',
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=conteos-fisicos-inventario-wm.csv');

        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString("'@auditor", $content);
        $this->assertStringNotContainsString('CONTEO-CSV-OTRO', $content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($content, 3));
        rewind($stream);

        $headers = fgetcsv($stream, null, ';', '"', '');
        $row = fgetcsv($stream, null, ';', '"', '');

        fclose($stream);

        $this->assertSame('Fecha del conteo', $headers[0]);
        $this->assertSame('Stock del sistema al contar', $headers[3]);
        $this->assertSame('Observación de revisión', $headers[13]);
        $this->assertSame('CONTEO-CSV-001', $row[1]);
        $this->assertSame('Arroz 500 gramos', $row[2]);
        $this->assertSame('10', (string) $row[3]);
        $this->assertSame('13', (string) $row[4]);
        $this->assertSame('3', (string) $row[5]);
        $this->assertSame('Aprobado', $row[6]);
        $this->assertSame("'@auditor", $row[7]);
        $this->assertSame("'=HYPERLINK(\"https://example.com\",\"Revisar\")", $row[8]);
        $this->assertSame('admin.wm', $row[10]);
        $this->assertSame('12', (string) $row[11]);
        $this->assertSame('15', (string) $row[12]);
        $this->assertSame('Verificado; lote confirmado', $row[13]);

        $employee = $this->createEmployee();

        $this->withSession($this->employeeSession($employee))
            ->get(route('stock-count.export'))
            ->assertForbidden();
    }

    public function test_count_snapshot_survives_product_deletion_after_approval(): void
    {
        $product = $this->createProduct(stock: 3);

        $this->withSession($this->adminSession())
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 3,
            ])
            ->assertRedirect(route('stock-count.index'));

        $count = InventoryCount::firstOrFail();

        $this->withSession($this->adminSession())
            ->post(route('stock-count.approve', $count))
            ->assertRedirect(route('stock-count.index'));

        $this->withSession($this->adminSession())
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertNull($count->fresh()->product_id);
        $this->assertSame($product->sku, $count->fresh()->sku);
        $this->assertSame($product->name, $count->fresh()->product_name);
    }

    public function test_product_with_pending_count_cannot_be_deleted(): void
    {
        $product = $this->createProduct(stock: 3);

        $this->withSession($this->employeeSession($this->createEmployee()))
            ->post(route('stock-count.store'), [
                'product_id' => $product->id,
                'stock_counted' => 2,
            ])
            ->assertRedirect(route('stock-count.index'));

        $this->withSession($this->adminSession())
            ->delete(route('products.destroy', $product))
            ->assertRedirect()
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'status' => 'pending',
        ]);
    }

    private function createProduct(int $stock): Product
    {
        return Product::create([
            'sku' => 'WM-PRODUCTO-COUNT',
            'name' => 'Producto de prueba',
            'category' => 'Pruebas',
            'stock' => $stock,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);
    }

    private function createEmployee(): User
    {
        return User::create([
            'name' => 'Empleado de conteo',
            'username' => 'employee.count',
            'password' => Hash::make('clave-segura-123'),
            'role' => 'employee',
            'is_active' => true,
        ]);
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

    private function employeeSession(User $employee): array
    {
        return [
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ];
    }
}
