<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WorkspaceSettingsController extends Controller
{
    public function edit(): View
    {
        return view('settings.workspace', [
            'settings' => DB::table('workspace_settings')->find(1),
            'accesses' => DB::table('workspace_accesses')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company' => ['required', 'string', 'max:100'],
            'nit' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'logo' => ['nullable', 'file', 'max:256', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=1000,max_height=1000'],
            'remove_logo' => ['sometimes', 'boolean'],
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
