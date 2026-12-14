<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Role-based access control (docs/TICKETOS_DATABASE.md §2).
 *
 * roles.organization_id is NULL for platform roles and for the built-in
 * organization role templates (scope_type 'organization', is_system true)
 * that every organization can assign. Organizations add their own custom
 * roles with organization_id set. `organization_scope` is a generated column
 * so (organization, key) stays unique even when organization_id is NULL.
 *
 * membership_roles.event_id scopes an assignment to one event. The events
 * table arrives in Sprint 2, which adds the foreign key.
 *
 * user_platform_roles is an addition to the documented model: platform
 * roles are not tied to an organization membership (see ADR-0011).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 96)->unique();
            $table->string('description', 255);
            $table->string('scope_type', 16);
            $table->boolean('event_scopable')->default(false);
            $table->boolean('staff_only')->default(false);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('organization_scope')->storedAs('IFNULL(`organization_id`, 0)');
            $table->string('key', 64);
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->string('scope_type', 16);
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['organization_scope', 'key']);
            $table->index(['organization_id', 'scope_type']);
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->restrictOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('membership_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_id')->constrained('organization_memberships')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->unsignedBigInteger('event_scope')->storedAs('IFNULL(`event_id`, 0)');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['membership_id', 'role_id', 'event_scope']);
            $table->index('event_id');
        });

        Schema::create('user_platform_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_platform_roles');
        Schema::dropIfExists('membership_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
