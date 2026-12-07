<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierDeliveryEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'supplier_delivery_id',
        'supplier_delivery_item_id',
        'actor_user_id',
        'actor_name',
        'actor_role',
        'action',
        'quantity',
        'notes',
        'before_data',
        'after_data',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'created_at' => 'datetime',
            'quantity' => 'integer',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(SupplierDelivery::class, 'supplier_delivery_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SupplierDeliveryItem::class, 'supplier_delivery_item_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
