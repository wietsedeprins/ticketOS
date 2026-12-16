<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ticket catalog, sales channels and the single inventory per ticket type
 * (docs/TICKETOS_DATABASE.md §5, ADR-0012).
 *
 * Every sales channel sells from the same inventory row; channels only
 * decide where a ticket type is offered. The inventory invariant
 *   0 <= reserved_quantity, 0 <= sold_quantity,
 *   reserved_quantity + sold_quantity <= total_quantity
 * is enforced by the database (unsigned columns + CHECK constraint) in
 * addition to the locking reservation service.
 */
return new class extends Migration
{
    /** Default channels every organization gets (backfilled here for existing ones). */
    private const DEFAULT_CHANNELS = [
        ['key' => 'marketplace', 'name' => 'TicketOS marketplace', 'channel_type' => 'marketplace'],
        ['key' => 'organizer_store', 'name' => 'Organizer webshop', 'channel_type' => 'organizer_store'],
        ['key' => 'partner_api', 'name' => 'Partner API', 'channel_type' => 'partner_api'],
        ['key' => 'box_office', 'name' => 'Box office', 'channel_type' => 'pos'],
    ];

    public function up(): void
    {
        Schema::create('sales_channels', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('key', 50);
            $table->string('name', 120);
            $table->string('channel_type', 30);
            $table->string('status', 20)->default('active');
            $table->json('settings_json')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'key']);
        });

        Schema::create('ticket_types', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('code', 40);
            $table->text('description')->nullable();
            $table->string('category', 30);
            // Consumer price including VAT, in minor units (ADR-0012 §5).
            $table->unsignedInteger('price_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('min_per_order')->default(1);
            $table->unsignedSmallInteger('max_per_order');
            // Persons admitted per ticket (group tickets).
            $table->unsignedSmallInteger('admits')->default(1);
            $table->dateTime('sales_starts_at')->nullable();
            $table->dateTime('sales_ends_at')->nullable();
            // Validity of the ticket itself (day, weekend, season).
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('visibility', 20)->default('public');
            // SHA-256 of the normalized presale/membership access code.
            $table->char('access_code_hash', 64)->nullable();
            $table->boolean('transfer_allowed')->default(true);
            $table->boolean('personalization_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('settings_json')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'code']);
            $table->index(['organization_id', 'event_id', 'status']);
        });

        Schema::create('ticket_type_localizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['ticket_type_id', 'locale']);
        });

        Schema::create('ticket_type_zones', function (Blueprint $table): void {
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('access_zone_id')->constrained()->restrictOnDelete();
            $table->primary(['ticket_type_id', 'access_zone_id']);
        });

        Schema::create('ticket_type_sales_channels', function (Blueprint $table): void {
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_channel_id')->constrained()->restrictOnDelete();
            $table->primary(['ticket_type_id', 'sales_channel_id']);
        });

        Schema::create('ticket_price_rules', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('price_minor');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->smallInteger('priority')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['ticket_type_id', 'status']);
        });

        Schema::create('inventory', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_type_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('total_quantity');
            $table->unsignedInteger('reserved_quantity')->default(0);
            $table->unsignedInteger('sold_quantity')->default(0);
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE inventory ADD CONSTRAINT inventory_quantities_check CHECK (reserved_quantity + sold_quantity <= total_quantity)');

        $this->backfillDefaultChannels();
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory');
        Schema::dropIfExists('ticket_price_rules');
        Schema::dropIfExists('ticket_type_sales_channels');
        Schema::dropIfExists('ticket_type_zones');
        Schema::dropIfExists('ticket_type_localizations');
        Schema::dropIfExists('ticket_types');
        Schema::dropIfExists('sales_channels');
    }

    /**
     * Organizations created before this migration get the default channels;
     * new organizations get them from SalesChannelProvisioner.
     */
    private function backfillDefaultChannels(): void
    {
        $now = now();

        DB::table('organizations')->orderBy('id')->select('id')->chunk(500, function ($organizations) use ($now): void {
            $rows = [];

            foreach ($organizations as $organization) {
                foreach (self::DEFAULT_CHANNELS as $channel) {
                    $rows[] = [
                        ...$channel,
                        'public_id' => strtolower((string) Str::ulid()),
                        'organization_id' => $organization->id,
                        'status' => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            DB::table('sales_channels')->insertOrIgnore($rows);
        });
    }
};
