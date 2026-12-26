<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\HostingAddOn;
use App\Models\HostingService;
use App\Models\Invoice;
use App\Models\IspConfigClientMapping;
use App\Models\IspConfigServiceMapping;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProvisioningLog;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@naitalk.com'],
            [
                'name' => 'Caleb Adeleye',
                'phone' => '07087057654',
                'role' => 'super_admin',
                'account_status' => 'active',
                'email_verified_at' => now(),
                // No real password in the code: tests and local use "password"; anywhere else set
                // SEED_ADMIN_PASSWORD, or the account gets a random one (sign in with NAI TALK / reset it).
                'password' => env('SEED_ADMIN_PASSWORD') ?: (app()->environment('local', 'testing') ? 'password' : Str::random(40)),
            ]
        );

        $clientUser = User::query()->updateOrCreate(
            ['email' => 'john@naitalk.test'],
            [
                'name' => 'John Adewale',
                'phone' => '08000000001',
                'role' => 'client',
                'account_status' => 'active',
                'email_verified_at' => now(),
                'password' => 'password',
            ]
        );

        $client = Client::query()->updateOrCreate(
            ['user_id' => $clientUser->id],
            [
                'client_code' => 'CLT-202607-JOHN',
                'company_name' => 'ScholarJoint',
                'account_type' => 'hosting_client',
                'client_status' => 'active',
                'status' => 'active',
                'billing_email' => $clientUser->email,
                'billing_phone' => $clientUser->phone,
                'city' => 'Lagos',
                'country' => 'Nigeria',
            ]
        );

        $prospectUser = User::query()->updateOrCreate(
            ['email' => 'prospect@naitalk.test'],
            [
                'name' => 'Tola Registered',
                'phone' => '08000000005',
                'role' => 'client',
                'account_status' => 'pending_verification',
                'password' => 'password',
            ]
        );

        Client::query()->updateOrCreate(
            ['user_id' => $prospectUser->id],
            [
                'client_code' => 'CLT-202607-PROSPECT',
                'company_name' => null,
                'account_type' => 'registered_user',
                'client_status' => 'active',
                'status' => 'active',
                'billing_email' => $prospectUser->email,
                'billing_phone' => $prospectUser->phone,
                'city' => 'Lagos',
                'country' => 'Nigeria',
            ]
        );

        $plans = (new HostingPlanSeeder())->run();

        // Professional Email, Website Backup and Priority Support are now
        // covered by the equivalent (more detailed) ServiceOfferingSeeder
        // entries, so they're deactivated here rather than deleted — some
        // may already be referenced by historical order_items.
        HostingAddOn::query()
            ->whereIn('slug', ['professional-email', 'website-backup', 'priority-support'])
            ->update(['is_active' => false]);

        foreach ([
            ['Website Migration', 'website-migration', "We'll get in touch to discuss moving your existing website over — pricing depends on its size and complexity, and could be free for a simple site.", 0, 0],
        ] as [$name, $slug, $description, $monthly, $annual]) {
            HostingAddOn::query()->updateOrCreate(
                ['slug' => $slug],
                compact('name', 'description') + [
                    'monthly_price_kobo' => $monthly,
                    'annual_price_kobo' => $annual,
                    'is_active' => true,
                ]
            );
        }

        $order = Order::query()->updateOrCreate(
            ['order_number' => 'ORD-2026-0162'],
            [
                'client_id' => $client->id,
                'status' => 'completed',
                'billing_cycle' => 'annual',
                'subtotal_kobo' => 2500000,
                'discount_kobo' => 0,
                'tax_kobo' => 0,
                'total_kobo' => 2500000,
                'accepted_terms_at' => now()->subDays(10),
                'metadata' => ['auto_renew' => true],
            ]
        );

        $invoice = Invoice::query()->updateOrCreate(
            ['invoice_number' => 'INV-2026-0321'],
            [
                'client_id' => $client->id,
                'order_id' => $order->id,
                'status' => 'unpaid',
                'subtotal_kobo' => 2500000,
                'discount_kobo' => 0,
                'tax_kobo' => 0,
                'total_kobo' => 2500000,
                'amount_paid_kobo' => 0,
                'issued_at' => now()->subDays(3)->toDateString(),
                'due_at' => now()->addDays(7)->toDateString(),
                'line_items' => [['description' => 'Business Hosting - Annual', 'quantity' => 1, 'total_kobo' => 2500000]],
            ]
        );

        foreach ([2500000, 4800000, 2300000, 1500000] as $index => $amount) {
            Payment::query()->updateOrCreate(
                ['reference' => 'PAY-SEED-'.$index],
                [
                    'client_id' => $client->id,
                    'invoice_id' => $invoice->id,
                    'gateway' => $index % 2 === 0 ? 'paystack' : 'flutterwave',
                    'status' => 'paid',
                    'amount_kobo' => $amount,
                    'paid_at' => now()->subDays($index + 1),
                    'gateway_payload' => ['seeded' => true],
                ]
            );
        }

        foreach ([
            ['SRV-2026-001', 'scholarjoint.com', 'Business Hosting'],
            ['SRV-2026-002', 'scholarjoint.com Email', 'Professional Email'],
            ['SRV-2026-003', 'SSL Certificate', 'PositiveSSL'],
        ] as [$number, $domain, $label]) {
            $service = HostingService::query()->updateOrCreate(
                ['service_number' => $number],
                [
                    'client_id' => $client->id,
                    'hosting_plan_id' => $plans['business-website-care']->id,
                    'order_id' => $order->id,
                    'primary_domain' => $domain,
                    'status' => 'active',
                    'billing_cycle' => 'annual',
                    'amount_kobo' => 2500000,
                    'starts_at' => now()->subMonths(2)->toDateString(),
                    'next_due_date' => now()->addDays(12)->toDateString(),
                    'renews_at' => now()->addDays(12)->toDateString(),
                    'auto_renew_enabled' => true,
                    'provisioning_status' => 'provisioned',
                    'ispconfig_server_id' => 1,
                    'ispconfig_site_id' => 'ISP-'.$number,
                    'provisioning_payload' => ['label' => $label],
                ]
            );

            $clientMapping = IspConfigClientMapping::query()->updateOrCreate(
                ['client_id' => $client->id, 'ispconfig_server_id' => 1],
                [
                    'ispconfig_client_id' => 'CLIENT-1-'.str_pad((string) $client->id, 6, '0', STR_PAD_LEFT),
                    'sync_status' => 'provisioned',
                    'provisioned_at' => now()->subDays(60),
                    'last_synced_at' => now()->subHours(2),
                    'metadata_json' => ['seeded' => true],
                ]
            );

            IspConfigServiceMapping::query()->updateOrCreate(
                ['hosting_service_id' => $service->id, 'ispconfig_server_id' => 1],
                [
                    'ispconfig_client_mapping_id' => $clientMapping->id,
                    'ispconfig_website_id' => 'WEB-1-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT),
                    'ispconfig_mail_domain_id' => 'MAIL-1-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT),
                    'ispconfig_database_id' => 'DB-1-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT),
                    'ispconfig_ftp_user_id' => 'FTP-1-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT),
                    'technical_status' => 'active',
                    'last_synced_at' => now()->subHours(2),
                    'metadata_json' => ['seeded' => true],
                ]
            );

            ProvisioningLog::query()->updateOrCreate(
                ['hosting_service_id' => $service->id, 'action' => 'create_hosting_service'],
                [
                    'client_id' => $client->id,
                    'order_id' => $order->id,
                    'provider' => 'ispconfig',
                    'status' => 'completed',
                    'message' => 'Seeded provisioning completed.',
                    'started_at' => now()->subDays(60),
                    'finished_at' => now()->subDays(60)->addMinutes(4),
                ]
            );
        }

        SupportTicket::query()->updateOrCreate(
            ['ticket_number' => 'TCK-2026-0001'],
            [
                'client_id' => $client->id,
                'subject' => 'Email setup support',
                'status' => 'open',
                'priority' => 'normal',
                'latest_message' => 'Please help confirm the correct mail client settings.',
            ]
        );

        NotificationLog::query()->updateOrCreate(
            ['recipient' => $clientUser->email, 'template' => 'invoice_created'],
            [
                'client_id' => $client->id,
                'channel' => 'mail',
                'status' => 'sent',
                'payload' => ['invoice_number' => $invoice->invoice_number],
                'sent_at' => now()->subDays(3),
            ]
        );

        $this->call(ServiceOfferingSeeder::class);
        $this->call(DomainPricingSeeder::class);
        $this->call(ContentSeeder::class);

        $admin->tokens()->delete();
        $clientUser->tokens()->delete();
    }
}
