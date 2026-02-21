<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthorizationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('base.access', 'web');
        Permission::findOrCreate('user.view', 'web');

        Role::findOrCreate('user', 'web')->syncPermissions(['base.access']);
        Role::findOrCreate('admin', 'web')->syncPermissions(['base.access', 'user.view']);
    }

    public function test_user_without_permission_cannot_access_admin_user_list(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $user->assignRole('user');

        $token = $user->createToken('web', ['base.access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }

    public function test_admin_with_permission_can_access_admin_user_list(): void
    {
        $admin = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $token = $admin->createToken('web', ['base.access', 'user.view'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
