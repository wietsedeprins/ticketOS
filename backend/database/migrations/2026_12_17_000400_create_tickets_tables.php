<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Issued tickets and their QR tokens (docs/TICKETOS_DATABASE.md §8,
 * ADR-0013).
 *
 * Issuance is idempotent at database level: (order_item_id, sequence) is
 * unique, so a retried or concurrent issuance can never create a second
 * ticket for the same seat of an order line. Only a SHA-256 hash of each
 * token is stored; the token itself is derived on demand from a separate
 * key (TICKETOS_TICKET_TOKEN_KEY) and the version, so a new version
 * revokes the previous QR code. ticket_status_history is append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('ticket_number', 20);
            $table->string('status', 20);
            $table->unsignedSmallInteger('admits');
            $table->unsignedInteger('current_token_version');
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->dateTime('issued_at');
            $table->dateTime('refunded_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['order_item_id', 'sequence']);
            $table->unique(['event_id', 'ticket_number']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('ticket_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->char('token_hash', 64)->unique();
            $table->dateTime('issued_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'version']);
        });

        Schema::create('ticket_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 60);
            $table->string('actor_type', 30);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->index('ticket_id');
        });

        Schema::create('refund_tickets', function (Blueprint $table): void {
            $table->foreignId('refund_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->primary(['refund_id', 'ticket_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_tickets');
        Schema::dropIfExists('ticket_status_history');
        Schema::dropIfExists('ticket_tokens');
        Schema::dropIfExists('tickets');
    }
};
