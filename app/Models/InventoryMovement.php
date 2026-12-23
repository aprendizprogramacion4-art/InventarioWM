<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public const REASONS = [
        'customer_return' => 'Devolución recibida',
        'supplier_return' => 'Devolución al proveedor',
        'damage' => 'Daño',
        'loss' => 'Pérdida',
        'expired' => 'Vencimiento',
        'consumption' => 'Consumo interno',
    ];

    public static function description(object $movement): string
    {
        return implode(' · ', array_filter([
            self::REASONS[$movement->reason] ?? null,
            $movement->lot !== null ? 'Lote '.$movement->lot : null,
            $movement->expires_on ? 'Vence '.$movement->expires_on : null,
            $movement->notes,
        ], fn ($value) => $value !== null && $value !== ''));
    }

    protected $fillable = ['product_id', 'type', 'quantity', 'stock_before', 'stock_after', 'notes', 'created_by', 'reason', 'lot', 'expires_on'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
