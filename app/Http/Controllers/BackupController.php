<?php

namespace App\Http\Controllers;

use FilesystemIterator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;
use Throwable;

class BackupController extends Controller
{
    public function index(): View
    {
        abort_if(app()->environment('inventory-test'), 403);
        $directory = config('inventory.backup_directory');
        $copies = [];
        $unavailable = false;
        try {
            if (is_dir($directory)) {
                foreach (new FilesystemIterator($directory) as $file) {
                    $name = $file->getFilename();
                    if (! preg_match('/^inventariowm_\d{8}_\d{6}_\d{6}_[a-f0-9]{16}\.sqlite$/D', $name)
                        || $file->isLink() || ! $file->isFile()) {
                        continue;
                    }
                    $copies[$name] = ['date' => date('d/m/Y H:i:s', $file->getMTime()), 'bytes' => $file->getSize()];
                }
            }
        } catch (Throwable) {
            $unavailable = true;
        }
        krsort($copies);

        return view('settings.backups', compact('copies', 'unavailable'));
    }

    public function store(): RedirectResponse
    {
        abort_if(app()->environment('inventory-test'), 403);
        try {
            $success = Artisan::call('inventory:backup') === 0;
        } catch (Throwable) {
            $success = false;
        }

        if (! $success) {
            return back()->withErrors(['backup' => 'No se pudo verificar la copia. Revisa la base SQLite, el espacio y los permisos del directorio privado.']);
        }

        return redirect()->route('backups.index')->with('status', 'Copia de seguridad creada y verificada.');
    }
}
