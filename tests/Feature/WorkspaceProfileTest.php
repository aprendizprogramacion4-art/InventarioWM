<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceProfileTest extends TestCase
{
    use RefreshDatabase;

    // A 1x1 JPEG keeps the upload test independent of the optional GD extension.
    private const PHOTO = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';

    public function test_admin_can_set_a_private_photo_change_the_display_name_and_restore_the_defaults(): void
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin-prueba']);
        $this->postJson(route('profile.update'), [
            'display_name' => 'Ángela Márquez',
            'photo' => UploadedFile::fake()->createWithContent('perfil.jpg', base64_decode(self::PHOTO)),
        ])->assertOk()->assertJson(['name' => 'Ángela Márquez', 'initials' => 'ÁM', 'photo' => self::PHOTO])
            ->assertSessionHas('inventory_username', 'admin-prueba');

        $this->postJson(route('profile.update'), ['display_name' => 'Ana & Luis'])
            ->assertOk()->assertJsonPath('photo', self::PHOTO);
        $this->get(route('dashboard'))->assertOk()->assertSee('Ana & Luis')
            ->assertSee('data:image/jpeg;base64,'.self::PHOTO, false);
        $this->postJson(route('profile.update'), ['display_name' => '', 'remove_photo' => true])
            ->assertOk()->assertJson(['name' => 'admin-prueba', 'initials' => 'AP', 'photo' => null]);
        $this->assertEmpty(Storage::disk('local')->allFiles('profiles'));
    }

    public function test_employee_sees_registered_name_and_cannot_change_another_profile_or_their_identity(): void
    {
        $employee = $this->signInAs('employee');
        $this->get(route('dashboard'))->assertOk()->assertSee('Lucía García')->assertSee('Empleado')
            ->assertDontSee('Órdenes de compra');

        $this->postJson(route('profile.update'), [
            'display_name' => 'Luci', 'role' => 'admin', 'user_id' => 999, 'username' => 'admin',
        ])->assertOk()->assertJsonPath('name', 'Luci')
            ->assertSessionHas('inventory_username', $employee->username)->assertSessionHas('inventory_role', 'employee');

        $this->assertSame('Lucía García', $employee->refresh()->name);
        $this->get(route('dashboard'))->assertSee('>Luci</bdi>', false);
        $this->postJson(route('supplier.profile.update'), ['display_name' => 'Otra cuenta'])->assertForbidden();
        $this->post(route('logout'));
        $this->withSession(['admin_authenticated' => true])->get(route('dashboard'))->assertDontSee('>Luci</bdi>', false);
        $this->assertCount(1, Storage::disk('local')->allFiles('profiles'));
        $this->delete(route('users.destroy', $employee), ['record_version' => $employee->auth_version])
            ->assertRedirect(route('users.index'));
        $this->assertEmpty(Storage::disk('local')->allFiles('profiles'));
    }

    public function test_supplier_can_only_save_inside_their_portal_while_the_account_is_active(): void
    {
        $supplier = $this->signInAs('supplier');
        $this->get(route('supplier.dashboard'))->assertOk()->assertSee('Lucía García')
            ->assertSee(route('supplier.profile.update'))->assertDontSee('Entradas y salidas');

        $this->postJson(route('profile.update'), ['display_name' => 'Otra cuenta'])
            ->assertRedirect(route('supplier.dashboard'));
        $this->assertEmpty(Storage::disk('local')->allFiles('profiles'));
        $this->postJson(route('supplier.profile.update'), ['display_name' => 'Mis entregas WM'])->assertOk();
        $this->get(route('supplier.dashboard'))->assertSee('Mis entregas WM');

        $supplier->update(['is_active' => false]);
        $this->postJson(route('supplier.profile.update'), ['display_name' => 'Sin acceso'])->assertRedirect(route('login'));
    }

    public function test_guests_and_invalid_profile_data_cannot_write_files(): void
    {
        foreach (['profile.update', 'supplier.profile.update'] as $route) {
            $this->postJson(route($route), ['display_name' => 'Invitado'])->assertRedirect(route('login'));
        }
        $this->withSession(['admin_authenticated' => true]);
        $this->postJson(route('profile.update'), [
            'display_name' => str_repeat('A', 121),
            'photo' => UploadedFile::fake()->createWithContent('foto.jpg', 'Texto'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['display_name', 'photo']);
        $this->postJson(route('profile.update'), [
            'display_name' => 'Nombre',
            'photo' => UploadedFile::fake()->createWithContent('foto.jpg', base64_decode(self::PHOTO))->size(257),
        ])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertEmpty(Storage::disk('local')->allFiles('profiles'));
    }

    private function signInAs(string $role): User
    {
        $account = User::create([
            'name' => 'Lucía García',
            'username' => 'cuenta.'.$role,
            'password' => 'clave-de-prueba',
            'role' => $role,
            'is_active' => true,
            'supplier_id' => $role === 'supplier' ? Supplier::create(['name' => 'Empaque'])->id : null,
        ]);
        $this->post(route('login.store'), [
            'username' => $account->username, 'password' => 'clave-de-prueba',
        ])->assertSessionHas('inventory_role', $role);

        return $account;
    }
}
