<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Four fixed-price website packages (see "NAI TALK SME Website Packages"):
 * the website build, hosting, SSL and business email in one first-year price.
 * Ordered and paid online; the domain is added at the price for its extension.
 * From year two the website renews at ₦40,000 (₦25,000 hosting + ₦15,000 SSL).
 */
return new class extends Migration
{
    private const PROMISE = 'within 7 working days after we receive your content';

    public function up(): void
    {
        $common = [
            'Hosting, SSL security and business email on your own domain',
            'Domain name at the price for the extension you choose',
        ];

        $packages = [
            ['website-package-ecommerce', 'E-commerce Website Package (first year)', 20000000, 'An online shop with a cart, online payments and WhatsApp ordering, plus hosting, SSL and business email. For shops and vendors who sell online.', [
                'An online store with your products, prices and photos',
                'A cart and online payments, with NaiPay available for buyers who want their money held until delivery',
                'Order buttons that send customers straight to your WhatsApp',
            ], 11],
            ['website-package-business', 'Business Website Package (first year)', 16000000, 'A professional website with WhatsApp buttons and an enquiry form, plus hosting, SSL and business email. For spas, clinics, salons, consultants and trades.', [
                'A professional website with your services, prices and contact details',
                'WhatsApp and call buttons on every page, so enquiries reach you directly',
                'A booking or enquiry form',
            ], 12],
            ['website-package-school', 'School Website Package (first year)', 16000000, 'A school website with an admissions form and a news page, plus hosting, SSL and business email. For schools, creches and training centres.', [
                'A school website with your programs, fees information and contact details',
                'An admissions or enquiry form for parents',
                'A news and announcements page',
            ], 13],
            ['website-package-church-ngo', 'Church and NGO Website Package (first year)', 16000000, 'A website with an events page and a donations page, plus hosting, SSL and business email. For churches, mosques and nonprofits.', [
                'A website with your story, programs and contact details',
                'An events page',
                'A donations page, with NaiPay available if you want it',
            ], 14],
        ];

        foreach ($packages as [$slug, $name, $price, $description, $benefits, $order]) {
            if (DB::table('service_offerings')->where('slug', $slug)->exists()) {
                continue;
            }

            DB::table('service_offerings')->insert([
                'name' => $name,
                'slug' => $slug,
                'category' => 'website_package',
                'short_description' => $description,
                'benefits' => json_encode(array_merge($benefits, $common, ['Renews from year two at ₦40,000 a year (₦25,000 hosting + ₦15,000 SSL)'])),
                'price_kobo' => $price,
                'billing_type' => 'one_time',
                'is_quote_only' => false,
                'is_orderable' => true,
                'requires_domain' => true,
                'setup_promise' => self::PROMISE,
                'is_active' => true,
                'sort_order' => $order,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('service_offerings')->where('category', 'website_package')->delete();
    }
};
