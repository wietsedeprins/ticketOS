<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - support_sessions: time-boxed, reasoned platform support access to one
 *   organization (docs/TICKETOS_DATABASE.md §13, PRD §4.12).
 * - refresh_tokens: rotating refresh tokens for mobile clients. Tokens of
 *   one login share a family_id; reuse of a rotated token revokes the whole
 *   family (ADR-0004).
 * - data_exports: asynchronous, tenant-scoped exports (API doc §10/§12).
 * - audit_logs: adds the organization foreign key announced in Sprint 0 and
 *   links audit records to a support session or API credential.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_sessions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('operator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('reason', 500);
            $table->string('access_level', 16)->default('read_only');
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 32)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->char('device_fingerprint', 64)->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->index(['operator_user_id', 'status']);
            $table->index(['organization_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('refresh_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('family_id')->index();
            $table->char('token_hash', 64)->unique();
            $table->unsignedBigInteger('access_token_id')->nullable()->index();
            $table->string('device_name', 120);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('data_exports', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 32);
            $table->string('status', 16)->default('pending');
            $table->string('storage_path', 255)->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreignId('support_session_id')->nullable()->after('actor_type')
                ->constrained('support_sessions')->restrictOnDelete();
            $table->foreignId('actor_credential_id')->nullable()->after('support_session_id')
                ->constrained('api_credentials')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropForeign(['organization_id']);
            $table->dropConstrainedForeignId('support_session_id');
            $table->dropConstrainedForeignId('actor_credential_id');
        });

        Schema::dropIfExists('data_exports');
        Schema::dropIfExists('refresh_tokens');
        Schema::dropIfExists('support_sessions');
    }
};
