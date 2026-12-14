<?php

declare(strict_types=1);

namespace App\Domain\Identity\Mfa;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Exceptions\ApiException;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP multi-factor authentication (RFC 6238, ADR-0004).
 *
 * - The shared secret is stored encrypted (users.mfa_secret, encrypted cast).
 * - A code can be used only once: the last accepted time step is remembered
 *   per user, so a sniffed code cannot be replayed within its window.
 * - Recovery codes are shown once and stored as individual bcrypt hashes
 *   (inside the encrypted users.mfa_recovery_codes column); each works once.
 */
final class MfaService
{
    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Starts (or restarts) enrolment. MFA is not enabled until confirm().
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function beginSetup(User $user): array
    {
        if ($user->mfa_enabled) {
            throw new ApiException('mfa_already_enabled', __('auth.mfa_already_enabled'), 409);
        }

        $secret = $this->google2fa->generateSecretKey(32);

        $user->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => null])->save();

        $url = $this->google2fa->getQRCodeUrl((string) config('ticketos.auth.mfa_issuer'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd)))->writeString($url);

        return ['secret' => $secret, 'otpauth_url' => $url, 'qr_svg' => $svg];
    }

    /**
     * Confirms enrolment with a first valid code and returns the plaintext
     * recovery codes (shown once).
     *
     * @return list<string>
     */
    public function confirm(User $user, string $code): array
    {
        if ($user->mfa_enabled) {
            throw new ApiException('mfa_already_enabled', __('auth.mfa_already_enabled'), 409);
        }

        if ($user->mfa_secret === null || ! $this->verifyTotp($user, $code)) {
            throw new ApiException('invalid_mfa_code', __('auth.invalid_mfa_code'), 422);
        }

        $codes = $this->generateRecoveryCodes();

        $user->forceFill([
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => array_map(static fn (string $c): string => Hash::make($c), $codes),
        ])->save();

        $this->audit->record(new AuditEntry('mfa.enabled', ActorType::User, $user->id, targetType: 'user', targetId: $user->public_id));

        return $codes;
    }

    public function disable(User $user, string $code): void
    {
        if (! $user->mfa_enabled) {
            throw new ApiException('mfa_not_enabled', __('auth.mfa_not_enabled'), 409);
        }

        if (! $this->verify($user, $code)) {
            throw new ApiException('invalid_mfa_code', __('auth.invalid_mfa_code'), 422);
        }

        $user->forceFill([
            'mfa_enabled' => false,
            'mfa_secret' => null,
            'mfa_confirmed_at' => null,
            'mfa_recovery_codes' => null,
        ])->save();

        $this->audit->record(new AuditEntry('mfa.disabled', ActorType::User, $user->id, targetType: 'user', targetId: $user->public_id));
    }

    /**
     * Verifies a TOTP code or, failing that, consumes a recovery code.
     */
    public function verify(User $user, string $code): bool
    {
        if (! $user->mfa_enabled || $user->mfa_secret === null) {
            return false;
        }

        $normalized = preg_replace('/\s+/', '', $code) ?? '';

        if (preg_match('/^\d{6}$/', $normalized) === 1) {
            return $this->verifyTotp($user, $normalized);
        }

        return $this->consumeRecoveryCode($user, $normalized);
    }

    private function verifyTotp(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        $cacheKey = 'mfa:last_step:'.$user->public_id;

        return Cache::lock($cacheKey.':lock', 5)->block(3, function () use ($user, $code, $cacheKey): bool {
            $lastStep = Cache::get($cacheKey);
            // Always pass an integer: with null, google2fa returns `true`
            // instead of the matched time step and replay protection is lost.
            $step = $this->google2fa->verifyKeyNewer((string) $user->mfa_secret, $code, is_int($lastStep) ? $lastStep : 0, 1);

            if (! is_int($step)) {
                return false;
            }

            Cache::put($cacheKey, $step, now()->addMinutes(5));

            return true;
        });
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $code = Str::upper($code);

        return DB::transaction(function () use ($user, $code): bool {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $hashes = $locked->mfa_recovery_codes ?? [];

            foreach ($hashes as $index => $hash) {
                if (Hash::check($code, $hash)) {
                    unset($hashes[$index]);
                    $locked->forceFill(['mfa_recovery_codes' => array_values($hashes)])->save();
                    $user->setRawAttributes($locked->getAttributes(), true);

                    $this->audit->record(new AuditEntry(
                        'mfa.recovery_code_used',
                        ActorType::User,
                        $user->id,
                        targetType: 'user',
                        targetId: $user->public_id,
                        after: ['remaining_recovery_codes' => count($hashes)],
                    ));

                    return true;
                }
            }

            return false;
        });
    }

    /**
     * @return list<string>
     */
    private function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < (int) config('ticketos.auth.mfa_recovery_codes'); $i++) {
            $codes[] = Str::upper(Str::random(5).'-'.Str::random(5));
        }

        return $codes;
    }
}
