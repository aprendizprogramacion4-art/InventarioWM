<?php

namespace App\Http\Controllers;

use App\Models\ProductAudit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductAuditController extends Controller
{
    private const FIELD_LABELS = [
        'sku' => 'Código SKU',
        'name' => 'Nombre',
        'category' => 'Categoría',
        'supplier' => 'Proveedor',
        'minimum_stock' => 'Stock mínimo',
        'buy_price' => 'Precio de compra',
        'sale_price' => 'Precio de venta',
    ];

    private const ACTION_LABELS = [
        'created' => 'Creación',
        'updated' => 'Actualización',
        'deleted' => 'Eliminación',
    ];

    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);

        $audits = $this->auditQuery($filters)
            ->paginate(20)
            ->withQueryString();

        return view('audit.index', [
            'audits' => $audits,
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);

        $audits = $this->auditQuery($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->select([
                'id',
                'created_at',
                'sku',
                'product_name',
                'action',
                'changes',
                'changed_by',
            ]);

        return response()->streamDownload(function () use ($audits): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            // UTF-8 BOM and semicolon delimiter support common Spanish Excel settings.
            fwrite($stream, "\xEF\xBB\xBF");

            fputcsv($stream, [
                'Fecha y hora',
                'SKU',
                'Producto',
                'Tipo de cambio',
                'Detalle de cambios',
                'Responsable',
            ], ';', '"', '');

            foreach ($audits->cursor() as $audit) {
                fputcsv($stream, [
                    $audit->created_at->format('d/m/Y H:i'),
                    $this->safeCsvText($audit->sku),
                    $this->safeCsvText($audit->product_name),
                    self::ACTION_LABELS[$audit->action] ?? 'Cambio',
                    $this->safeCsvText($this->changeSummary($audit->changes ?? [])),
                    $this->safeCsvText($audit->changed_by),
                ], ';', '"', '');
            }

            fclose($stream);
        }, 'bitacora-productos-inventario-wm.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{search?: string|null, action?: string|null, from?: string|null, to?: string|null}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'in:created,updated,deleted'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
    }

    private function auditQuery(array $filters)
    {
        return ProductAudit::query()
            ->when($filters['search'] ?? null, function ($query, $search): void {
                $query->where(function ($nestedQuery) use ($search): void {
                    $nestedQuery->where('sku', 'like', "%{$search}%")
                        ->orWhere('product_name', 'like', "%{$search}%")
                        ->orWhere('changed_by', 'like', "%{$search}%");
                });
            })
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where(
                'created_at',
                '>=',
                Carbon::parse($date)->startOfDay()
            ))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where(
                'created_at',
                '<=',
                Carbon::parse($date)->endOfDay()
            ));
    }

    private function changeSummary(array $changes): string
    {
        return collect($changes)
            ->map(function ($change, $field): ?string {
                if (! is_array($change)) {
                    return null;
                }

                $label = self::FIELD_LABELS[$field] ?? (string) $field;
                $oldValue = $this->displayCsvValue($change['old'] ?? null);
                $newValue = $this->displayCsvValue($change['new'] ?? null);

                return $label.': '.$oldValue.' → '.$newValue;
            })
            ->filter()
            ->implode(' | ');
    }

    private function displayCsvValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }

    private function safeCsvText(?string $value): string
    {
        $value = (string) ($value ?? '');

        // Prevent spreadsheet formula execution in text imported from users.
        if (preg_match('/^[\x00-\x20]*[=+@-]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
