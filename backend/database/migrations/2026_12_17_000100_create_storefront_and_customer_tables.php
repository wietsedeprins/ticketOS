<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storefront configuration and buyers (docs/TICKETOS_DATABASE.md §3, §6;
 * ADR-0013).
 *
 * Customers belong to one organization: the organizer is controller of its
 * buyers (PRD §7), so the same e-mail address at two organizers is two
 * unrelated customer records. Consents are recorded with purpose, source,
 * policy version and time; withdrawing adds a timestamp, never deletes.
 * Domain verification tokens are stored in plaintext on purpose: they are
 * published in DNS and grant nothing by themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_branding', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->restrictOnDelete();
            $table->string('display_name', 120)->nullable();
            $table->string('tagline', 200)->nullable();
            $table->char('primary_color', 7)->nullable();
            $table->char('accent_color', 7)->nullable();
            $table->string('support_email', 254)->nullable();
            $table->timestamps();
        });

        Schema::create('organization_domains', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('domain', 253)->unique();
            $table->string('verification_token', 64);
            $table->string('status', 20)->default('pending');
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->string('last_check_result', 40)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('email', 254);
            $table->string('email_normalized', 254);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('locale', 5);
            $table->timestamps();

            $table->unique(['organization_id', 'email_normalized']);
        });

        Schema::create('customer_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('purpose', 50);
            $table->string('status', 20);
            $table->string('source', 50);
            $table->string('policy_version', 40);
            $table->dateTime('captured_at');
            $table->dateTime('withdrawn_at')->nullable();
            $table->json('evidence_json')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_consents');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('organization_domains');
        Schema::dropIfExists('organization_branding');
    }
};
