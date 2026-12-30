<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AccessHistory
{
    public static function start(Request $request, string $username, string $role): int
    {
        $row = ['username' => $username, 'role' => $role, 'created_at' => now()];
        if (Schema::hasColumn('workspace_accesses', 'device')) {
            $agent = strtolower((string) $request->userAgent());
            $device = match (true) {
                str_contains($agent, 'ipad') => 'iPad',
                str_contains($agent, 'iphone') => 'iPhone',
                str_contains($agent, 'android') => 'Android',
                str_contains($agent, 'windows') => 'Windows',
                str_contains($agent, 'macintosh') => 'Mac',
                str_contains($agent, 'linux') => 'Linux',
                default => 'Dispositivo desconocido',
            };
            $browser = match (true) {
                str_contains($agent, 'edg/') => 'Edge',
                str_contains($agent, 'firefox/'), str_contains($agent, 'fxios/') => 'Firefox',
                str_contains($agent, 'chrome/'), str_contains($agent, 'crios/') => 'Chrome',
                str_contains($agent, 'safari/') => 'Safari',
                default => 'Otro navegador',
            };
            $row['device'] = $device.' · '.$browser;
        }

        return DB::table('workspace_accesses')->insertGetId($row);
    }

    public static function finish(Request $request, string $reason): void
    {
        $id = $request->session()->pull('workspace_access_id');
        if (! $id) {
            return;
        }

        try {
            if (Schema::hasColumn('workspace_accesses', 'ended_at')) {
                DB::table('workspace_accesses')->where('id', $id)
                    ->where('username', $request->session()->get('inventory_username'))
                    ->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => $reason]);
            }
        } catch (Throwable $exception) {
            // An unavailable audit log must never prevent logout.
            report($exception);
        }
    }
}
