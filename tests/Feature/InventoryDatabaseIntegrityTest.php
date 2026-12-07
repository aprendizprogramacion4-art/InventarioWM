<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryDatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_products_with_out_of_range_stock_or_prices(): void
    {
        try {
            DB::table('products')->insert([
                'name' => 'Existencias inválidas',
                'category' => 'Pruebas',
                'stock' => -1,
                'minimum_stock' => 0,
                'buy_price' => 1000,
                'sale_price' => 1500,
            ]);
            $this->fail('La base de datos debe rechazar existencias negativas.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('existencias, mínimo o precios fuera de rango', $exception->getMessage());
        }

        $product = $this->createProduct();

        try {
            DB::table('products')->where('id', $product->id)->update(['buy_price' => -0.01]);
            $this->fail('La base de datos debe rechazar precios negativos.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('existencias, mínimo o precios fuera de rango', $exception->getMessage());
        }

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame('1000.00', $product->fresh()->buy_price);
    }

    public function test_database_rejects_inconsistent_inventory_movement_balances(): void
    {
        $product = $this->createProduct();

        try {
            DB::table('inventory_movements')->insert([
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 3,
                'stock_before' => 5,
                'stock_after' => 7,
                'notes' => 'Movimiento inconsistente',
                'created_by' => 'admin',
            ]);
            $this->fail('La base de datos debe rechazar saldos que no correspondan al movimiento.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('movimiento o sus saldos no son válidos', $exception->getMessage());
        }

        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_database_rejects_zero_quantity_and_unpaired_balance_snapshots(): void
    {
        $product = $this->createProduct();

        try {
            DB::table('inventory_movements')->insert([
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 0,
                'stock_before' => 5,
                'stock_after' => 5,
                'created_by' => 'admin',
            ]);
            $this->fail('La base de datos debe rechazar movimientos sin unidades.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('movimiento o sus saldos no son válidos', $exception->getMessage());
        }

        try {
            DB::table('inventory_movements')->insert([
                'product_id' => $product->id,
                'type' => 'entry',
                'quantity' => 1,
                'stock_before' => 5,
                'stock_after' => null,
                'created_by' => 'admin',
            ]);
            $this->fail('La base de datos no debe aceptar un saldo parcial.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('movimiento o sus saldos no son válidos', $exception->getMessage());
        }

        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_database_preserves_legacy_movements_without_reconstructed_balances(): void
    {
        $product = $this->createProduct();

        DB::table('inventory_movements')->insert([
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 2,
            'stock_before' => null,
            'stock_after' => null,
            'notes' => 'Movimiento histórico sin saldos reconstruibles',
            'created_by' => 'admin',
        ]);

        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'stock_before' => null,
            'stock_after' => null,
        ]);
    }

    public function test_database_keeps_inventory_movement_history_immutable(): void
    {
        $product = $this->createProduct();

        DB::table('inventory_movements')->insert([
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 3,
            'stock_before' => 5,
            'stock_after' => 8,
            'notes' => 'Entrada registrada',
            'created_by' => 'admin',
        ]);

        $movementId = (int) DB::table('inventory_movements')->value('id');

        try {
            DB::table('inventory_movements')
                ->where('id', $movementId)
                ->update(['notes' => 'Intento de alterar el historial']);

            $this->fail('La base de datos debe impedir la modificación del historial.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('El historial de movimientos no se puede modificar', $exception->getMessage());
        }

        try {
            DB::table('inventory_movements')->where('id', $movementId)->delete();

            $this->fail('La base de datos debe impedir la eliminación del historial.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('El historial de movimientos no se puede eliminar', $exception->getMessage());
        }

        $this->assertDatabaseHas('inventory_movements', [
            'id' => $movementId,
            'notes' => 'Entrada registrada',
            'quantity' => 3,
            'stock_before' => 5,
            'stock_after' => 8,
        ]);
    }

    public function test_database_rejects_inconsistent_physical_count_differences(): void
    {
        try {
            DB::table('inventory_counts')->insert([
                'product_id' => null,
                'sku' => 'WM-COUNT-001',
                'product_name' => 'Producto contado',
                'stock_before' => 10,
                'stock_counted' => 7,
                'difference' => 2,
                'counted_by' => 'admin',
            ]);
            $this->fail('La base de datos debe comprobar la diferencia del conteo.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('resultado del conteo físico no es consistente', $exception->getMessage());
        }

        $this->assertDatabaseCount('inventory_counts', 0);
    }

    public function test_database_accepts_a_valid_product_and_consistent_stock_count(): void
    {
        $product = $this->createProduct();

        DB::table('inventory_counts')->insert([
            'product_id' => $product->id,
            'sku' => $product->sku,
            'product_name' => $product->name,
            'stock_before' => 5,
            'stock_counted' => 8,
            'difference' => 3,
            'counted_by' => 'admin',
        ]);

        $this->assertDatabaseHas('inventory_counts', [
            'product_id' => $product->id,
            'stock_before' => 5,
            'stock_counted' => 8,
            'difference' => 3,
        ]);
    }

    private function createProduct(): Product
    {
        return Product::create([
            'sku' => 'WM-INTEGRITY-001',
            'name' => 'Producto de integridad',
            'category' => 'Pruebas',
            'stock' => 5,
            'minimum_stock' => 2,
            'buy_price' => 1000,
            'sale_price' => 1500,
        ]);
    }
}
