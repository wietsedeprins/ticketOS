<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Promotions and temporary reservations (docs/TICKETOS_DATABASE.md §6–7,
 * ADR-0012).
 *
 * A reservation holds inventory until it is converted (Sprint 3 orders),
 * released by the client, or expired by the server. The idempotency key is
 * unique per organization; request_hash detects a reused key with a
 * different request. Promotion usage counts active and converted
 * reservations, and is guarded by a CHECK constraint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 120);
            $table->string('discount_type', 30);
            // Basis points for percentage, minor units for fixed_per_ticket.
            $table->unsignedInteger('discount_value');
            $table->char('currency', 3)->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        DB::statement('ALTER TABLE promotions ADD CONSTRAINT promotions_usage_check CHECK (usage_limit IS NULL OR usage_count <= usage_limit)');

        Schema::create('promotion_ticket_types', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['promotion_id', 'ticket_type_id']);
        });

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_channel_id')->constrained()->restrictOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->char('currency', 3);
            $table->unsignedInteger('subtotal_minor');
            $table->unsignedInteger('discount_minor');
            $table->unsignedInteger('total_minor');
            $table->dateTime('expires_at');
            $table->string('idempotency_key', 128);
            $table->char('request_hash', 64);
            $table->string('actor_type', 30);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('api_credential_id')->nullable()->constrained('api_credentials')->nullOnDelete();
            $table->dateTime('released_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->dateTime('converted_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['status', 'expires_at']);
            $table->index(['event_id', 'status']);
        });

        Schema::create('reservation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_id')->constrained('inventory')->restrictOnDelete();
            $table->foreignId('price_rule_id')->nullable()->constrained('ticket_price_rules')->nullOnDelete();
            $table->string('description_snapshot', 200);
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('unit_price_minor');
            $table->unsignedInteger('discount_minor');
            $table->unsignedInteger('line_total_minor');
            $table->timestamps();

            $table->unique(['reservation_id', 'ticket_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_items');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('promotion_ticket_types');
        Schema::dropIfExists('promotions');
    }
};
