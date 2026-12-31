<?php

namespace App\Providers;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (! config('inventory.profile') || ! $this->app->environment('local') || $this->app->runningInConsole()) {
            return;
        }

        $start = hrtime(true);
        $queries = 0;
        $elapsed = 0;
        $slow = [];
        $patterns = [];
        $threshold = config('inventory.slow_query_ms');
        DB::listen(function (QueryExecuted $event) use (&$queries, &$elapsed, &$slow, &$patterns, $threshold) {
            $queries++;
            $elapsed += $event->time;
            $id = substr(hash('sha256', $event->sql), 0, 16);
            $tracked = isset($patterns[$id]) || count($patterns) < 250;
            $first = $tracked && ! isset($patterns[$id]);
            $isSlow = $event->time >= $threshold && count($slow) < 10;
            if ($first || $isSlow) {
                $source = null;
                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40) as $frame) {
                    $file = $frame['file'] ?? '';
                    if ($file !== __FILE__ && str_starts_with($file, app_path().DIRECTORY_SEPARATOR)) {
                        $source = basename($file).'#'.$frame['line'];
                        break;
                    }
                }
                if ($isSlow) {
                    $slow[] = ['source' => $source, 'ms' => $event->time, 'id' => $id];
                }
                if ($first) {
                    $patterns[$id] = ['source' => $source, 'count' => 0, 'ms' => 0];
                }
            }
            if ($tracked) {
                $patterns[$id]['count']++;
                $patterns[$id]['ms'] += $event->time;
            }
        });

        $this->app->terminating(function () use ($start, &$queries, &$elapsed, &$slow, &$patterns) {
            Log::info('inventory.profile', [
                'route' => request()->route()?->getName(),
                'ms' => round((hrtime(true) - $start) / 1e6, 2),
                'peak_mib' => round(memory_get_peak_usage(true) / 1048576, 2),
                'queries' => $queries,
                'db_ms' => round($elapsed, 2),
                'slow' => $slow,
                'repeated' => collect($patterns)->where('count', '>=', 3)->sortByDesc('ms')->take(10)->all(),
            ]);
        });
    }
}
