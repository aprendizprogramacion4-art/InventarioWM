<?php

namespace App\Services;

class EmployeeModules
{
    public const LABELS = [
        'can_move' => 'Registrar entradas y salidas',
        'can_count' => 'Consultar conteos físicos',
        'can_report' => 'Consultar informes',
        'can_enter' => 'Registrar entradas',
        'can_exit' => 'Registrar salidas',
        'can_write_off' => 'Registrar bajas por daño, pérdida o vencimiento',
        'can_export_movements' => 'Exportar movimientos',
        'can_export_reports' => 'Exportar informes',
        'can_submit_count' => 'Enviar conteos físicos',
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

        $account = request()->attributes->get('inventory_account');
        if ($field !== null && ! $account?->{$field}) {
            return false;
        }

        return match ($route) {
            'reservations.index', 'reservations.store' => $account?->can_move && $account?->can_exit,
            'movements.export' => (bool) $account?->can_export_movements,
            'reports.columns', 'reports.excel' => (bool) $account?->can_export_reports,
            'stock-count.store' => (bool) $account?->can_submit_count,
            'movements.store' => match (request()->input('type')) {
                'entry' => (bool) $account?->can_enter,
                'exit' => $account?->can_exit && ($account->can_write_off
                    || ! in_array(request()->input('reason'), ['loss', 'damage', 'expired'], true)),
                default => $account?->can_enter || $account?->can_exit,
            },
            default => true,
        };
    }
}
