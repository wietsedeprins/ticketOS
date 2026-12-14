<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Server-to-server API credentials (docs/TICKETOS_DATABASE.md §2, ADR-0004).
 *
 * The key is "tkos_live_<key_prefix>_<secret>". key_prefix is random, public
 * and used for lookup; only a SHA-256 hash of the high-entropy secret is
 * stored. Rotation creates a new row that points to its predecessor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_credentials', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('key_prefix', 16)->unique();
            $table->char('secret_hash', 64);
            $table->json('scopes_json');
            $table->unsignedInteger('rate_limit_per_minute')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rotated_from_id')->nullable()->constrained('api_credentials')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_credentials');
    }
};
