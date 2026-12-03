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
    ];

    protected function casts(): array
    {
        return [
            'stock_before' => 'integer',
            'stock_counted' => 'integer',
            'difference' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
