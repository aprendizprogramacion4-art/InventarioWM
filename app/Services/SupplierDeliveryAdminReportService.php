<?php

namespace App\Services;

use App\Models\SupplierDelivery;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds the shared administrative supplier-delivery query and CSV export.
 *
 * Request validation and access control remain in the HTTP layer.
 */
class SupplierDeliveryAdminReportService
{
    public function query(array $filters): Builder
    {
        return SupplierDelivery::query()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['supplier_id'] ?? null, fn ($query, $supplierId) => $query->where('supplier_id', $supplierId))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $pattern = '%'.$search.'%';

                $query->where(function (Builder $searchQuery) use ($pattern): void {
                    $searchQuery->where('reference', 'like', $pattern)
                        ->orWhereHas('supplier', fn (Builder $supplierQuery) => $supplierQuery->where('name', 'like', $pattern))
                        ->orWhereHas('submittedBy', fn (Builder $userQuery) => $userQuery
                            ->where('name', 'like', $pattern)
                            ->orWhere('username', 'like', $pattern))
                        ->orWhereHas('items.product', fn (Builder $productQuery) => $productQuery
                            ->where('sku', 'like', $pattern)
                            ->orWhere('name', 'like', $pattern))
                        ->orWhereHas('items', fn (Builder $itemQuery) => $itemQuery
                            ->where('proposed_sku', 'like', $pattern)
                            ->orWhere('proposed_name', 'like', $pattern));
                });
            })
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where(
                'submitted_at',
                '>=',
                Carbon::parse($date)->startOfDay()
            ))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where(
                'submitted_at',
                '<=',
                Carbon::parse($date)->endOfDay()
            ));
    }


    public function export(array $filters): StreamedResponse
    {
        $deliveries = $this->query($filters)
            ->with([
                'supplier:id,name',
                'submittedBy:id,name,username',
                'items' => fn ($query) => $query
                    ->with(['product:id,sku,name'])
                    ->withActiveComplementaryUnits()
                    ->orderBy('id'),
            ])
            ->lazyById(100);

        return response()->streamDownload(function () use ($deliveries): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            // UTF-8 BOM and semicolon delimiter support common Spanish Excel settings.
            fwrite($stream, "\xEF\xBB\xBF");

            fputcsv($stream, [
                'Fecha y hora de envío',
                'Proveedor',
                'Referencia de entrega',
                'Estado de entrega',
                'SKU',
                'Producto',
                'SKU propuesto',
                'Producto propuesto',
                'Categoría propuesta',
                'Estado de propuesta',
                'Estado de línea',
                'Unidades entregadas',
                'Unidades aprobadas',
                'Unidades cerradas como faltantes',
                'Unidades complementarias activas',
                'Unidades pendientes',
                'Costo unitario',
                'Costo de unidades aprobadas',
                'Responsable del envío',
                'Observación de entrega',
                'Motivo de devolución',
            ], ';', '"', '');

            foreach ($deliveries as $delivery) {
                foreach ($delivery->items as $item) {
                    $unitCost = (float) $item->unit_cost;
                    $approvedQuantity = (int) $item->quantity_approved;
                    $approvedCostCents = (int) round($unitCost * 100) * $approvedQuantity;
                    $approvedCost = intdiv($approvedCostCents, 100).'.'.str_pad(
                        (string) ($approvedCostCents % 100),
                        2,
                        '0',
                        STR_PAD_LEFT
                    );

                    fputcsv($stream, [
                        $delivery->submitted_at?->format('d/m/Y H:i') ?? 'Sin fecha',
                        $this->safeCsvText($delivery->supplier?->name),
                        $this->safeCsvText($delivery->reference ?: 'Entrega #'.$delivery->id),
                        $this->deliveryStatusLabel($delivery->status),
                        $this->safeCsvText($item->product?->sku ?? $item->proposed_sku),
                        $this->safeCsvText($item->product?->name ?? $item->proposed_name ?? 'Producto no disponible'),
                        $this->safeCsvText($item->proposed_sku),
                        $this->safeCsvText($item->proposed_name),
                        $this->safeCsvText($item->proposed_category),
                        $this->proposalStatusLabel($item->proposal_status),
                        $this->deliveryLineStatusLabel($item->status),
                        (int) $item->quantity_delivered,
                        $approvedQuantity,
                        (int) $item->quantity_closed_missing,
                        (int) ($item->active_complementary_units ?? 0),
                        $item->quantityPending(),
                        number_format($unitCost, 2, '.', ''),
                        $approvedCost,
                        $this->safeCsvText(
                            $delivery->submittedBy?->name
                                ?? $delivery->submittedBy?->username
                                ?? 'No disponible'
                        ),
                        $this->safeCsvText($delivery->notes),
                        $this->safeCsvText($item->return_notes),
                    ], ';', '"', '');
                }
            }

            fclose($stream);
        }, 'entregas-proveedores-inventario-wm.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    
    }

    private function deliveryStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente',
            'partially_approved' => 'Aprobación parcial',
            'approved' => 'Aprobada',
            'returned' => 'Devuelta',
            'closed' => 'Cerrada',
            default => 'Desconocido',
        };
    }

    private function deliveryLineStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente',
            'partially_approved' => 'Aprobación parcial',
            'approved' => 'Aprobada',
            'returned' => 'Devuelta',
            'closed' => 'Cerrada',
            default => 'Desconocido',
        };
    }

    private function proposalStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente de aprobación',
            'approved' => 'Aprobada',
            'not_applicable' => 'No aplica',
            'rejected' => 'Rechazada',
            default => 'Desconocido',
        };
    }

    private function safeCsvText(?string $value): string
    {
        $value = (string) ($value ?? '');

        // Prevent spreadsheet formula execution in text supplied by users.
        if (preg_match('/^[\x00-\x20]*[=+@-]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
