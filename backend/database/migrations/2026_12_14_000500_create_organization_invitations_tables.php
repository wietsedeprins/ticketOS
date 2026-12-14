<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitations to join an organization. Only a SHA-256 hash of the token is
 * stored; the plaintext token exists only in the invitation e-mail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_invitations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('email', 254);
            $table->string('kind', 24)->default('staff');
            $table->char('token_hash', 64)->unique();
            $table->string('status', 16)->default('pending');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'email']);
        });

        Schema::create('organization_invitation_roles', function (Blueprint $table): void {
            $table->foreignId('invitation_id')->constrained('organization_invitations')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->primary(['invitation_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_invitation_roles');
        Schema::dropIfExists('organization_invitations');
    }
};
