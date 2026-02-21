<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\RefreshToken;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRules;
use PragmaRX\Google2FA\Google2FA;

class AuthController extends Controller
{
    use ApiResponse;

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', PasswordRules::default()],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'password' => $data['password'],
        ]);

        $user->assignRole('user');
        event(new Registered($user));

        $tokenPayload = $this->issueTokenPair($user, $data['device_name'] ?? 'web-client');

        return $this->success([
            ...$tokenPayload,
            'user' => new UserResource($user),
            'email_verification_required' => ! $user->hasVerifiedEmail(),
        ], 'Account created', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        /** @var User|null $user */
        $user = User::query()->where('email', Str::lower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return $this->error('Invalid credentials.', 422, [
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $challengeToken = Str::uuid()->toString();

            cache()->put(
                $this->twoFactorChallengeKey($challengeToken),
                ['user_id' => $user->id, 'device_name' => $data['device_name']],
                now()->addMinutes(5)
            );

            return $this->error('Two-factor authentication code required.', 409, [
                'two_factor_required' => true,
                'challenge_token' => $challengeToken,
            ]);
        }

        return $this->success([
            ...$this->issueTokenPair($user, $data['device_name']),
            'user' => new UserResource($user),
        ], 'Login successful');
    }

    public function completeTwoFactorChallenge(Request $request, Google2FA $google2FA): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string'],
            'code' => ['required', 'string', 'min:6', 'max:10'],
        ]);

        $payload = cache()->pull($this->twoFactorChallengeKey($data['challenge_token']));

        if (! is_array($payload) || ! isset($payload['user_id'], $payload['device_name'])) {
            return $this->error('Challenge is invalid or expired.', 422);
        }

        /** @var User|null $user */
        $user = User::query()->find($payload['user_id']);

        if (! $user || ! $user->hasTwoFactorEnabled()) {
            return $this->error('Challenge is invalid or expired.', 422);
        }

        $validTotp = $google2FA->verifyKey((string) $user->two_factor_secret, $data['code']);
        $validRecovery = $user->consumeRecoveryCode($data['code']);

        if (! $validTotp && ! $validRecovery) {
            return $this->error('Invalid two-factor code.', 422, [
                'code' => ['The provided two-factor code is invalid.'],
            ]);
        }

        return $this->success([
            ...$this->issueTokenPair($user, $payload['device_name']),
            'user' => new UserResource($user),
        ], 'Login successful');
    }

    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate([
            'refresh_token' => ['required', 'string', 'min:40'],
        ]);

        $tokenHash = hash('sha256', $data['refresh_token']);

        /** @var RefreshToken|null $refreshToken */
        $refreshToken = RefreshToken::query()->where('token_hash', $tokenHash)->first();

        if (! $refreshToken || ! $refreshToken->isActive()) {
            return $this->error('Invalid or expired refresh token.', 401);
        }

        $user = $refreshToken->user;

        if (! $user instanceof User) {
            return $this->error('Invalid refresh token.', 401);
        }

        $refreshToken->update(['revoked_at' => now()]);

        return $this->success([
            ...$this->issueTokenPair($user, $refreshToken->device_name),
            'user' => new UserResource($user),
        ], 'Token refreshed successfully');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $status = Password::sendResetLink(['email' => Str::lower($data['email'])]);

        if ($status !== Password::RESET_LINK_SENT) {
            return $this->error(__($status), 422);
        }

        return $this->success(null, __($status));
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', PasswordRules::default()],
        ]);

        $status = Password::reset(
            [
                'email' => Str::lower($data['email']),
                'password' => $data['password'],
                'password_confirmation' => $data['password_confirmation'],
                'token' => $data['token'],
            ],
            static function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return $this->error(__($status), 422);
        }

        return $this->success(null, __($status));
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $user = User::query()->findOrFail($request->route('id'));

        if (! hash_equals((string) $request->route('hash'), sha1($user->getEmailForVerification()))) {
            return $this->error('Invalid verification link.', 403);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->success(null, 'Email already verified.');
        }

        $user->markEmailAsVerified();

        return $this->success(null, 'Email verified successfully.');
    }

    public function resendVerificationEmail(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->success(null, 'Email already verified.');
        }

        $user->sendEmailVerificationNotification();

        return $this->success(null, 'Verification email sent.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(new UserResource($user), 'Authenticated user profile');
    }

    public function logout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'refresh_token' => ['nullable', 'string'],
            'revoke_all' => ['nullable', 'boolean'],
        ]);

        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return $this->success(null, 'Already logged out.');
        }

        if (($data['revoke_all'] ?? false) === true) {
            $user->tokens()->delete();
            RefreshToken::query()
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return $this->success(null, 'Logged out from all devices.');
        }

        $request->user()?->currentAccessToken()?->delete();

        if (! empty($data['refresh_token'])) {
            RefreshToken::query()
                ->where('token_hash', hash('sha256', $data['refresh_token']))
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }

        return $this->success(null, 'Logged out successfully');
    }

    /**
     * @return array{token: string, access_token: string, refresh_token: string, token_type: string, expires_in_seconds: int}
     */
    private function issueTokenPair(User $user, string $deviceName): array
    {
        $accessToken = $this->issueAccessToken($user, $deviceName);
        $refreshToken = $this->issueRefreshToken($user, $deviceName);

        return [
            'token' => $accessToken,
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in_seconds' => 3600,
        ];
    }

    private function issueAccessToken(User $user, string $deviceName): string
    {
        $abilities = $user->getAllPermissions()->pluck('name')->all();

        if (empty($abilities)) {
            $abilities = ['base.access'];
        }

        $user->tokens()->where('name', $deviceName)->delete();

        return $user->createToken($deviceName, $abilities)->plainTextToken;
    }

    private function issueRefreshToken(User $user, string $deviceName): string
    {
        $plainText = Str::random(96);

        RefreshToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainText),
            'device_name' => $deviceName,
            'created_at' => now(),
            'expires_at' => now()->addDays((int) config('auth_tokens.refresh_token_ttl_days', 30)),
        ]);

        return $plainText;
    }

    private function twoFactorChallengeKey(string $token): string
    {
        return 'auth:2fa:challenge:'.$token;
    }
}
