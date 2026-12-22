<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A service offering can promise how soon it is set up once paid ("within 24
 * hours"), shown on the order page and in the setup ticket. Odoo hosting is
 * the first: six months of managed Odoo, ordered and paid online.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_offerings', function (Blueprint $table): void {
            $table->string('setup_promise', 120)->nullable()->after('requires_domain');
        });

        if (! DB::table('service_offerings')->where('slug', 'odoo-hosting')->exists()) {
            DB::table('service_offerings')->insert([
                'name' => 'Odoo Managed Hosting (6 months)',
                'slug' => 'odoo-hosting',
                'category' => 'hosting',
                'short_description' => 'Odoo on its own cloud server with your own secure address, daily backups, updates, monitoring and support. Six months, setup included.',
                'benefits' => json_encode([
                    'Odoo installed on its own cloud server',
                    'Your own secure web address (HTTPS)',
                    'Daily backups of your data',
                    'Updates, security fixes and monitoring',
                    'Support from a real person',
                    'Setup fee waived',
                    'Set up within 24 hours of payment',
                ]),
                'price_kobo' => 24000000,
                'billing_type' => 'one_time',
                'is_quote_only' => false,
                'is_orderable' => true,
                'requires_domain' => false,
                'setup_promise' => 'within 24 hours of your payment',
                'is_active' => true,
                'sort_order' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('service_offerings')->where('slug', 'odoo-hosting')->delete();

        Schema::table('service_offerings', function (Blueprint $table): void {
            $table->dropColumn('setup_promise');
        });
    }
};
