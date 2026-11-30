<?php

namespace App\Http\Controllers\Api\Public;

use App\Exceptions\SpaceshipApiException;
use App\Http\Controllers\Controller;
use App\Models\DomainPricing;
use App\Services\Billing\Money;
use App\Services\Domains\DomainNameValidator;
use App\Services\Domains\DomainPricingService;
use App\Services\Domains\SpaceshipDomainAvailabilityService;
use Illuminate\Http\Request;

class DomainSearchController extends Controller
{
    public function search(Request $request, SpaceshipDomainAvailabilityService $availability)
    {
        if (is_string($request->query('domain'))) {
            $request->merge(['domain' => DomainNameValidator::cleanSearchInput($request->query('domain'))]);
        }

        $payload = $request->validate([
            'domain' => ['required', 'string', 'max:255', DomainNameValidator::rule()],
        ]);

        try {
            return response()->json($availability->search($payload['domain']));
        } catch (SpaceshipApiException $exception) {
            // Spaceship is the sole source of truth for availability — if it's
            // unreachable we never fabricate a result, we just say so plainly.
            return response()->json([
                'message' => 'Domain search is temporarily unavailable. Please try again shortly.',
            ], 503);
        }
    }

    /**
     * Feeds the marketing TLD price cards on the public domains landing
     * page — real admin-configured prices, never hardcoded numbers.
     */
    public function pricing(DomainPricingService $pricing)
    {
        $rows = DomainPricing::query()->where('status', 'active')->orderBy('tld')->get();

        return response()->json([
            'data' => $rows->map(function (DomainPricing $row) use ($pricing) {
                $price = $pricing->priceFor($row->tld);

                return [
                    'tld' => $row->tld,
                    'registration_price_kobo' => $price['registration_kobo'] ?? null,
                    'registration_price' => $price ? Money::naira($price['registration_kobo']) : null,
                ];
            })->values(),
        ]);
    }

    /**
     * Full pricing table (registration/renewal/transfer) for the /domain-pricing
     * page — same customer-price rule as everywhere else, never the raw
     * Spaceship cost.
     */
    public function pricingTable(DomainPricingService $pricing)
    {
        $bestFor = [
            '.com' => 'Global businesses',
            '.com.ng' => 'Nigerian businesses',
            '.ng' => 'Premium Nigerian identity',
            '.org' => 'Organizations and NGOs',
            '.net' => 'Networks and technology brands',
        ];

        $rows = DomainPricing::query()->where('status', 'active')->orderBy('tld')->get();
        $priced = $rows->map(function (DomainPricing $row) use ($pricing, $bestFor) {
            $price = $pricing->priceFor($row->tld);

            if (! $price) {
                return null;
            }

            return [
                'tld' => $row->tld,
                'registration_price_kobo' => $price['registration_kobo'],
                'renewal_price_kobo' => $price['renewal_kobo'],
                'transfer_price_kobo' => $price['transfer_kobo'],
                'registration_price' => Money::naira($price['registration_kobo']),
                'renewal_price' => Money::naira($price['renewal_kobo']),
                'transfer_price' => Money::naira($price['transfer_kobo']),
                'best_for' => $bestFor[$row->tld] ?? 'Nigerian and global businesses',
            ];
        })->filter()->values();

        return response()->json(['data' => $priced, 'available' => $priced->isNotEmpty()]);
    }
}
