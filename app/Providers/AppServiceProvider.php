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
        $threshold = config('inventory.slow_query_ms');
        DB::listen(function (QueryExecuted $event) use (&$queries, &$elapsed, &$slow, $threshold) {
            $queries++;
            $elapsed += $event->time;
            if ($event->time >= $threshold && count($slow) < 10) {
                $source = null;
                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40) as $frame) {
                    $file = $frame['file'] ?? '';
                    if ($file !== __FILE__ && str_starts_with($file, app_path().DIRECTORY_SEPARATOR)) {
                        $source = basename($file).'#'.$frame['line'];
                        break;
                    }
                }
                $slow[] = ['source' => $source, 'ms' => $event->time];
            }
        });

        $this->app->terminating(function () use ($start, &$queries, &$elapsed, &$slow) {
            Log::info('inventory.profile', [
                'route' => request()->route()?->getName(),
                'ms' => round((hrtime(true) - $start) / 1e6, 2),
                'peak_mib' => round(memory_get_peak_usage(true) / 1048576, 2),
                'queries' => $queries,
                'db_ms' => round($elapsed, 2),
                'slow' => $slow,
            ]);
        });
    }
}
