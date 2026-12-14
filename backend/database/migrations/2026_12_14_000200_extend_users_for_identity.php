<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Aligns the default Laravel users table with docs/TICKETOS_DATABASE.md §2.
 *
 * - public_id: non-guessable ULID used in URLs and API responses.
 * - email is stored normalized (trimmed, lowercased) by the application, so
 *   the existing unique index enforces "unique normalized email".
 * - MFA secret and recovery codes are encrypted at rest (Laravel encrypter);
 *   recovery codes are additionally hashed individually.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable()->after('id');
            $table->string('phone', 32)->nullable()->after('password');
            $table->string('locale', 8)->default('nl')->after('phone');
            $table->string('status', 16)->default('active')->after('locale')->index();
            $table->boolean('mfa_enabled')->default(false)->after('status');
            $table->text('mfa_secret')->nullable()->after('mfa_enabled');
            $table->timestamp('mfa_confirmed_at')->nullable()->after('mfa_secret');
            $table->text('mfa_recovery_codes')->nullable()->after('mfa_confirmed_at');
            $table->timestamp('last_login_at')->nullable()->after('mfa_recovery_codes');
        });

        // Backfill existing rows (none in production yet) before making the
        // column mandatory and unique.
        DB::table('users')->whereNull('public_id')->orderBy('id')->each(function (object $user): void {
            DB::table('users')->where('id', $user->id)->update([
                'public_id' => (string) Str::ulid(),
                'email' => Str::lower(trim((string) $user->email)),
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable(false)->change();
            $table->unique('public_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'public_id', 'phone', 'locale', 'status', 'mfa_enabled', 'mfa_secret',
                'mfa_confirmed_at', 'mfa_recovery_codes', 'last_login_at',
            ]);
        });
    }
};
