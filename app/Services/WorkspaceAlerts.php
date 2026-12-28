<?php

namespace App\Services;

class WorkspaceAlerts
{
    /** @return list<array{key: string, label: string, detail: string, url: string}> */
    public static function fromCounts(int $lowStock, int $depleted, int $pendingDeliveries): array
    {
        $alerts = [];
        if ($lowStock > 0) {
            $alerts[] = [
                'key' => 'stock',
                'label' => 'Productos por reponer',
                'detail' => $lowStock.' en total · '.$depleted.' agotados',
                'url' => route('dashboard', ['availability' => 'low']).'#productos',
            ];
        }

        if ($pendingDeliveries > 0) {
            $alerts[] = [
                'key' => 'deliveries',
                'label' => 'Entregas por revisar',
                'detail' => 'Pendientes de aprobación: '.$pendingDeliveries,
                'url' => route('supplier-deliveries.index'),
            ];
        }

        return $alerts;
    }
}
