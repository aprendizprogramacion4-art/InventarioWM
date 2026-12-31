<?php

namespace App\Http\Controllers;

use App\Services\InventoryDiagnostics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WorkspaceSettingsController extends Controller
{
    public function diagnostics(InventoryDiagnostics $diagnostics): Response
    {
        return response()->view('settings.diagnostics', $diagnostics->inspect())
            ->header('Cache-Control', 'private, no-store');
    }

    public function edit(InventoryDiagnostics $diagnostics): View|RedirectResponse
    {
        $result = $diagnostics->inspect();
        if (! $result['settingsAvailable']) {
            return redirect()->route('settings.diagnostics');
        }

        $filter = request()->validate(['sessions' => ['sometimes', 'string', 'in:all,open,closed']])['sessions'] ?? 'all';
        $canFilter = ! in_array('workspace_accesses.ended_at', $result['columns'], true);
        if (! $canFilter) {
            $filter = 'all';
        }
        $accesses = DB::table('workspace_accesses');
        if ($filter === 'open') {
            $accesses->whereNull('ended_at');
        } elseif ($filter === 'closed') {
            $accesses->whereNotNull('ended_at');
        }

        return view('settings.workspace', [
            'sessionFilter' => $filter, 'canFilter' => $canFilter,
            'healthy' => $result['healthy'],
            'settings' => DB::table('workspace_settings')->find(1),
            'accesses' => $accesses->orderByDesc('id')->simplePaginate(20)->appends(['sessions' => $filter])->fragment('accesses'),
        ]);
    }

    public function revoke(Request $request, int $access): RedirectResponse
    {
        $current = (int) $request->session()->get('workspace_access_id');
        abort_if(! $current || $current === $access, 403);
        $updated = DB::table('workspace_accesses')->where('id', $access)
            ->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'revoked']);

        return redirect()->route('settings.edit')->with('status', $updated
            ? 'Acceso revocado. El dispositivo deberá identificarse en su próxima solicitud.'
            : 'Ese acceso ya no está abierto.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company' => ['required', 'string', 'max:100'],
            'nit' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'logo' => ['nullable', 'prohibited_if:remove_logo,1', 'file', 'max:256', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=1000,max_height=1000'],
            'remove_logo' => ['sometimes', 'boolean'],
        ], [
            'company.required' => 'Escribe el nombre de la empresa.',
            'company.max' => 'El nombre admite hasta 100 caracteres.',
            'nit.max' => 'El NIT admite hasta 32 caracteres.',
            'address.max' => 'La dirección admite hasta 150 caracteres.',
            'phone.max' => 'El teléfono admite hasta 40 caracteres.',
            'logo.prohibited_if' => 'Elige entre subir un logotipo o quitar el actual.',
            'logo.max' => 'El logotipo no debe superar 256 KB.',
            'logo.mimetypes' => 'Usa una imagen PNG, JPG o WebP.',
            'logo.dimensions' => 'La imagen debe medir como máximo 1000 × 1000 píxeles.',
        ]);
        unset($data['logo'], $data['remove_logo']);
        if ($file = $request->file('logo')) {
            $data['logo'] = 'data:'.$file->getMimeType().';base64,'.base64_encode($file->get());
        } elseif ($request->boolean('remove_logo')) {
            $data['logo'] = null;
        }

        DB::table('workspace_settings')->updateOrInsert(['id' => 1], $data);

        return redirect()->route('settings.edit')->with('status', 'Datos de la empresa actualizados.');
    }
}
