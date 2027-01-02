<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\HostingAddOn;
use App\Models\HostingPlan;
use App\Models\ServiceOffering;
use App\Services\Billing\VatCalculator;
use App\Services\Billing\Money;
use App\Services\Ssl\FreeSsl;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    /**
     * Customer-facing package list. Deliberately excludes technical fields
     * (storage, bandwidth, website/database counts, SSH/SFTP, PHP version,
     * etc.) — those live in HostingPlan::$internal_limits/configuration_json
     * for provisioning and the admin dashboard only. Business owners see
     * plain-English benefits via public_features instead.
     */
    public function hostingPlans(Request $request)
    {
        // Website plans by default (every existing pricing grid); the email-only
        // plans only when asked for (?type=email) — they're sold on their own.
        $emailOnly = $request->query('type') === 'email';

        return HostingPlan::query()
            ->where('is_active', true)
            ->where('is_public', true)
            ->when($emailOnly, fn ($query) => $query->where('plan_type', HostingPlan::TYPE_EMAIL))
            ->when(! $emailOnly, fn ($query) => $query->where(fn ($q) => $q->whereNull('plan_type')->orWhere('plan_type', '!=', HostingPlan::TYPE_EMAIL)))
            ->orderBy('sort_order')
            ->get()
            ->map(fn (HostingPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'slug' => $plan->slug,
                'short_description' => $plan->short_description,
                'monthly_price' => Money::naira($plan->monthly_price_kobo),
                'annual_price' => Money::naira($plan->annual_price_kobo),
                'currency' => $plan->currency,
                'storage_allocation' => $plan->storage_allocation,
                'websites' => $plan->websites,
                'unlimited_email' => $plan->email_accounts >= HostingPlan::UNLIMITED_EMAIL_ACCOUNTS,
                'email_accounts' => $plan->email_accounts,
                'plan_type' => $plan->plan_type,
                'display_badge' => $plan->display_badge,
                'is_popular' => $plan->is_popular,
                'is_recommended' => $plan->is_recommended,
                'cta_label' => $plan->cta_label ?: 'Choose plan',
                'sort_order' => $plan->sort_order,
                'public_features' => FreeSsl::planFeatures($plan->public_features),
            ]);
    }

    /**
     * Checkout-orderable add-ons only. Website Migration is intentionally
     * excluded — it has no fixed price (cost depends on the source site's
     * size/complexity and is quoted after the client is contacted), so it
     * can't be a fixed-price checkbox line item here. It still appears on
     * the client Services Catalogue as a "contact us" item.
     */
    public function addOns()
    {
        return HostingAddOn::query()
            ->where('is_active', true)
            ->where('slug', '!=', 'website-migration')
            ->orderBy('name')
            ->get()
            ->map(fn (HostingAddOn $addOn) => [
                'name' => $addOn->name,
                'slug' => $addOn->slug,
                'description' => $addOn->description,
                'monthly_price' => Money::naira($addOn->monthly_price_kobo),
                'annual_price' => Money::naira($addOn->annual_price_kobo),
            ]);
    }

    /**
     * Lets the pre-checkout Order Summary/Review pages compute a subtotal +
     * VAT + estimated-total preview without hardcoding the VAT percentage —
     * the authoritative figure is still whatever CheckoutService returns on
     * the invoice once the order is actually created.
     */
    public function billingConfig()
    {
        return response()->json([
            // The rate that would be charged right now (0 while VAT is switched off).
            'vat_rate' => VatCalculator::currentRate(),
            'vat_enabled' => VatCalculator::isEnabled(),
            'configured_vat_rate' => (float) config('billing.vat_rate'),
        ]);
    }

    /** A service that can be ordered online on its own (e.g. the SSL certificate), for its public page. */
    public function serviceOffering(string $slug, VatCalculator $vat)
    {
        $offering = ServiceOffering::query()->where('slug', $slug)->where('is_active', true)->where('is_orderable', true)->firstOrFail();
        $withVat = $vat->calculate((int) $offering->price_kobo, 0);

        return response()->json([
            'name' => $offering->name,
            'slug' => $offering->slug,
            'short_description' => $offering->short_description,
            'benefits' => $offering->benefits ?? [],
            'price_kobo' => (int) $offering->price_kobo,
            'price' => Money::naira((int) $offering->price_kobo),
            'vat_rate' => $withVat['vat_rate'],
            'total_kobo' => $withVat['total_kobo'],
            'billing_type' => $offering->billing_type,
            'requires_domain' => $offering->requires_domain,
            'setup_promise' => $offering->setup_promise,
            'category' => $offering->category,
        ]);
    }
}
