<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierDeliveryItem extends Model
{
    protected $fillable = [
        'supplier_delivery_id',
        'product_id',
        'complements_item_id',
        'proposed_name',
        'proposed_sku',
        'proposed_category',
        'proposal_status',
        'quantity_delivered',
        'quantity_approved',
        'quantity_closed_missing',
        'unit_cost',
        'status',
        'return_notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_delivered' => 'integer',
            'quantity_approved' => 'integer',
            'quantity_closed_missing' => 'integer',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(SupplierDelivery::class, 'supplier_delivery_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function complements(): BelongsTo
    {
        return $this->belongsTo(self::class, 'complements_item_id');
    }

    public function complementaryItems(): HasMany
    {
        return $this->hasMany(self::class, 'complements_item_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SupplierDeliveryEvent::class)->orderByDesc('created_at');
    }

    public function scopeWithActiveComplementaryUnits(Builder $query): Builder
    {
        return $query->withSum(
            ['complementaryItems as active_complementary_units' => fn (Builder $complements) => $complements
                ->where('status', '<>', 'returned')],
            'quantity_delivered'
        );
    }

    public function quantityPending(): int
    {
        // Supplier delivery forms preload this aggregate to avoid one query per line.
        // Other workflows retain the database fallback when the aggregate is not loaded.
        $attributes = $this->getAttributes();
        $complementaryUnits = array_key_exists('active_complementary_units', $attributes)
            ? (int) $attributes['active_complementary_units']
            : (int) $this->complementaryItems()->where('status', '<>', 'returned')->sum('quantity_delivered');

        return max(0, (int) $this->quantity_delivered
            - (int) $this->quantity_approved
            - (int) $this->quantity_closed_missing
            - $complementaryUnits);
    }

    /**
     * Units still missing from this line after counting linked complementary deliveries.
     * Submitted complementary units move the shortage into their own review queue.
     */
    public function quantityToDeliver(): int
    {
        return $this->quantityPending();
    }
}
