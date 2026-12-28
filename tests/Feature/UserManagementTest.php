<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_log_in_and_access_inventory_operations(): void
    {
        User::create([
            'name' => 'Empleado de prueba',
            'username' => 'employee.one',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'username' => 'employee.one',
            'password' => 'employee-secret',
        ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('inventory_role', 'employee')
            ->assertSessionHas('inventory_auth_version', 1)
            ->assertSessionMissing('admin_authenticated');

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('movements.index'))->assertOk();
        $this->get(route('reports.index'))->assertOk();
    }

    public function test_employee_cannot_manage_products_or_users(): void
    {
        $employee = User::create([
            'name' => 'Empleado de prueba',
            'username' => 'employee.two',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => 'employee.two',
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ]);

        $this->post(route('products.store'), [
            'name' => 'Producto no autorizado',
            'stock' => 0,
            'minimum_stock' => 1,
            'buy_price' => 100,
            'sale_price' => 150,
        ])->assertForbidden();

        $this->get(route('users.index'))->assertForbidden();
        $this->patch(route('users.status', $employee))->assertForbidden();
        $this->assertDatabaseMissing('products', ['name' => 'Producto no autorizado']);
    }

    public function test_employee_can_register_a_movement_and_the_username_is_audited(): void
    {
        $employee = User::create([
            'name' => 'Empleado auditor',
            'username' => 'employee.audit',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Producto de empleado',
            'category' => 'Pruebas',
            'stock' => 4,
            'minimum_stock' => 1,
            'buy_price' => 100,
            'sale_price' => 150,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => 'employee.audit',
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ])->post(route('movements.store'), [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => 3,
            'notes' => 'Ingreso registrado por empleado',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 7]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'created_by' => 'employee.audit',
            'quantity' => 3,
            'stock_before' => 4,
            'stock_after' => 7,
        ]);
    }

    public function test_admin_can_create_an_employee_account_with_a_hashed_password(): void
    {
        $this->withSession(['admin_authenticated' => true])
            ->post(route('users.store'), [
                'name' => 'Nuevo empleado',
                'username' => 'new_employee',
                'password' => 'employee-secret',
                'password_confirmation' => 'employee-secret',
            ])
            ->assertRedirect(route('users.index'));

        $user = User::where('username', 'new_employee')->firstOrFail();

        $this->assertSame('employee', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('employee-secret', $user->password));
        $this->assertNotSame('employee-secret', $user->password);
    }

    public function test_admin_can_update_employee_details_and_reset_password_without_changing_privileges(): void
    {
        $employee = User::create([
            'name' => 'Empleado anterior',
            'username' => 'employee.old',
            'password' => 'old-password',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('users.update', $employee), [
                'record_version' => $employee->auth_version,
                'name' => 'Empleado actualizado',
                'username' => 'employee.new',
                'password' => 'new-password-2026',
                'password_confirmation' => 'new-password-2026',
                'role' => 'admin',
                'is_active' => false,
                'auth_version' => 999,
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status');

        $updated = $employee->fresh();

        $this->assertSame('Empleado actualizado', $updated->name);
        $this->assertSame('employee.new', $updated->username);
        $this->assertSame('employee', $updated->role);
        $this->assertTrue($updated->is_active);
        $this->assertSame(2, $updated->auth_version);
        $this->assertTrue(Hash::check('new-password-2026', $updated->password));
        $this->assertFalse(Hash::check('old-password', $updated->password));
    }

    public function test_admin_can_edit_employee_without_replacing_existing_password(): void
    {
        $employee = User::create([
            'name' => 'Empleado',
            'username' => 'employee.profile',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $originalHash = $employee->password;

        $this->withSession(['admin_authenticated' => true])
            ->put(route('users.update', $employee), [
                'record_version' => $employee->auth_version,
                'name' => 'Nombre corregido',
                'username' => 'employee.profile',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('users.index'));

        $updated = $employee->fresh();

        $this->assertSame('Nombre corregido', $updated->name);
        $this->assertSame($originalHash, $updated->password);
        $this->assertSame(2, $updated->auth_version);
    }

    public function test_employee_username_must_remain_unique_when_updating(): void
    {
        $employee = User::create([
            'name' => 'Empleado A',
            'username' => 'employee.a',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);
        User::create([
            'name' => 'Empleado B',
            'username' => 'employee.b',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('users.update', $employee), [
                'record_version' => $employee->auth_version,
                'name' => 'Empleado A',
                'username' => 'employee.b',
            ])
            ->assertSessionHasErrors('username');

        $this->assertDatabaseHas('users', ['id' => $employee->id, 'username' => 'employee.a']);
    }

    public function test_admin_cannot_assign_the_configured_administrator_username_to_an_employee(): void
    {
        config(['inventory.admin_username' => 'admin']);

        $employee = User::create([
            'name' => 'Empleado',
            'username' => 'employee.admin-check',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('users.update', $employee), [
                'record_version' => $employee->auth_version,
                'name' => 'Empleado',
                'username' => 'admin',
            ])
            ->assertSessionHasErrors('username');

        $this->assertDatabaseHas('users', ['id' => $employee->id, 'username' => 'employee.admin-check']);
    }

    public function test_password_reset_requires_confirmation_and_minimum_length(): void
    {
        $employee = User::create([
            'name' => 'Empleado',
            'username' => 'employee.password-check',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $originalHash = $employee->password;

        $this->withSession(['admin_authenticated' => true])
            ->put(route('users.update', $employee), [
                'record_version' => $employee->auth_version,
                'name' => 'Empleado',
                'username' => 'employee.password-check',
                'password' => 'short',
                'password_confirmation' => 'different',
            ])
            ->assertSessionHasErrors('password');

        $this->assertSame($originalHash, $employee->fresh()->password);
    }

    public function test_old_employee_session_is_invalidated_after_account_update(): void
    {
        $employee = User::create([
            'name' => 'Empleado con sesión',
            'username' => 'employee.session',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->put(route('users.update', $employee), [
                'record_version' => $employee->auth_version,
                'name' => 'Empleado actualizado',
                'username' => 'employee.session',
            ])
            ->assertRedirect(route('users.index'));

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => 1,
        ])->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('inventory_authenticated')
            ->assertSessionHasErrors('username');
    }

    public function test_employee_cannot_open_or_update_employee_accounts(): void
    {
        $employee = User::create([
            'name' => 'Empleado propietario',
            'username' => 'employee.owner',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $otherEmployee = User::create([
            'name' => 'Otro empleado',
            'username' => 'employee.other',
            'password' => 'original-password',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $employee->id,
            'inventory_username' => $employee->username,
            'inventory_auth_version' => $employee->auth_version,
        ]);

        $this->get(route('users.edit', $otherEmployee))->assertForbidden();
        $this->put(route('users.update', $otherEmployee), [
            'name' => 'Intento no autorizado',
            'username' => 'employee.other',
        ])->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $otherEmployee->id, 'name' => 'Otro empleado']);
    }

    public function test_inactive_employee_cannot_log_in(): void
    {
        User::create([
            'name' => 'Empleado inactivo',
            'username' => 'inactive.employee',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'username' => 'inactive.employee',
            'password' => 'employee-secret',
        ])->assertSessionHasErrors(['username' => 'Usuario deshabilitado.'])
            ->assertSessionMissing('inventory_authenticated');

        $this->assertDatabaseMissing('workspace_accesses', ['username' => 'inactive.employee']);

        $page = $this->get(route('login'))
            ->assertSee('Usuario deshabilitado.')
            ->assertDontSee('Revisa los datos de acceso.')
            ->assertDontSee('Usuario o contraseña incorrectos.');

        $this->assertSame(1, substr_count($page->getContent(), 'Usuario deshabilitado.'));

        $this->post(route('login.store'), [
            'username' => 'inactive.employee',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.'])
            ->assertSessionMissing('inventory_authenticated');

        User::where('username', 'inactive.employee')->update(['is_active' => true]);

        $this->post(route('login.store'), [
            'username' => 'inactive.employee',
            'password' => 'employee-secret',
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas('inventory_authenticated', true);
    }

    public function test_employee_cannot_delete_another_user(): void
    {
        $user = User::create([
            'name' => 'Empleado',
            'username' => 'employee.three',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $actor = User::create([
            'name' => 'Empleado solicitante',
            'username' => 'employee.actor',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_user_id' => $actor->id,
            'inventory_auth_version' => $actor->auth_version,
        ])->delete(route('users.destroy', $user))->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_admin_can_deactivate_and_reactivate_an_employee_account(): void
    {
        $employee = User::create([
            'name' => 'Empleado administrado',
            'username' => 'employee.toggle',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->patch(route('users.status', $employee), ['record_version' => 1])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'is_active' => false,
            'auth_version' => 2,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->patch(route('users.status', $employee), ['record_version' => 2])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'is_active' => true,
            'auth_version' => 3,
        ]);
    }

    public function test_deactivated_employee_session_is_invalidated_on_the_next_request(): void
    {
        $employee = User::create([
            'name' => 'Empleado desactivado',
            'username' => 'employee.disabled',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession([
            'inventory_authenticated' => true,
            'inventory_role' => 'employee',
            'inventory_username' => $employee->username,
            'inventory_user_id' => $employee->id,
            'inventory_auth_version' => $employee->auth_version,
        ]);

        $employee->update(['is_active' => false]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('inventory_authenticated')
            ->assertSessionHasErrors(['username' => 'Usuario deshabilitado.']);
    }

    public function test_directory_filters_literal_usernames_and_keeps_stable_pages(): void
    {
        $this->withSession(['admin_authenticated' => true]);
        $password = Hash::make('employee-password');
        foreach (range(1, 18) as $number) {
            User::create([
                'name' => 'Operador',
                'username' => $number === 18 ? 'teamX18' : 'team_'.$number,
                'role' => 'employee',
                'password' => $password,
                'is_active' => $number !== 17,
            ]);
        }

        $filters = ['q' => 'team_', 'state' => 'active'];
        $first = $this->get(route('users.index', $filters))->assertOk()
            ->assertSee('16 resultados')->assertSee('Página 1 de 2')
            ->assertDontSee('team_16')->assertDontSee('teamX18')
            ->assertSee('name="record_version"', false);
        $users = $first->viewData('users');
        $this->assertCount(15, $users);
        $this->assertArrayNotHasKey('password', $users->first()->getAttributes());

        $this->get($users->nextPageUrl())->assertOk()
            ->assertSee('team_16')->assertDontSee('team_17')->assertDontSee('teamX18');
        $this->get(route('users.index', ['q' => 'Operador', 'state' => 'inactive']))
            ->assertOk()->assertSee('team_17')->assertDontSee('team_16');
        $this->get(route('users.index', ['q' => '%']))->assertOk()->assertSee('No hay coincidencias');
        $this->get(route('users.index', ['page' => 7]))->assertRedirect(route('users.index', ['page' => 2]));
    }

    public function test_directory_rejects_malformed_filters_and_non_string_login(): void
    {
        $this->postJson(route('login.store'), ['username' => ['invalid'], 'password' => 'secret'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');

        $this->withSession(['admin_authenticated' => true])
            ->getJson(route('users.index', ['q' => ['bad'], 'state' => 'all', 'page' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors(['q', 'state', 'page']);
    }

    public function test_duplicate_status_change_and_stale_edit_or_delete_are_rejected(): void
    {
        $user = User::create([
            'name' => 'Cuenta original',
            'username' => 'original',
            'password' => 'employee-password',
            'role' => 'employee',
            'is_active' => true,
        ]);
        $this->withSession(['admin_authenticated' => true]);
        $version = ['record_version' => 1];
        $this->patch(route('users.status', $user))->assertSessionHasErrors('record_version');
        $this->patch(route('users.status', $user), $version)->assertRedirect(route('users.index'))
            ->assertSessionHas('notice_level', 'warning');
        $this->patch(route('users.status', $user), $version)->assertSessionHasErrors('user');
        $this->put(route('users.update', $user), $version + [
            'name' => 'Nombre obsoleto',
            'username' => 'original',
        ])->assertSessionHasErrors('user');
        $this->delete(route('users.destroy', $user), $version)->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Cuenta original',
            'is_active' => false,
            'auth_version' => 2,
        ]);

        $this->delete(route('users.destroy', $user), ['record_version' => 2])
            ->assertRedirect(route('users.index'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
