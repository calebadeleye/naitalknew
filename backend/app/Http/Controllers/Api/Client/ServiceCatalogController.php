<?php

namespace App\Http\Controllers\Api\Client;

use App\Http\Controllers\Controller;
use App\Models\HostingAddOn;
use App\Models\HostingPlan;
use App\Models\ServiceOffering;
use App\Services\Billing\Money;
use App\Services\Ssl\FreeSsl;

class ServiceCatalogController extends Controller
{
    public function __invoke()
    {
        $hostingPlans = HostingPlan::query()
            ->where('is_active', true)
            ->where('is_public', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (HostingPlan $plan) => [
                'name' => $plan->name,
                'slug' => $plan->slug,
                'category' => $plan->isEmailOnly() ? 'email' : 'hosting',
                'short_description' => $plan->short_description,
                'benefits' => FreeSsl::planFeatures($plan->public_features),
                // Website Care plans are sold per year (the monthly figure is only
                // the yearly price divided by 12), so lead with what is actually billed.
                'starting_price' => Money::naira($plan->annual_price_kobo > 0 ? $plan->annual_price_kobo : $plan->monthly_price_kobo),
                'billing_type' => $plan->annual_price_kobo > 0 ? 'yearly' : 'monthly',
                'is_quote_only' => false,
                'order_route' => '/client/order/hosting?'.($plan->isEmailOnly() ? 'type=email&' : '').'plan='.$plan->slug,
            ]);

        $addOns = HostingAddOn::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (HostingAddOn $addOn) => [
                'name' => $addOn->name,
                'slug' => $addOn->slug,
                'category' => 'add_on',
                'short_description' => $addOn->description,
                'benefits' => [],
                'starting_price' => Money::naira($addOn->annual_price_kobo > 0 ? $addOn->annual_price_kobo : $addOn->monthly_price_kobo),
                'billing_type' => $addOn->annual_price_kobo > 0 ? 'yearly' : 'monthly',
                'is_quote_only' => false,
                'order_route' => '/client/order/hosting',
            ]);

        $offerings = ServiceOffering::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ServiceOffering $offering) => [
                'name' => $offering->name,
                'slug' => $offering->slug,
                'category' => $offering->category,
                'short_description' => $offering->short_description,
                'benefits' => $offering->benefits ?? [],
                'starting_price' => $offering->price_kobo ? Money::naira($offering->price_kobo) : null,
                'billing_type' => $offering->billing_type,
                'is_quote_only' => $offering->is_quote_only,
                'order_route' => $offering->is_quote_only
                    ? '/client/support/tickets/new?topic='.$offering->slug
                    : ($offering->is_orderable ? '/client/order/service?offering='.$offering->slug : null),
            ]);

        return response()->json([
            'data' => $hostingPlans->concat($addOns)->concat($offerings)->values(),
        ]);
    }
}
