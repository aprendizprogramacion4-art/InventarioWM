<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class InventoryDiagnostics
{
    private const TABLES = [
        'products', 'inventory_movements', 'users', 'categories', 'suppliers',
        'product_audits', 'inventory_counts', 'purchase_orders', 'purchase_order_items',
        'purchase_order_receipts', 'purchase_order_receipt_items', 'supplier_deliveries',
        'supplier_delivery_items', 'supplier_delivery_events', 'product_photos',
        'stock_reservations', 'reservation_events', 'receipt_links', 'loss_costs', 'product_cost_history',
        'otp_uses', 'workspace_settings', 'workspace_accesses', 'employee_events', 'failed_accesses',
    ];

    private const COLUMNS = [
        'products' => ['sku', 'name', 'stock', 'minimum_stock', 'buy_price', 'sale_price'],
        'inventory_movements' => ['product_id', 'quantity', 'type', 'stock_before', 'stock_after', 'request_id', 'receipt_line_id'],
        'stock_reservations' => ['product_id', 'quantity', 'state', 'revision', 'delivered'],
        'reservation_events' => ['reservation_id', 'actor', 'action', 'units'],
        'receipt_links' => ['line_id', 'movement_id', 'actor', 'created_at'],
        'loss_costs' => ['movement_id', 'cents'],
        'product_cost_history' => ['product_id', 'cents', 'created_at'],
        'otp_uses' => ['token', 'expires'],
        'purchase_orders' => ['promised_on', 'cancelled_at', 'cancelled_by', 'cancel_reason'],
        'users' => ['username', 'password', 'role', 'is_active', 'auth_version', 'can_move', 'can_count', 'can_report',
            'can_enter', 'can_exit', 'can_write_off', 'can_export_movements', 'can_export_reports', 'can_submit_count'],
        'failed_accesses' => ['username', 'reason', 'created_at'],
        'workspace_settings' => ['id', 'company', 'nit', 'address', 'phone', 'logo'],
        'workspace_accesses' => ['id', 'username', 'role', 'created_at', 'device', 'ended_at', 'end_reason'],
    ];

    public function inspect(bool $full = false): array
    {
        $checks = [];
        $pending = [];
        $missing = [];
        $columns = [];
        $settingsAvailable = false;
        $stage = 'Conexión SQLite';

        try {
            $db = DB::connection();
            $tables = $db->table('sqlite_master')->where('type', 'table')->pluck('name')->all();
            $checks[$stage] = true;

            $stage = 'Migraciones al día';
            $migrations = config('database.migrations.table', 'migrations');
            $installed = in_array($migrations, $tables, true);
            $ran = $installed ? $db->table($migrations)->pluck('migration')->all() : [];
            $files = app('migrator')->getMigrationFiles(database_path('migrations'));
            $pending = array_values(array_diff(array_keys($files), $ran));
            $checks[$stage] = $installed && $files !== [] && $pending === [];

            $missing = array_values(array_diff(self::TABLES, $tables));
            $checks['Tablas del inventario'] = $missing === [];
            $stage = 'Columnas esenciales';
            $fields = $db->table('sqlite_master as tables')
                ->crossJoin(DB::raw('pragma_table_info(tables.name) as fields'))
                ->where('tables.type', 'table')
                ->whereIn('tables.name', array_keys(self::COLUMNS))
                ->get(['tables.name as source', 'fields.name as field'])
                ->groupBy('source');
            foreach (self::COLUMNS as $table => $expected) {
                $names = $fields->get($table, collect())->pluck('field')->all();
                foreach (array_diff($expected, $names) as $field) {
                    $columns[] = $table.'.'.$field;
                }
            }
            $checks[$stage] = $columns === [];
            $settingsAvailable = $fields->has('workspace_settings') && $fields->has('workspace_accesses')
                && ! preg_grep('/^workspace_settings\.|^workspace_accesses\.(id|username|role|created_at)$/', $columns);

            $stage = 'Claves foráneas activas';
            $checks[$stage] = (int) $db->scalar('PRAGMA foreign_keys') === 1;
            if ($full) {
                $stage = 'Registro automático de costos y bajas';
                $checks[$stage] = $db->table('sqlite_master')->where('type', 'trigger')
                    ->whereIn('name', ['wm_initial_cost', 'wm_changed_cost', 'wm_loss_cost'])->count() === 3;
                $stage = 'Protección de unidades reservadas';
                $checks[$stage] = $db->table('sqlite_master')->where('type', 'trigger')
                    ->whereIn('name', ['wm_reserved_floor', 'wm_reservation_initial', 'wm_reservation_transition'])->count() === 3;
                $stage = 'Excel disponible con DOM y zlib';
                $checks[$stage] = extension_loaded('dom') && function_exists('gzinflate');
                $stage = 'Integridad del archivo SQLite';
                $checks[$stage] = $db->scalar('PRAGMA integrity_check(1)') === 'ok';
                $stage = 'Relaciones entre registros';
                $checks[$stage] = $db->selectOne('SELECT 1 FROM pragma_foreign_key_check LIMIT 1') === null;
            }
        } catch (Throwable) {
            // Do not disclose exception text, bindings or local paths.
            $checks[$stage] = false;
        }

        $healthy = ! in_array(false, $checks, true);

        return compact('healthy', 'settingsAvailable', 'checks', 'pending', 'missing', 'columns');
    }
}
