<?php

declare(strict_types=1);

namespace App\Domain\Identity\Tokens;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Short-lived Sanctum access tokens with rotating refresh tokens for the
 * mobile app (ADR-0004).
 *
 * - Each refresh returns a new access + refresh token and marks the used
 *   refresh token as used.
 * - Presenting a refresh token that was already used (or revoked) is treated
 *   as theft: the whole token family and its access tokens are revoked.
 * - Only SHA-256 hashes of refresh tokens are stored.
 */
final class MobileTokenService
{
    private const ABILITIES = ['user'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array<string, string>
     */
    public function issue(User $user, string $deviceName): array
    {
        return DB::transaction(function () use ($user, $deviceName): array {
            $pair = $this->createPair($user, $deviceName, (string) Str::ulid());

            $this->audit->record(new AuditEntry('auth.token.issued', ActorType::User, $user->id, targetType: 'user', targetId: $user->public_id, after: ['device_name' => $deviceName]));

            return $pair;
        });
    }

    /**
     * @return array<string, string>
     */
    public function refresh(#[\SensitiveParameter] string $plainRefreshToken): array
    {
        $result = DB::transaction(function () use ($plainRefreshToken): array {
            $record = DB::table('refresh_tokens')
                ->where('token_hash', hash('sha256', $plainRefreshToken))
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                return ['error' => 'invalid'];
            }

            if ($record->used_at !== null || $record->revoked_at !== null) {
                $this->revokeFamily($record->family_id);

                return ['error' => 'reuse', 'user_id' => $record->user_id];
            }

            if (now()->greaterThanOrEqualTo($record->expires_at)) {
                return ['error' => 'invalid'];
            }

            /** @var User|null $user */
            $user = User::query()->find($record->user_id);

            if ($user === null || ! $user->isActive()) {
                $this->revokeFamily($record->family_id);

                return ['error' => 'invalid'];
            }

            DB::table('refresh_tokens')->where('id', $record->id)->update(['used_at' => now(), 'updated_at' => now()]);

            // The previous access token of this pair is no longer needed.
            if ($record->access_token_id !== null) {
                PersonalAccessToken::query()->whereKey($record->access_token_id)->delete();
            }

            return ['pair' => $this->createPair($user, $record->device_name, $record->family_id)];
        });

        if (($result['error'] ?? null) === 'reuse') {
            // Recorded outside the (committed) transaction so the revocation sticks.
            $this->audit->record(new AuditEntry('auth.token.refresh_reuse_detected', ActorType::System, targetType: 'user', targetId: User::query()->whereKey($result['user_id'])->value('public_id')));
        }

        if (isset($result['error'])) {
            throw new ApiException('invalid_refresh_token', __('auth.invalid_refresh_token'), 401);
        }

        return $result['pair'];
    }

    /**
     * Revokes one access token and the refresh-token family it belongs to.
     */
    public function revokeAccessToken(User $user, int $tokenId): void
    {
        $family = DB::table('refresh_tokens')->where('user_id', $user->id)->where('access_token_id', $tokenId)->value('family_id');

        if ($family !== null) {
            $this->revokeFamily((string) $family);
        }

        $user->tokens()->whereKey($tokenId)->delete();

        $this->audit->record(new AuditEntry('auth.token.revoked', ActorType::User, $user->id, targetType: 'personal_access_token', targetId: (string) $tokenId));
    }

    private function revokeFamily(string $familyId): void
    {
        $accessTokenIds = DB::table('refresh_tokens')->where('family_id', $familyId)->whereNotNull('access_token_id')->pluck('access_token_id');

        PersonalAccessToken::query()->whereIn('id', $accessTokenIds)->delete();
        DB::table('refresh_tokens')->where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @return array<string, string>
     */
    private function createPair(User $user, string $deviceName, string $familyId): array
    {
        $accessExpires = now()->addMinutes((int) config('ticketos.auth.access_token_ttl_minutes'));
        $refreshExpires = now()->addDays((int) config('ticketos.auth.refresh_token_ttl_days'));

        $access = $user->createToken($deviceName, self::ABILITIES, $accessExpires);
        $refresh = 'tkos_rt_'.Str::random(64);

        DB::table('refresh_tokens')->insert([
            'user_id' => $user->id,
            'family_id' => $familyId,
            'token_hash' => hash('sha256', $refresh),
            'access_token_id' => $access->accessToken->getKey(),
            'device_name' => $deviceName,
            'expires_at' => $refreshExpires,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'token_type' => 'Bearer',
            'access_token' => $access->plainTextToken,
            'access_token_expires_at' => $accessExpires->toIso8601String(),
            'refresh_token' => $refresh,
            'refresh_token_expires_at' => $refreshExpires->toIso8601String(),
        ];
    }
}
