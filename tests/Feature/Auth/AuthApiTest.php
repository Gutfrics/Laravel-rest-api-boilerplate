<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthApiTest extends TestCase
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

    public function test_user_can_register_and_login(): void
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'StrongPass123!Aa',
            'password_confirmation' => 'StrongPass123!Aa',
            'device_name' => 'jest-client',
        ]);

        $register
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['token', 'access_token', 'refresh_token', 'token_type', 'user'],
            ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'john@example.com',
            'password' => 'StrongPass123!Aa',
            'device_name' => 'jest-client',
        ]);

        $login
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'john@example.com');

        $refreshed = $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => $login->json('data.refresh_token'),
        ]);

        $refreshed
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['access_token', 'refresh_token', 'user'],
            ]);
    }

    public function test_user_with_2fa_must_complete_challenge_before_getting_token(): void
    {
        $user = User::factory()->create([
            'email' => '2fa@example.com',
            'password' => 'StrongPass123!Aa',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('user');

        $token = $user->createToken('test-device', ['base.access'])->plainTextToken;

        $setup = $this->withToken($token)->getJson('/api/v1/auth/2fa/setup');
        $setup->assertOk()->assertJsonPath('success', true);

        $secret = $setup->json('data.secret');

        $otp = app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp($secret);

        $this->withToken($token)
            ->postJson('/api/v1/auth/2fa/enable', ['code' => $otp])
            ->assertOk();

        $challenge = $this->postJson('/api/v1/auth/login', [
            'email' => '2fa@example.com',
            'password' => 'StrongPass123!Aa',
            'device_name' => 'test-device',
        ]);

        $challenge
            ->assertStatus(409)
            ->assertJsonPath('errors.two_factor_required', true);

        $challengeToken = $challenge->json('errors.challenge_token');

        $freshOtp = app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp($secret);

        $this->postJson('/api/v1/auth/2fa/challenge', [
            'challenge_token' => $challengeToken,
            'code' => $freshOtp,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['token', 'token_type', 'user'],
            ]);
    }
}
