<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Audit\Exceptions\AppendOnlyViolation;
use App\Domain\Audit\Models\AuditLog;
use App\Models\User;
use App\Support\Correlation\CorrelationId;
use App\Support\Correlation\RequestMetadata;
use App\Support\Logging\SensitiveDataRedactor;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_an_entry_with_context_and_redacted_snapshots(): void
    {
        $user = User::factory()->create();
        CorrelationId::set('audit-test-correlation-1');
        RequestMetadata::capture('203.0.113.10', 'PHPUnit/1.0');

        $log = app(AuditLogger::class)->record(new AuditEntry(
            action: 'user.password_changed',
            actorType: ActorType::User,
            actorUserId: $user->id,
            targetType: 'user',
            targetId: (string) $user->id,
            reason: 'Self-service password change',
            before: ['email' => 'synthetic@example.test', 'password' => 'old-secret'],
            after: ['email' => 'synthetic@example.test', 'password' => 'new-secret'],
        ));

        $fresh = AuditLog::query()->findOrFail($log->id);
        $this->assertSame('user.password_changed', $fresh->action);
        $this->assertSame(ActorType::User, $fresh->actor_type);
        $this->assertSame($user->id, $fresh->actor_user_id);
        $this->assertSame('audit-test-correlation-1', $fresh->correlation_id);
        $this->assertSame('203.0.113.10', $fresh->ip_address);
        $this->assertSame('PHPUnit/1.0', $fresh->user_agent);
        $this->assertSame(SensitiveDataRedactor::MASK, $fresh->before_json['password']);
        $this->assertSame(SensitiveDataRedactor::MASK, $fresh->after_json['password']);
        $this->assertSame('synthetic@example.test', $fresh->after_json['email']);
        $this->assertSame(26, strlen($fresh->public_id));
        $this->assertNotNull($fresh->created_at);
    }

    public function test_system_entries_without_request_context_get_a_correlation_id(): void
    {
        $log = app(AuditLogger::class)->record(new AuditEntry(action: 'system.maintenance', actorType: ActorType::System));

        $this->assertNotNull($log->correlation_id);
        $this->assertNull($log->actor_user_id);
    }

    public function test_model_refuses_updates(): void
    {
        $log = app(AuditLogger::class)->record(new AuditEntry(action: 'system.test', actorType: ActorType::System));

        $this->expectException(AppendOnlyViolation::class);
        $log->forceFill(['action' => 'tampered'])->save();
    }

    public function test_model_refuses_deletes(): void
    {
        $log = app(AuditLogger::class)->record(new AuditEntry(action: 'system.test', actorType: ActorType::System));

        $this->expectException(AppendOnlyViolation::class);
        $log->delete();
    }

    public function test_database_triggers_block_raw_update_and_delete(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Append-only triggers are only installed on MariaDB/MySQL.');
        }

        $log = app(AuditLogger::class)->record(new AuditEntry(action: 'system.test', actorType: ActorType::System));

        try {
            DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'tampered']);
            $this->fail('Raw UPDATE on audit_logs should be rejected by the database.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            DB::table('audit_logs')->where('id', $log->id)->delete();
            $this->fail('Raw DELETE on audit_logs should be rejected by the database.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        $this->assertSame('system.test', DB::table('audit_logs')->where('id', $log->id)->value('action'));
    }

    public function test_mass_assignment_is_blocked(): void
    {
        $this->expectException(MassAssignmentException::class);

        AuditLog::query()->create(['action' => 'x', 'actor_type' => 'system']);
    }
}
