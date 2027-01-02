<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per DNS zone the app manages. Purely additive: no existing table
 * changes. The records themselves live on the DNS server (PowerDNS or
 * Cloudflare); this row only says which provider holds the zone, who owns
 * it, and whether the domain is actually delegated to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dns_zones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('domain_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('hosting_service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('zone_name')->unique();
            $table->string('provider')->index();
            $table->string('provider_zone_id')->nullable();
            $table->string('status')->default('active')->index();
            $table->string('delegation_status')->default('unknown')->index();
            $table->json('observed_nameservers')->nullable();
            $table->timestamp('delegation_checked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dns_zones');
    }
};
