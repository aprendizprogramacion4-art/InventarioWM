<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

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

    public static function checkLot(int $product, string $lot, ?string $expiry, int $out = 0): ?string
    {
        $row = self::where('product_id', $product)->where('lot', $lot)
            ->selectRaw("MIN(expires_on) AS expiry, SUM(CASE WHEN type='entry' THEN quantity ELSE -quantity END) AS balance,
                COUNT(CASE WHEN type='entry' THEN 1 END) AS entries")->first();
        if ($expiry && $row->expiry && $expiry !== $row->expiry) {
            throw ValidationException::withMessages(['lot' => 'El vencimiento no coincide con el registrado para ese lote.']);
        }
        if ($out && $row->entries && $out > $row->balance) {
            throw ValidationException::withMessages(['lot' => 'La salida supera el saldo registrado para este lote.']);
        }

        return $row->expiry ?? $expiry;
    }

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
