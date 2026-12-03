<?php

namespace App\\Http\\Controllers;

use App\\Models\\InventoryMovement;
use App\\Models\\Product;
use Illuminate\\Http\\Response;
use Illuminate\\View\\View;

class ReportController extends Controller
{
    public function index(): View
    {
        return view('reports.index', [
            'categories' => Product::selectRaw('category, COUNT(*) as product_count, SUM(stock) as units, ROUND(AVG(sale_price), 2) as average_price')
                ->groupBy('category')->orderBy('category')->get(),
            'movements' => InventoryMovement::query()
                ->selectRaw("product_id, SUM(CASE WHEN type = 'entry' THEN quantity ELSE 0 END) as entries, SUM(CASE WHEN type = 'exit' THEN quantity ELSE 0 END) as exits")
                ->with('product:id,name,sale_price')->groupBy('product_id')->orderByDesc('product_id')->limit(20)->get(),
            'totalEntries' => InventoryMovement::where('type', 'entry')->sum('quantity'),
            'totalExits' => InventoryMovement::where('type', 'exit')->sum('quantity'),
        ]);
    }

    public function csv(): Response
    {
        $products = Product::with('supplier:id,name')
            ->orderBy('category')
            ->orderBy('name')
            ->get(['sku', 'name', 'category', 'supplier_id', 'stock', 'minimum_stock', 'buy_price', 'sale_price']);

        $stream = fopen('php://temp', 'r+');

        // Excel uses the local list separator on many Spanish-language installations.
        // This directive makes Excel open the file with semicolon-separated columns.
        fwrite($stream, "sep=;\\r\\n");

        $headers = [
            'SKU',
            'Producto',
            'Categoría',
            'Proveedor',
            'Existencias actuales',
            'Stock mínimo',
            'Costo unitario (COP)',
            'Precio de venta (COP)',
            'Valor del inventario (COP)',
            'Valor potencial de venta (COP)',
            'Estado del stock',
        ];

        fputcsv($stream, $headers, ';', '"', '', "\\r\\n");

        foreach ($products as $product) {
            $stock = (int) $product->stock;
            $buyPrice = (float) $product->buy_price;
            $salePrice = (float) $product->sale_price;

            $stockStatus = match (true) {
                $stock <= 0 => 'Agotado',
                $stock <= (int) $product->minimum_stock => 'Stock bajo',
                default => 'Disponible',
            };

            fputcsv($stream, [
                $this->safeSpreadsheetText((string) ($product->sku ?? '')),
                $this->safeSpreadsheetText((string) $product->name),
                $this->safeSpreadsheetText((string) $product->category),
                $this->safeSpreadsheetText((string) ($product->supplier?->name ?? 'Sin proveedor')),
                $stock,
                (int) $product->minimum_stock,
                $this->formatSpreadsheetAmount($buyPrice),
                $this->formatSpreadsheetAmount($salePrice),
                $this->formatSpreadsheetAmount($stock * $buyPrice),
                $this->formatSpreadsheetAmount($stock * $salePrice),
                $stockStatus,
            ], ';', '"', '', "\\r\\n");
        }

        rewind($stream);
        $csv = "\\xEF\\xBB\\xBF".stream_get_contents($stream);
        fclose($stream);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inventario-wm.csv"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /** Format amounts for Excel installations that use a comma decimal separator. */
    private function formatSpreadsheetAmount(float $value): string
    {
        return number_format($value, 2, ',', '');
    }

    /** Prevent spreadsheet applications from interpreting user text as a formula. */
    private function safeSpreadsheetText(string $value): string
    {
        if (preg_match('/^[\\s\\x00-\\x1F]*[=+@-]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
