<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Odoo hosting is sold for a minimum of three months (₦40,000 a month, ₦120,000 upfront) instead of six. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('service_offerings')->where('slug', 'odoo-hosting')->update([
            'name' => 'Odoo Managed Hosting (3 months)',
            'short_description' => 'Odoo on its own cloud server with your own secure address, daily backups, updates, monitoring and support. Three months minimum, setup included.',
            'benefits' => json_encode([
                'Odoo installed on its own cloud server',
                'Your own secure web address (HTTPS)',
                'Daily backups of your data',
                'Updates, security fixes and monitoring',
                'Support from a real person',
                'Three months minimum, setup fee waived',
                'Set up within 24 hours of payment',
            ]),
            'price_kobo' => 12000000,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('service_offerings')->where('slug', 'odoo-hosting')->update([
            'name' => 'Odoo Managed Hosting (6 months)',
            'price_kobo' => 24000000,
            'updated_at' => now(),
        ]);
    }
};
