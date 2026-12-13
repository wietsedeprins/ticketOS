<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail (docs/TICKETOS_DATABASE.md §13).
 *
 * organization_id has no foreign key yet: the organizations table arrives in
 * Sprint 1, which must add the constraint. Records are never updated or
 * deleted; on MariaDB/MySQL triggers enforce this at database level in
 * addition to the model guard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('actor_type', 32);
            $table->string('action', 128);
            $table->string('target_type', 128)->nullable();
            $table->string('target_id', 64)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('correlation_id', 64)->nullable()->index();
            $table->timestamp('created_at', 6)->useCurrent();

            $table->index(['organization_id', 'created_at']);
            $table->index(['target_type', 'target_id']);
            $table->index(['action', 'created_at']);
        });

        if ($this->supportsTriggers()) {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_block_update BEFORE UPDATE ON audit_logs
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only: UPDATE is not allowed'
                SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_block_delete BEFORE DELETE ON audit_logs
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only: DELETE is not allowed'
                SQL);
        }
    }

    public function down(): void
    {
        if ($this->supportsTriggers()) {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_block_delete');
        }

        Schema::dropIfExists('audit_logs');
    }

    private function supportsTriggers(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true);
    }
};
