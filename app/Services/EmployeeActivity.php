<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EmployeeActivity
{
    public const LABELS = [
        'created' => 'Creación de cuenta',
        'updated' => 'Edición de cuenta',
        'password' => 'Restablecimiento de contraseña',
        'enabled' => 'Activación',
        'disabled' => 'Desactivación',
        'revoked' => 'Cierre de sesiones',
        'deleted' => 'Eliminación de cuenta',
    ];

    public static function record(string $action, Closure $write, ?string $newUsername = null): bool
    {
        try {
            return DB::transaction(function () use ($action, $write, $newUsername): bool {
                $employee = $write();
                if (! $employee instanceof User) {
                    return false;
                }

                DB::table('employee_events')->insert([
                    'actor' => session('inventory_username') ?: (config('inventory.admin_username') ?: 'admin'),
                    'action' => $action,
                    'employee_id' => $employee->getKey(),
                    'username' => $newUsername ?? $employee->username,
                    'previous_username' => $newUsername !== null && $newUsername !== $employee->username ? $employee->username : null,
                    'created_at' => now(),
                ]);

                return true;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! in_array($action, ['created', 'updated', 'password'], true)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['username' => 'Este nombre de usuario ya está en uso.']);
        } catch (QueryException $exception) {
            Log::error('Employee operation failed', ['operation' => $action, 'sql_state' => $exception->getCode()]);

            throw ValidationException::withMessages(['user' => 'No se pudo guardar la operación y su historial. Actualiza la página y vuelve a intentarlo.']);
        }
    }
}
