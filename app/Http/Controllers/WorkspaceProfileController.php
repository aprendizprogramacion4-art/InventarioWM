<?php

namespace App\Http\Controllers;

use App\Services\WorkspaceProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceProfileController extends Controller
{
    public function __invoke(Request $request, WorkspaceProfile $profile): JsonResponse
    {
        $data = $request->validate([
            'expiry_days' => ['sometimes', 'integer', 'between:1,365'],
            'columns_present' => ['sometimes', 'accepted'],
            'hidden_columns' => ['sometimes', 'array', 'list', 'max:4'],
            'hidden_columns.*' => ['string', 'distinct', 'in:source,state,cost,price'],
            'area' => ['sometimes', 'nullable', 'string', 'max:48'],
            'reading' => ['sometimes', 'string', 'in:standard,large'],
            'indicators' => ['sometimes', 'string', 'in:all,units,summary'],
            'days' => ['sometimes', 'integer', 'in:7,30,90'],
            'display_name' => ['present', 'nullable', 'string', 'max:120'],
            'photo' => ['sometimes', 'file', 'max:256', 'mimetypes:image/jpeg', 'dimensions:max_width=256,max_height=256'],
            'remove_photo' => ['sometimes', 'boolean'],
        ], [
            'expiry_days.*' => 'Escribe un plazo entre 1 y 365 días.',
            'display_name.*' => 'Escribe un nombre de hasta 120 caracteres.',
            'photo.*' => 'No se pudo guardar la foto. Elige otra imagen.',
        ]);

        if (! $profile->save($data['display_name'], $request->file('photo'), $request->boolean('remove_photo'), $data)) {
            return response()->json(['message' => 'No se pudo guardar el perfil. Inténtalo de nuevo.'], 500);
        }

        return response()->json($profile->read())->header('Cache-Control', 'private, no-store');
    }
}
