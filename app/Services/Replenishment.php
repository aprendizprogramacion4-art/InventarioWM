<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class Replenishment
{
    public function availability(): Builder
    {
        $held = StockReservations::active()->selectRaw('product_id, SUM(quantity - delivered) AS held')->groupBy('product_id');
        $stock = Product::query()->leftJoinSub($held, 'reservations', 'reservations.product_id', '=', 'products.id')
            ->select('products.*')->selectRaw('stock - COALESCE(held, 0) AS free_units');

        return Product::query()->fromSub($stock, 'products');
    }

    public function demand(?int $id = null): Builder
    {
        $end = today()->toImmutable()->addDay();

        return InventoryMovement::query()
            ->selectRaw('product_id, SUM(quantity) AS units')
            ->when($id !== null, fn ($query) => $query->where('product_id', $id))
            ->where('type', 'exit')->where('created_at', '>=', $end->subDays(30))
            ->where('created_at', '<', $end)->groupBy('product_id');
    }

    public function calculate(Collection $products, bool $includePurchases, ?Collection $incoming = null): void
    {
        $incoming ??= $includePurchases && $products->isNotEmpty()
            ? PurchaseOrderItem::query()
                ->whereHas('order', fn ($order) => $order->whereNull('cancelled_at'))
                ->whereIn('product_id', $products->pluck('id')->all())
                ->whereColumn('quantity_received', '<', 'quantity')
                ->selectRaw('product_id, SUM(quantity - quantity_received) AS pending_units')
                ->groupBy('product_id')->pluck('pending_units', 'product_id')
            : collect();

        foreach ($products as $product) {
            $target = max($product->minimum_stock, (int) ceil((int) $product->units * 7 / 30));
            $product->suggested_units = max(0, $target - ($product->free_units ?? $product->stock));
            if ($includePurchases) {
                $product->incoming_units = (int) $incoming->get($product->id, 0);
                $product->units_to_order = max(0, $product->suggested_units - $product->incoming_units);
            }
        }
    }

    public function selected(array $ids): Collection
    {
        $products = $this->availability()->whereIn('products.id', $ids)
            ->leftJoinSub($this->demand()->whereIn('product_id', $ids), 'demand', 'demand.product_id', '=', 'products.id')
            ->select(['products.*', 'demand.units'])->orderBy('products.id')->get();
        $this->calculate($products, true);

        return $products;
    }

    public function forProduct(int $id): Product
    {
        $product = $this->availability()->findOrFail($id);
        $product->units = (int) ($this->demand($id)->first()?->units ?? 0);
        $this->calculate(collect([$product]), true);

        return $product;
    }
}
