<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approved NaiGrowth emails over the safe sending pace wait in a queue
 * (status "queued") and go out later; a send that keeps failing ends "failed".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('naigrowth_email_drafts', function (Blueprint $table): void {
            $table->timestamp('queued_at')->nullable()->after('sent_at');
            $table->unsignedTinyInteger('send_attempts')->default(0)->after('queued_at');
            $table->string('last_error', 500)->nullable()->after('send_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('naigrowth_email_drafts', function (Blueprint $table): void {
            $table->dropColumn(['queued_at', 'send_attempts', 'last_error']);
        });
    }
};
