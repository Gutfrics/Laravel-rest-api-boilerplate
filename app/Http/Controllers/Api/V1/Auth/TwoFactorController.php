<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    use ApiResponse;

    public function setup(Request $request, Google2FA $google2FA): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $secret = $google2FA->generateSecretKey();
        $user->forceFill(['two_factor_secret' => $secret])->save();

        $issuer = (string) config('app.name', 'Laravel API Boilerplate');
        $label = sprintf('%s:%s', $issuer, $user->email);
        $otpauth = $google2FA->getQRCodeUrl($issuer, $label, $secret);

        $renderer = new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($otpauth);

        return $this->success([
            'secret' => $secret,
            'otpauth_url' => $otpauth,
            'qr_svg' => $svg,
        ], 'Two-factor secret generated. Confirm with one valid code to enable.');
    }

    public function enable(Request $request, Google2FA $google2FA): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:10'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! $user->two_factor_secret) {
            return $this->error('Two-factor secret has not been initialized. Use setup first.', 422);
        }

        if (! $google2FA->verifyKey((string) $user->two_factor_secret, $data['code'])) {
            return $this->error('Invalid code.', 422, [
                'code' => ['The provided code is invalid.'],
            ]);
        }

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => User::generateRecoveryCodes(),
        ])->save();

        return $this->success([
            'recovery_codes' => $user->two_factor_recovery_codes,
        ], 'Two-factor authentication enabled. Store recovery codes safely.');
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return $this->error('Two-factor authentication is not enabled.', 422);
        }

        $user->forceFill([
            'two_factor_recovery_codes' => User::generateRecoveryCodes(),
        ])->save();

        return $this->success([
            'recovery_codes' => $user->two_factor_recovery_codes,
        ], 'Recovery codes regenerated.');
    }

    public function disable(Request $request): JsonResponse
    {
        $request->validate([
            'password' => [
                'required',
                'string',
                'current_password',
            ],
        ]);

        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return $this->success(null, 'Two-factor authentication disabled.');
    }
}
