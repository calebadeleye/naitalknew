<?php

namespace App\Services\Analytics;

/**
 * Single source of truth for which funnel/event_name pairs the tracking
 * endpoint accepts, their order, and their admin-facing labels. Two
 * funnels, matching the two customer journeys the site actually has —
 * combining them would mix "requested a website design quote" with
 * "bought hosting" in one misleading chart.
 */
class FunnelDefinitions
{
    public const FUNNELS = [
        'domain_hosting' => [
            'label' => 'Domains & Hosting',
            'steps' => [
                'domain_search' => 'Searched a domain',
                'hosting_plan_view' => 'Viewed hosting plans',
                'hosting_plan_buy_click' => 'Clicked Buy on a plan',
                'checkout_begin' => 'Started checkout',
                'purchase' => 'Completed purchase',
            ],
        ],
        'website_quote' => [
            'label' => 'Website Design Quote',
            'steps' => [
                'website_quote_view' => 'Viewed the quote form',
                'website_quote_submit' => 'Submitted the quote request',
            ],
        ],
    ];

    /**
     * Not a funnel: clicks on links that leave this site for one of our
     * services that lives on its own site (NaiPay, NAI TALK Voice). Stored
     * as funnel "outbound" with the service key as the event name, so the
     * admin Service Interest card can count people who went to look.
     */
    public const OUTBOUND_FUNNEL = 'outbound';

    public const OUTBOUND_SERVICES = [
        'naipay' => 'naipay.naitalk.com',
        'voice' => 'voice.naitalk.com',
    ];

    /** Every funnel name the tracking endpoint accepts. */
    public static function acceptedFunnels(): array
    {
        return [...array_keys(self::FUNNELS), self::OUTBOUND_FUNNEL];
    }

    public static function isValidEvent(string $funnel, string $eventName): bool
    {
        if ($funnel === self::OUTBOUND_FUNNEL) {
            return isset(self::OUTBOUND_SERVICES[$eventName]);
        }

        return isset(self::FUNNELS[$funnel]['steps'][$eventName]);
    }
}
