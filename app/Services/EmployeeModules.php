<?php

namespace App\Services;

class EmployeeModules
{
    public const LABELS = [
        'can_move' => 'Registrar entradas y salidas',
        'can_count' => 'Consultar y registrar conteos físicos',
        'can_report' => 'Consultar informes y descargar Excel',
    ];

    public static function allows(string $route): bool
    {
        if (session('inventory_role') !== 'employee') {
            return true;
        }

        $field = match (explode('.', $route)[0]) {
            'reports' => 'can_report',
            'stock-count' => 'can_count',
            'movements' => $route === 'movements.store' ? 'can_move' : null,
            default => null,
        };

        return $field === null || (bool) request()->attributes->get('inventory_account')?->{$field};
    }
}
