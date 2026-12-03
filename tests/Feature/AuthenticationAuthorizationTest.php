<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_log_in_with_username_surrounded_by_spaces(): void
    {
        $user = User::create([
            'name' => 'Empleado de prueba',
            'username' => 'worker-01',
            'password' => Hash::make('ClaveSegura123'),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'username' => ' worker-01 ',
            'password' => 'ClaveSegura123',
        ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('inventory_authenticated', true)
            ->assertSessionHas('inventory_role', 'employee')
            ->assertSessionHas('inventory_user_id', $user->id)
            ->assertSessionHas('inventory_auth_version', $user->auth_version)
            ->assertSessionMissing('admin_authenticated');
    }

    public function test_inactive_employee_cannot_log_in(): void
    {
        User::create([
            'name' => 'Empleado inactivo',
            'username' => 'worker-disabled',
            'password' => Hash::make('ClaveSegura123'),
            'role' => 'employee',
            'is_active' => false,
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'username' => 'worker-disabled',
                'password' => 'ClaveSegura123',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username')
            ->assertSessionMissing('inventory_authenticated');
    }

    public function test_employee_cannot_open_administrator_user_management(): void
    {
        $user = User::create([
            'name' => 'Empleado activo',
            'username' => 'worker-active',
            'password' => Hash::make('ClaveSegura123'),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $user->id,
            'inventory_username' => $user->username,
            'inventory_auth_version' => $user->auth_version,
        ])
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_employee_cannot_create_products(): void
    {
        $user = User::create([
            'name' => 'Empleado sin privilegios',
            'username' => 'worker-no-products',
            'password' => Hash::make('ClaveSegura123'),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $user->id,
            'inventory_username' => $user->username,
            'inventory_auth_version' => $user->auth_version,
        ])
            ->post(route('products.store'), [])
            ->assertForbidden();
    }

    public function test_deactivated_employee_session_is_invalidated_on_next_request(): void
    {
        $user = User::create([
            'name' => 'Empleado que será desactivado',
            'username' => 'worker-revoked',
            'password' => Hash::make('ClaveSegura123'),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $user->update(['is_active' => false]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $user->id,
            'inventory_username' => $user->username,
            'inventory_auth_version' => $user->auth_version,
        ])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username')
            ->assertSessionMissing('inventory_authenticated')
            ->assertSessionMissing('inventory_user_id');
    }

    public function test_employee_creation_does_not_accept_privilege_fields_from_request(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->post(route('users.store'), [
                'name' => 'Usuario creado desde formulario',
                'username' => 'new-worker',
                'password' => 'ClaveSegura123',
                'password_confirmation' => 'ClaveSegura123',
                'role' => 'admin',
                'is_active' => false,
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', [
            'username' => 'new-worker',
            'role' => 'employee',
            'is_active' => true,
        ]);
    }
}
