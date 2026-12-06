<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GreenMail with NAI TALK sign-in: a person links a mailbox once (signed in to it
 * with its own password); afterwards NAI TALK sign-in opens only their linked
 * mailboxes. No master login exists that could open any mailbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('greenmail_sso_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mailbox', 190);
            $table->text('password_encrypted');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'mailbox']);
        });

        Schema::table('greenmail_sessions', function (Blueprint $table): void {
            $table->foreignId('sso_user_id')->nullable()->index();
            $table->uuid('sso_session_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('greenmail_sessions', function (Blueprint $table): void {
            $table->dropIndex(['sso_user_id']);
            $table->dropIndex(['sso_session_id']);
            $table->dropColumn(['sso_user_id', 'sso_session_id']);
        });
        Schema::dropIfExists('greenmail_sso_links');
    }
};
