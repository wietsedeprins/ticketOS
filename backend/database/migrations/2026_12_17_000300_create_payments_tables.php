<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payments, PSP webhooks and refunds (docs/TICKETOS_DATABASE.md §10,
 * ADR-0013).
 *
 * payment_accounts: organization_id NULL is the TicketOS platform route
 * (model A), otherwise the organizer's own PSP account (model B). Webhook
 * secrets are encrypted with the application key, never plaintext.
 *
 * payment_webhook_events: (provider, provider_event_id) is unique, so a
 * duplicate delivery is recognised. Requests with an invalid signature are
 * logged with provider_event_id NULL: an unauthenticated request must never
 * claim an event ID and block the genuine delivery.
 *
 * sandbox_psp_*: the state of the built-in test PSP. It plays the external
 * provider for local development and tests and is never used for real
 * money (config ticketos.payments.sandbox_enabled).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('settlement_model', 20);
            $table->string('mode', 10);
            $table->string('display_name', 120);
            $table->string('provider_account_ref', 100);
            $table->text('webhook_secret');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->unique(['provider', 'provider_account_ref']);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_account_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('settlement_model', 20);
            $table->unsignedSmallInteger('attempt');
            $table->string('provider_payment_ref', 100)->nullable();
            $table->string('status', 20);
            $table->unsignedInteger('amount_minor');
            $table->unsignedInteger('refunded_minor')->default(0);
            $table->char('currency', 3);
            $table->text('checkout_url')->nullable();
            $table->string('failure_code', 60)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'attempt']);
            $table->unique(['payment_account_id', 'provider_payment_ref']);
            $table->index(['status', 'created_at']);
        });

        // The payment that paid the order; refunds of the order go against it.
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('accepted_payment_id')->nullable()->after('promotion_id')->constrained('payments')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refund_check CHECK (refunded_minor <= amount_minor)');

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30);
            $table->string('provider_event_id', 100)->nullable();
            $table->string('claimed_event_id', 100)->nullable();
            $table->foreignId('payment_account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('resource_ref', 100)->nullable();
            $table->boolean('signature_valid');
            $table->json('payload_json')->nullable();
            $table->string('processing_status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error_code', 60)->nullable();
            $table->dateTime('received_at');
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_event_id']);
            $table->index(['processing_status', 'received_at']);
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            // order: part of the order's accepted payment (counts in orders.refunded_minor);
            // unallocated: an automatic refund of a payment the order could not accept.
            $table->string('kind', 20);
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason', 200)->nullable();
            $table->string('status', 20);
            $table->string('provider_refund_ref', 100)->nullable();
            $table->string('idempotency_key', 128);
            $table->char('request_hash', 64);
            $table->string('actor_type', 30);
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('failure_code', 60)->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'idempotency_key']);
            $table->unique(['payment_id', 'provider_refund_ref']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('sandbox_psp_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('ref', 40)->unique();
            $table->string('account_ref', 100);
            $table->unsignedInteger('amount_minor');
            $table->unsignedInteger('refunded_minor')->default(0);
            $table->char('currency', 3);
            $table->string('description', 200);
            $table->string('status', 20);
            $table->text('redirect_url');
            $table->text('webhook_url');
            $table->string('merchant_reference', 100);
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sandbox_psp_refunds', function (Blueprint $table): void {
            $table->id();
            $table->string('ref', 40)->unique();
            $table->string('payment_ref', 40);
            $table->unsignedInteger('amount_minor');
            $table->string('status', 20);
            $table->string('merchant_reference', 100);
            $table->timestamps();

            $table->unique(['payment_ref', 'merchant_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sandbox_psp_refunds');
        Schema::dropIfExists('sandbox_psp_payments');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_webhook_events');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('accepted_payment_id');
        });
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_accounts');
    }
};
