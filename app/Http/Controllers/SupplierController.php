<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(): View
    {
        return view('suppliers.index', [
            'suppliers' => Supplier::query()->withCount('products')->with('portalUser:id,supplier_id,username,is_active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:suppliers,name'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        Supplier::create($data);

        return redirect()->route('suppliers.index')->with('status', 'Proveedor registrado correctamente.');
    }

    public function edit(Supplier $supplier): View
    {
        return view('suppliers.edit', [
            'supplier' => $supplier,
            'productsCount' => $supplier->products()->count(),
            'portalUser' => $supplier->portalUser,
        ]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('suppliers', 'name')->ignore($supplier->getKey())],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $supplier->update($data);

        return redirect()->route('suppliers.index')->with('status', 'Proveedor actualizado correctamente.');
    }

    public function portalAccess(Request $request, Supplier $supplier): RedirectResponse
    {
        $portalUser = $supplier->portalUser()->first();

        $request->merge([
            'name' => trim((string) $request->input('name', $supplier->contact_name ?: $supplier->name)),
            'username' => trim((string) $request->input('username')),
        ]);

        $usernameRule = Rule::unique('users', 'username');

        if ($portalUser !== null) {
            $usernameRule->ignore($portalUser->getKey());
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required',
                'string',
                'regex:/^[A-Za-z0-9._-]+$/',
                'max:100',
                $usernameRule,
                Rule::notIn([(string) config('inventory.admin_username')]),
            ],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        if ($portalUser !== null) {
            $portalUser->forceFill([
                'name' => $data['name'],
                'username' => $data['username'],
                'password' => Hash::make($data['password']),
                'is_active' => true,
                'auth_version' => (int) $portalUser->auth_version + 1,
            ])->save();
        } else {
            User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'password' => Hash::make($data['password']),
                'role' => 'supplier',
                'supplier_id' => $supplier->id,
                'is_active' => true,
            ]);
        }

        return redirect()->route('suppliers.edit', $supplier)
            ->with('status', $portalUser === null
                ? 'Acceso del proveedor creado correctamente.'
                : 'Acceso actualizado. Las sesiones anteriores del proveedor fueron invalidadas.');
    }

    public function togglePortalAccess(Supplier $supplier): RedirectResponse
    {
        $portalUser = $supplier->portalUser()->first();

        abort_unless($portalUser !== null, 404);

        $portalUser->forceFill([
            'is_active' => $portalUser->is_active ? false : true,
            'auth_version' => (int) $portalUser->auth_version + 1,
        ])->save();

        return redirect()->route('suppliers.edit', $supplier)->with(
            'status',
            $portalUser->is_active
                ? 'Acceso del proveedor activado. Deberá iniciar sesión nuevamente.'
                : 'Acceso del proveedor desactivado. Las sesiones abiertas fueron invalidadas.'
        );
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($supplier->products()->exists() || $supplier->purchaseOrders()->exists() || $supplier->users()->exists()) {
            return back()->withErrors([
                'supplier' => 'No puedes eliminar un proveedor que tiene productos, usuarios u órdenes de compra asociadas.',
            ]);
        }

        $supplier->delete();

        return redirect()->route('suppliers.index')->with('status', 'Proveedor eliminado.');
    }
}
