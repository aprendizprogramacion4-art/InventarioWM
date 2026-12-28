<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Pagination\LengthAwarePaginator;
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
                COALESCE(SUM(stock * buy_price), 0) AS inventory_value'
            )
            ->first();
    }

    public function page(array $filters, Product $summary): LengthAwarePaginator
    {
        $search = trim($filters['search'] ?? '');
        $availability = $filters['availability'] ?? '';
        $total = match ($availability) {
            'low' => $summary->low_stock_count,
            'empty' => $summary->empty_stock_count,
            'warning' => $summary->low_stock_count - $summary->empty_stock_count,
            'available' => $summary->total_products - $summary->low_stock_count,
            default => $summary->total_products,
        };

        return Product::query()
            ->select(['id', 'sku', 'name', 'category', 'supplier_id', 'location', 'unit_label', 'stock', 'minimum_stock', 'buy_price', 'sale_price'])
            ->with('supplier:id,name')
            ->when($availability === 'low', fn ($query) => $query->whereColumn('stock', '<=', 'minimum_stock'))
            ->when($availability === 'warning', fn ($query) => $query->where('stock', '>', 0)->whereColumn('stock', '<=', 'minimum_stock'))
            ->when($availability === 'empty', fn ($query) => $query->where('stock', 0))
            ->when($availability === 'available', fn ($query) => $query->whereColumn('stock', '>', 'minimum_stock'))
            ->when($search !== '', function ($query) use ($search) {
                $pattern = '%'.self::literalPattern($search).'%';
                $query->where(function ($query) use ($pattern) {
                    $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("sku LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("category LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("location LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereHas('supplier', fn ($supplierQuery) => $supplierQuery->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]));
                })->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [Str::upper($search)]);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(12, total: $search === '' ? (int) $total : null)
            ->appends($filters)
            ->fragment('productos');
    }
}
