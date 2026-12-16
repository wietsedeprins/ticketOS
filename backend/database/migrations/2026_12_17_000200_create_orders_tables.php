<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orders with immutable price snapshots (docs/TICKETOS_DATABASE.md §7,
 * ADR-0013).
 *
 * An order consumes exactly one reservation (unique reservation_id) and
 * keeps its own copy of every amount: unit price, discount, buyer service
 * fee, tax rate and tax, so later price or settings changes never alter a
 * historical order. All amounts are integer minor units, gross (incl. tax).
 * The buyer reaches the order with a random access token, stored as hash.
 * order_status_history is append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_channel_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('order_number', 20);
            $table->string('status', 30);
            $table->char('currency', 3);
            $table->unsignedInteger('subtotal_minor');
            $table->unsignedInteger('discount_minor');
            $table->unsignedInteger('service_fee_minor');
            $table->unsignedInteger('tax_minor');
            $table->unsignedInteger('total_minor');
            $table->unsignedInteger('refunded_minor')->default(0);
            $table->boolean('is_free');
            $table->string('locale', 5);
            $table->char('access_token_hash', 64)->unique();
            $table->string('idempotency_key', 128);
            $table->char('request_hash', 64);
            $table->json('buyer_snapshot_json');
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'order_number']);
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['status', 'expires_at']);
            $table->index(['organization_id', 'event_id', 'status']);
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_refund_check CHECK (refunded_minor <= total_minor)');

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('price_rule_id')->nullable()->constrained('ticket_price_rules')->restrictOnDelete();
            $table->string('description_snapshot', 200);
            $table->string('category_snapshot', 30);
            $table->unsignedSmallInteger('quantity');
            $table->unsignedSmallInteger('admits');
            $table->unsignedInteger('unit_price_minor');
            $table->unsignedInteger('discount_minor');
            $table->unsignedInteger('service_fee_unit_minor');
            $table->unsignedInteger('service_fee_minor');
            $table->unsignedSmallInteger('tax_rate_bp');
            $table->unsignedSmallInteger('service_fee_tax_rate_bp');
            $table->unsignedInteger('tax_minor');
            $table->unsignedInteger('line_total_minor');
            $table->timestamps();

            $table->unique(['order_id', 'ticket_type_id']);
        });

        Schema::create('order_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('reason', 60);
            $table->string('actor_type', 30);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
