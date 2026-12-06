<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NAI TALK sign-in (SSO identity provider). See docs/admin-sso-design.md.
 * Clients, grants, one-time codes, sign-in sessions, known devices and the
 * audit trail. TOTP secrets live on users (encrypted by the model cast).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('totp_secret')->nullable();
            $table->timestamp('totp_confirmed_at')->nullable();
            $table->unsignedBigInteger('totp_last_step')->nullable();
        });

        Schema::create('sso_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id', 64)->unique();
            $table->string('name');
            // Null for a public client (browser app); those must use PKCE, which every client must anyway.
            $table->string('secret_hash')->nullable();
            $table->json('redirect_uris');
            $table->string('backchannel_logout_uri')->nullable();
            $table->boolean('first_party')->default(false);
            $table->timestamps();
        });

        Schema::create('sso_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_id', 64);
            $table->string('granted_by')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_id']);
        });

        Schema::create('sso_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_hash', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sso_auth_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->string('client_id', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('sso_session_id');
            $table->string('redirect_uri', 512);
            $table->string('code_challenge', 128);
            $table->string('nonce', 255);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sso_recovery_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sso_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_hash', 64);
            $table->string('user_agent', 512)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unique(['user_id', 'device_hash']);
        });

        Schema::create('sso_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('client_id', 64)->nullable();
            $table->string('event', 40);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('device', 16)->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_audit_events');
        Schema::dropIfExists('sso_devices');
        Schema::dropIfExists('sso_recovery_codes');
        Schema::dropIfExists('sso_auth_codes');
        Schema::dropIfExists('sso_sessions');
        Schema::dropIfExists('sso_grants');
        Schema::dropIfExists('sso_clients');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['totp_secret', 'totp_confirmed_at', 'totp_last_step']);
        });
    }
};
