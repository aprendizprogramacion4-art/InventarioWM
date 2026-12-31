<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Str;

class ProductSheet
{
    /** Read a tab-separated selection without executing spreadsheet formulas. */
    public function parse(string $source, int $limit = 50): array
    {
        $lines = preg_split('/\R/u', trim($source, "\n\r"));
        if (count($lines) > $limit) {
            return [[], ["Pega hasta {$limit} filas por lote."]];
        }

        $categories = Category::pluck('id', 'name');
        $issues = [];
        $rows = [];
        $seen = [];
        foreach ($lines as $index => $line) {
            $prefix = 'Fila '.($index + 1).' · ';
            $parts = array_map('trim', explode("\t", $line));
            if (count($parts) !== 5) {
                $issues[] = $prefix.'Se requieren cinco columnas.';

                continue;
            }

            [$sku, $name, $category, $stock, $minimum] = $parts;
            $sku = Str::upper($sku);
            $row = [
                'sku' => $sku,
                'name' => $name,
                'category' => $category,
                'category_id' => $categories->get($category),
                'stock' => $stock,
                'minimum_stock' => $minimum,
                'buy_price' => 0,
                'sale_price' => 0,
            ];
            if (isset($seen[$sku])) {
                $issues[] = $prefix.'SKU repetido dentro de la selección.';

                continue;
            }
            $seen[$sku] = true;
            $check = validator($row, [
                'sku' => ['required', 'alpha_dash', 'max:64'],
                'name' => ['required', 'string', 'max:150'],
                'category_id' => ['required'],
                'stock' => ['required', 'integer', 'between:0,1000000'],
                'minimum_stock' => ['required', 'integer', 'between:0,1000000'],
            ], [
                'sku.*' => 'Revisa el SKU.',
                'name.*' => 'Revisa el nombre.',
                'category_id.*' => 'La categoría debe coincidir con una existente.',
                'stock.*' => 'La cantidad debe ser un entero entre 0 y 1000000.',
                'minimum_stock.*' => 'El mínimo debe ser un entero entre 0 y 1000000.',
            ]);
            if ($check->fails()) {
                $issues[] = $prefix.$check->errors()->first();

                continue;
            }
            $rows[$index + 1] = $row;
        }

        $existing = Product::whereIn('sku', array_column($rows, 'sku'))->pluck('sku')->all();
        foreach ($rows as $number => $row) {
            if (in_array($row['sku'], $existing, true)) {
                $issues[] = 'Fila '.$number.' · El SKU ya está registrado.';
            }
        }

        return [$rows, $issues];
    }
}
