<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsFunnelEvent;
use App\Models\AnalyticsPageView;
use App\Models\AnalyticsVisit;
use App\Services\Analytics\BotSuspicionService;
use App\Services\Analytics\FunnelDefinitions;
use App\Services\Analytics\GeoIpLookupService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * First-party visit tracking for the admin analytics dashboard. Deliberately
 * not named "analytics" in the URL/response shape beyond what's needed —
 * this is a same-origin API endpoint the site's own frontend calls, not a
 * third-party script, so it isn't subject to the ad-blocker/consent issues
 * a Google Analytics or GTM tag would be.
 */
class TrackingController extends Controller
{
    private const SESSION_GAP_MINUTES = 30;

    private const BOT_USER_AGENT_MARKERS = [
        'bot', 'spider', 'crawl', 'slurp', 'curl/', 'wget/', 'python-requests', 'headlesschrome',
    ];

    /**
     * This is a client-side-routed SPA with no server-rendered PHP pages, so
     * any of these appearing in a reported path is a vulnerability scanner
     * probing for a WordPress/PHP exploit, not a real page — e.g. the
     * `/ad-redirect/{encrypted-payload}` scans that showed up in production
     * analytics, which is Laravel's own encryption payload shape being
     * lobbed at random sites hoping for a deserialization bug. Not
     * exhaustive; just the well-known, high-signal cases.
     */
    private const SUSPICIOUS_PATH_MARKERS = [
        '.php', '.aspx', '.jsp', '.cgi', '.env', '.git/',
        'wp-admin', 'wp-content', 'wp-login', 'wp-json', 'wp-includes', 'xmlrpc',
        'phpmyadmin', 'pma/', 'ad-redirect', '/vendor/', 'cgi-bin',
    ];

    private const MAX_PLAUSIBLE_PATH_LENGTH = 300;

    /**
     * Mirrors KNOWN_PREFIXES in src/seo/publicRoutes.mjs (itself kept in
     * sync with the route if-chain in src/App.tsx) — the frontend's own
     * source of truth for "is this URL part of the app at all," reused here
     * so a scanner spoofing a normal browser User-Agent and guessing a
     * plausible-but-fake path (e.g. "/industries/oil-gas-energy", never a
     * real page here) can't pass as a visit just because its UA isn't
     * obviously a bot. Keep this in sync when a public route is added or
     * removed there (TrackingKnownPathsTest fails when they drift: until
     * 2026-11-30 every visit to /green-mail, /ssl-certificate, /naitalk-call
     * and /get-business-email was silently dropped).
     */
    public const KNOWN_PATH_PREFIXES = [
        '/admin', '/client', '/domains', '/domain-registration', '/domain-transfer',
        '/domain-renewal', '/domain-pricing', '/web-hosting', '/website-care-plans',
        '/website-design', '/business-email-hosting', '/green-mail', '/ssl-certificate',
        '/website-packages', '/odoo-hosting', '/naitalk-call', '/seo-services', '/blog',
        '/knowledge-base', '/faqs', '/how-to-pay', '/service-status', '/about',
        '/contact', '/portfolio', '/privacy-policy', '/terms-of-service', '/refund-policy',
    ];

    public const KNOWN_EXACT_PATHS = ['/', '/get-a-website', '/get-a-website/thank-you', '/get-business-email'];

    public function pageview(Request $request, GeoIpLookupService $geoIp, BotSuspicionService $botSuspicion)
    {
        $payload = $request->validate([
            'visitor_id' => ['required', 'uuid'],
            'path' => ['required', 'string', 'max:500'],
            'title' => ['nullable', 'string', 'max:255'],
            'referrer' => ['nullable', 'string', 'max:500'],
            'engagement_tracking' => ['nullable', 'boolean'],
        ]);

        if ($this->looksLikeBot($request) || $this->looksLikeJunkPath($payload['path'])) {
            return response()->json(['ignored' => true], 202);
        }

        $now = now();

        $visit = AnalyticsVisit::query()
            ->where('visitor_id', $payload['visitor_id'])
            ->where('last_seen_at', '>=', $now->copy()->subMinutes(self::SESSION_GAP_MINUTES))
            ->orderByDesc('last_seen_at')
            ->first();

        if (! $visit) {
            $geo = $geoIp->lookup((string) $request->ip());

            $visit = AnalyticsVisit::query()->create([
                'visitor_id' => $payload['visitor_id'],
                'entry_path' => $payload['path'],
                'referrer' => $payload['referrer'] ?? null,
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'device_type' => $this->detectDeviceType((string) $request->userAgent()),
                'engagement_tracked' => (bool) ($payload['engagement_tracking'] ?? false),
                'suspected_bot_reason' => $botSuspicion->reasonFor($request->userAgent(), $geo['asn']),
                'network' => $geo['network'],
                'country' => $geo['country'],
                'country_code' => $geo['country_code'],
                'city' => $geo['city'],
                'ip_hash' => hash('sha256', $request->ip().config('app.key')),
                'started_at' => $now,
                'last_seen_at' => $now,
            ]);

            $botSuspicion->flagUaBurst($visit);
        } else {
            $visit->update(['last_seen_at' => $now]);
        }

        $pageView = $visit->pageViews()->create([
            'path' => $payload['path'],
            'title' => $payload['title'] ?? null,
            'viewed_at' => $now,
        ]);

        return response()->json(['page_view_id' => $pageView->id]);
    }

    public function heartbeat(Request $request)
    {
        $payload = $request->validate([
            'page_view_id' => ['required', 'integer', 'exists:analytics_page_views,id'],
            'duration_seconds' => ['required', 'integer', 'min:0', 'max:21600'],
            'engaged' => ['nullable', 'boolean'],
        ]);

        $pageView = AnalyticsPageView::query()->find($payload['page_view_id']);
        if (! $pageView) {
            return response()->json(['ignored' => true], 202);
        }

        $pageView->update(['duration_seconds' => $payload['duration_seconds']]);

        $visit = $pageView->visit;
        $visit->last_seen_at = now();
        if (($payload['engaged'] ?? false) && ! $visit->engaged_at) {
            $visit->engaged_at = now();
        }
        $visit->save();

        return response()->json(['ok' => true]);
    }

    public function event(Request $request)
    {
        $payload = $request->validate([
            'visitor_id' => ['required', 'uuid'],
            'funnel' => ['required', 'string', Rule::in(FunnelDefinitions::acceptedFunnels())],
            'event_name' => ['required', 'string'],
            'properties' => ['nullable', 'array'],
            'value_kobo' => ['nullable', 'integer', 'min:0'],
        ]);

        if (! FunnelDefinitions::isValidEvent($payload['funnel'], $payload['event_name'])) {
            return response()->json(['message' => 'Unknown funnel event.'], 422);
        }

        if ($this->looksLikeBot($request)) {
            return response()->json(['ignored' => true], 202);
        }

        AnalyticsFunnelEvent::query()->create([
            'visitor_id' => $payload['visitor_id'],
            'funnel' => $payload['funnel'],
            'event_name' => $payload['event_name'],
            'properties' => $payload['properties'] ?? null,
            'value_kobo' => $payload['value_kobo'] ?? null,
        ]);

        return response()->json(['ok' => true], 201);
    }

    /**
     * A deliberately simple, dependency-free classifier — good enough to
     * split "mobile vs desktop vs tablet" for the admin analytics dashboard
     * without pulling in a full user-agent parsing library.
     */
    private function detectDeviceType(string $userAgent): string
    {
        $ua = strtolower($userAgent);

        if (str_contains($ua, 'ipad') || (str_contains($ua, 'android') && ! str_contains($ua, 'mobile'))) {
            return 'tablet';
        }

        if (str_contains($ua, 'mobile') || str_contains($ua, 'iphone') || str_contains($ua, 'ipod') || str_contains($ua, 'windows phone')) {
            return 'mobile';
        }

        return 'desktop';
    }

    private function looksLikeJunkPath(string $path): bool
    {
        if (strlen($path) > self::MAX_PLAUSIBLE_PATH_LENGTH) {
            return true;
        }

        $lowerPath = strtolower($path);
        foreach (self::SUSPICIOUS_PATH_MARKERS as $marker) {
            if (str_contains($lowerPath, $marker)) {
                return true;
            }
        }

        return ! $this->isKnownPath($path);
    }

    private function isKnownPath(string $path): bool
    {
        $pathname = rtrim(explode('?', $path, 2)[0], '/') ?: '/';

        if (in_array($pathname, self::KNOWN_EXACT_PATHS, true)) {
            return true;
        }

        foreach (self::KNOWN_PATH_PREFIXES as $prefix) {
            if (str_starts_with($pathname, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeBot(Request $request): bool
    {
        $userAgent = strtolower((string) $request->userAgent());

        if ($userAgent === '') {
            return true;
        }

        foreach (self::BOT_USER_AGENT_MARKERS as $marker) {
            if (str_contains($userAgent, $marker)) {
                return true;
            }
        }

        return false;
    }
}
