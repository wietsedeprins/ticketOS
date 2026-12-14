<?php

declare(strict_types=1);

namespace App\Domain\Audit\Models;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\Exceptions\AppendOnlyViolation;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int|null $organization_id
 * @property int|null $actor_user_id
 * @property ActorType $actor_type
 * @property int|null $support_session_id
 * @property int|null $actor_credential_id
 * @property string $action
 * @property string|null $target_type
 * @property string|null $target_id
 * @property string|null $reason
 * @property array<string, mixed>|null $before_json
 * @property array<string, mixed>|null $after_json
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $correlation_id
 * @property Carbon $created_at
 */
final class AuditLog extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'audit_logs';

    /**
     * Records are only created through AuditLogger, which sets every
     * attribute explicitly; nothing is mass assignable from requests.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'before_json' => 'array',
            'after_json' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw AppendOnlyViolation::forOperation('AuditLog', 'update'));
        self::deleting(static fn (): never => throw AppendOnlyViolation::forOperation('AuditLog', 'delete'));
    }
}
