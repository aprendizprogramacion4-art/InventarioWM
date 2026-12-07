<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryCount extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'sku',
        'product_name',
        'stock_before',
        'stock_counted',
        'difference',
        'counted_by',
        'notes',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'stock_before_adjustment',
        'stock_after_adjustment',
    ];

    protected function casts(): array
    {
        return [
            'stock_before' => 'integer',
            'stock_counted' => 'integer',
            'difference' => 'integer',
            'stock_before_adjustment' => 'integer',
            'stock_after_adjustment' => 'integer',
            'reviewed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
