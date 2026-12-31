<?php

namespace App\Services;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockWrite
{
    public static function run(Closure $operation, bool $movement = false): mixed
    {
        $level = DB::transactionLevel();
        $attempt = 0;
        while (true) {
            try {
                return DB::transaction($operation);
            } catch (QueryException $error) {
                // Retry only SQLite BUSY/LOCKED writes after a full rollback.
                $code = ((int) ($error->errorInfo[1] ?? 0)) & 255;
                if (DB::getDriverName() !== 'sqlite' || ! in_array($code, [5, 6], true)
                    || DB::transactionLevel() !== $level) {
                    throw $error;
                }
                if ($level > 0 || $attempt >= 3) {
                    $message = 'Otra operación está actualizando el inventario. Revisa el saldo y vuelve a intentar.';
                    if ($movement) {
                        return $message;
                    }

                    throw ValidationException::withMessages(['revision' => $message]);
                }
                usleep(20000 * (1 << $attempt));
                $attempt++;
            }
        }
    }
}
