<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Events and locations (docs/TICKETOS_DATABASE.md §4, ADR-0012).
 *
 * Event times are DATETIME columns holding UTC (the application timezone
 * is UTC); the IANA timezone of the event is stored separately for
 * display. DATETIME instead of TIMESTAMP because TIMESTAMP ends in 2038 on
 * MariaDB < 11.5, which is too close for season and subscription validity.
 *
 * Also adds the foreign key for event-scoped role assignments
 * (membership_roles.event_id) that Sprint 1 prepared without a target.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('address_line1', 160)->nullable();
            $table->string('address_line2', 160)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city', 120)->nullable();
            $table->char('country_code', 2);
            $table->string('timezone', 64);
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status', 20)->default('active');
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('venue_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->string('slug', 120);
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('doors_open_at')->nullable();
            $table->string('timezone', 64);
            $table->char('currency', 3);
            $table->string('status', 20)->default('draft');
            $table->string('visibility', 20)->default('public');
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedSmallInteger('max_tickets_per_order')->nullable();
            $table->dateTime('publish_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('sales_starts_at')->nullable();
            $table->dateTime('sales_ends_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('terms_version', 40)->nullable();
            $table->json('settings_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'status', 'starts_at']);
            $table->index(['status', 'publish_at']);
        });

        Schema::create('event_localizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->text('terms_text')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'locale']);
        });

        Schema::create('access_zones', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['event_id', 'code']);
            $table->index('organization_id');
        });

        Schema::table('membership_roles', function (Blueprint $table): void {
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('membership_roles', function (Blueprint $table): void {
            $table->dropForeign(['event_id']);
        });

        Schema::dropIfExists('access_zones');
        Schema::dropIfExists('event_localizations');
        Schema::dropIfExists('events');
        Schema::dropIfExists('venues');
    }
};
