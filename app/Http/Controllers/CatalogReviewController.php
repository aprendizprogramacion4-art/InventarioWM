<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogReviewController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'days' => ['sometimes', 'integer', 'in:30,60,90'],
            'stocked' => ['sometimes', 'boolean'],
            'mode' => ['sometimes', 'string', 'in:idle,duplicates'],
        ]);
        $days = (int) ($filters['days'] ?? 30);
        $mode = $filters['mode'] ?? 'idle';
        $start = today()->subDays($days - 1);
        $query = Product::query()->select(['products.id', 'products.name', 'sku', 'stock', 'category', 'products.created_at']);

        if ($mode === 'idle') {
            $query->when($filters['stocked'] ?? false, fn ($q) => $q->where('stock', '>', 0))
                ->where('products.created_at', '<', $start)
                ->whereDoesntHave('movements', fn ($q) => $q->where('created_at', '>=', $start))
                ->withMax('movements', 'created_at')
                ->orderBy('movements_max_created_at');
        } else {
            // SQLite lower() handles ASCII. Fold Spanish capitals and repeated spaces too.
            $key = 'lower(trim(name))';
            foreach (['Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú', 'Ñ' => 'ñ', 'Ü' => 'ü'] as $upper => $lower) {
                $key = "replace($key, '$upper', '$lower')";
            }
            for ($i = 0; $i < 8; $i++) {
                $key = "replace($key, '  ', ' ')";
            }
            $groups = Product::query()->selectRaw("id, $key AS normalized, COUNT(*) OVER (PARTITION BY $key) AS copies");
            $query->joinSub($groups, 'matches', 'matches.id', '=', 'products.id')
                ->addSelect('matches.copies')->where('copies', '>', 1)->orderBy('normalized');
        }
        // Do not repeat the normalization and window calculation for a pagination count.
        $products = $query->orderBy('products.id')->simplePaginate(20)->appends($filters);

        return view('products.review', compact('products', 'days', 'mode', 'start'));
    }
}
