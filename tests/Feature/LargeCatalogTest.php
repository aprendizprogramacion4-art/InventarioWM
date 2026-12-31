<?php

namespace Tests\Feature;

use App\Services\InventoryCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LargeCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_queries_remain_bounded_with_ten_and_fifty_thousand_products(): void
    {
        $catalog = app(InventoryCatalog::class);
        $offset = 0;
        foreach ([10000, 50000] as $size) {
            DB::statement("WITH RECURSIVE seq(n) AS (SELECT ? UNION ALL SELECT n + 1 FROM seq WHERE n < ?)
                INSERT INTO products(sku, name, category, stock, minimum_stock, buy_price, sale_price, created_at, updated_at)
                SELECT 'WM-' || n, 'Artículo ' || n, 'General', n % 10, 2, 10, 12, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM seq",
                [$offset + 1, $size]);
            $offset = $size;
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            $summary = $catalog->summary();
            [$page] = $catalog->page(['availability' => 'low'], $summary);
            [$found] = $catalog->page(['search' => 'WM-'.$size], $summary);
            $milliseconds = (hrtime(true) - $start) / 1e6;
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertSame($size, (int) $summary->total_products);
            $this->assertSame((int) ($size * 0.3), $page->total());
            $this->assertCount(12, $page);
            $this->assertSame(1, $found->total());
            $this->assertSame('WM-'.$size, $found->first()->sku);
            $this->assertLessThanOrEqual(6, $queries);
            fwrite(STDERR, sprintf("WM catalog %d | %d queries | %.2f ms\n", $size, $queries, $milliseconds));
        }
    }
}
