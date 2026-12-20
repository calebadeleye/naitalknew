<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-up forms: a mailbox puts a "subscribe to our newsletter" form on its
 * own website. People who sign up (and confirm by email) join one of its
 * contact groups, ready for campaigns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('greenmail_signup_forms', function (Blueprint $table): void {
            $table->id();
            $table->string('owner_email');
            $table->foreignId('group_id')->unique()->constrained('greenmail_contact_groups')->cascadeOnDelete();
            $table->string('key', 40)->unique();
            $table->text('secret_encrypted');
            $table->string('title', 120);
            $table->string('redirect_url', 500)->nullable();
            $table->text('allowed_origins')->nullable();
            $table->boolean('server_only')->default(false);
            $table->timestamps();

            $table->index('owner_email');
        });

        Schema::create('greenmail_signups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_id')->constrained('greenmail_signup_forms')->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('name', 160)->nullable();
            $table->string('token_hash', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['form_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('greenmail_signups');
        Schema::dropIfExists('greenmail_signup_forms');
    }
};
