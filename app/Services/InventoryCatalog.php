<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Str;

class InventoryCatalog
{
    public static function literalPattern(string $term): string
    {
        return strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    public function summary(): Product
    {
        // Keep the full catalog summary independent of filters and pagination.
        return Product::query()
            ->selectRaw(
                'COUNT(*) AS total_products,
                COALESCE(SUM(stock), 0) AS total_units,
                COALESCE(SUM(CASE WHEN stock <= minimum_stock THEN 1 ELSE 0 END), 0) AS low_stock_count,
                COALESCE(SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END), 0) AS empty_stock_count,
                COALESCE(SUM(stock * sale_price), 0) AS potential_value,
                COALESCE(SUM(stock * buy_price), 0) AS inventory_value'
            )
            ->first();
    }

    public function page(array $filters, Product $summary): array
    {
        $search = trim($filters['search'] ?? '');
        $availability = $filters['availability'] ?? '';
        $matches = Product::query()
            ->when($search !== '', function ($query) use ($search) {
                $pattern = '%'.self::literalPattern($search).'%';
                $query->where(function ($query) use ($pattern) {
                    $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("sku LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("category LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("location LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereHas('supplier', fn ($supplierQuery) => $supplierQuery->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]));
                });
            });

        // Reuse the pagination count to populate all five filter totals.
        $counts = $search === '' ? $summary : (clone $matches)->selectRaw(
            'COUNT(*) AS total_products,
            COUNT(CASE WHEN stock <= minimum_stock THEN 1 END) AS low_stock_count,
            COUNT(CASE WHEN stock = 0 THEN 1 END) AS empty_stock_count'
        )->first();
        $totals = [
            '' => (int) $counts->total_products,
            'low' => (int) $counts->low_stock_count,
            'empty' => (int) $counts->empty_stock_count,
            'warning' => $counts->low_stock_count - $counts->empty_stock_count,
            'available' => $counts->total_products - $counts->low_stock_count,
        ];

        $products = $matches
            ->select(['id', 'sku', 'name', 'category', 'supplier_id', 'location', 'stock', 'minimum_stock', 'buy_price', 'sale_price'])
            ->with('supplier:id,name')
            ->when($availability === 'low', fn ($query) => $query->whereColumn('stock', '<=', 'minimum_stock'))
            ->when($availability === 'warning', fn ($query) => $query->where('stock', '>', 0)->whereColumn('stock', '<=', 'minimum_stock'))
            ->when($availability === 'empty', fn ($query) => $query->where('stock', 0))
            ->when($availability === 'available', fn ($query) => $query->whereColumn('stock', '>', 'minimum_stock'))
            ->when($search !== '', fn ($query) => $query->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [Str::upper($search)]))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(12, total: $totals[$availability])
            ->appends($filters)
            ->fragment('productos');

        return [$products, $totals];
    }
}
