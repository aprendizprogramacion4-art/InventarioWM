<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeActivityTest extends TestCase
{
    use RefreshDatabase;

    private function employee(): User
    {
        return User::create([
            'name' => 'Luis',
            'username' => 'luis.01',
            'password' => 'employee-pass',
            'role' => 'employee',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_revoke_all_sessions_without_disabling_login(): void
    {
        $user = $this->employee();
        $login = ['username' => $user->username, 'password' => 'employee-pass'];
        $this->post(route('login.store'), $login)->assertSessionHas('inventory_authenticated', true);
        $previous = session()->all();
        $this->get(route('users.activity'))->assertForbidden();
        $this->post(route('users.revoke', $user), ['record_version' => 1])->assertForbidden();
        $this->post(route('logout'));

        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin-prueba'])
            ->post(route('users.revoke', $user), ['record_version' => 1])
            ->assertRedirect(route('users.index'));
        $this->post(route('users.revoke', $user), ['record_version' => 1])->assertSessionHasErrors('user');
        $this->assertDatabaseCount('employee_events', 1);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'auth_version' => 2, 'is_active' => true]);
        $this->get(route('users.activity', ['action' => 'revoked']))->assertOk()
            ->assertSee('admin-prueba')->assertSee('luis.01')->assertDontSee('employee-pass')->assertDontSee($user->password);
        $this->get(route('users.activity', ['action' => 'login']))->assertOk()->assertSee('luis.01');
        $this->post(route('logout'));

        $this->withSession($previous)->get(route('dashboard'))->assertRedirect(route('login'))
            ->assertSessionMissing('inventory_authenticated');
        $this->post(route('login.store'), $login)->assertSessionHas('inventory_auth_version', 2);
    }

    public function test_history_keeps_previous_username_and_survives_deletion(): void
    {
        $user = $this->employee();
        $this->withSession(['admin_authenticated' => true])->put(route('users.update', $user), [
            'name' => 'Luis',
            'username' => 'luis.02',
            'record_version' => 1,
        ])->assertSessionHasNoErrors();
        $this->delete(route('users.destroy', $user), ['record_version' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employee_events', [
            'employee_id' => $user->id, 'action' => 'deleted', 'username' => 'luis.02',
        ]);
        $this->get(route('users.activity', ['employee' => 'luis.01']))
            ->assertOk()->assertSee('luis.02')->assertViewHas('events', fn ($events) => $events->count() === 1);
    }

    public function test_account_change_rolls_back_if_history_cannot_be_saved(): void
    {
        $user = $this->employee();
        DB::unprepared("CREATE TRIGGER reject_event BEFORE INSERT ON employee_events BEGIN SELECT RAISE(ABORT, 'unavailable'); END");
        $this->withSession(['admin_authenticated' => true])
            ->patch(route('users.status', $user), ['record_version' => 1])
            ->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'auth_version' => 1, 'is_active' => true]);
        $this->assertDatabaseCount('employee_events', 0);
    }
}
