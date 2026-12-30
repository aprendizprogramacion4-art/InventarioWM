<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryColumnsController extends Controller
{
    public const FIELDS = [
        'sku' => 'SKU', 'name' => 'Producto', 'category' => 'Categoría',
        'location' => 'Ubicación', 'stock' => 'Existencias', 'minimum_stock' => 'Mínimo',
        'buy_price' => 'Costo unitario', 'sale_price' => 'Precio de venta',
    ];

    public function __invoke(Request $request): StreamedResponse
    {
        $fields = $request->validate([
            'columns' => ['required', 'array', 'list', 'min:1', 'max:8'],
            'columns.*' => ['required', 'string', 'distinct', Rule::in(array_keys(self::FIELDS))],
        ], [
            'columns.*' => 'Selecciona al menos una columna válida.',
            'columns.*.*' => 'Selecciona columnas válidas sin repetirlas.',
        ])['columns'];

        return response()->streamDownload(function () use ($fields): void {
            $file = fopen('php://output', 'wb');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, array_map(fn ($key) => self::FIELDS[$key], $fields), ';', '"', '');
            foreach (Product::query()->select($fields)->orderBy('id')->toBase()->cursor() as $product) {
                $row = [];
                foreach ($fields as $key) {
                    $value = (string) ($product->{$key} ?? '');
                    if (in_array($key, ['buy_price', 'sale_price'], true)) {
                        $value = number_format((float) $value, 2, ',', '');
                    }
                    $row[] = preg_match('/^[\x00-\x20]*[=+@-]/', $value) ? "'".$value : $value;
                }
                fputcsv($file, $row, ';', '"', '');
            }
            fclose($file);
        }, 'inventario-personalizado.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
