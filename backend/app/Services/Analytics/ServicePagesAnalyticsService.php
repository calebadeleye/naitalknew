<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsFunnelEvent;
use App\Models\AnalyticsPageView;
use App\Models\AnalyticsVisit;
use Illuminate\Support\Carbon;

/**
 * Which of our services real people are interested in. For each service it
 * counts three signals:
 *
 *  - service pages:   views of the page(s) that sell it on this site
 *  - articles:        reads of the blog posts that lead to it (some were
 *                     written in the admin, so they have no file in
 *                     resources/blog-posts)
 *  - clicks out:      clicks on links to its own site (NaiPay and Voice live
 *                     on their own subdomains, so their pages aren't here)
 *
 * Every page view is put in exactly one bucket:
 *
 *  - bots:         the visit was flagged as a suspected bot
 *  - unverifiable: the visit predates interaction tracking, so there's no way
 *                  to tell a person from a script
 *  - bounced:      interaction was tracked and there was none
 *  - verified:     interaction was tracked and happened (scroll/mouse/touch/key,
 *                  or 10+ seconds on the page)
 *
 * "Verified" means human-like behaviour from a network that isn't a known
 * bot source. It is not proof: a scraper that fakes interaction from an
 * unlisted network would still land here.
 */
class ServicePagesAnalyticsService
{
    public const GROUPS = [
        'hosting' => [
            'label' => 'Web hosting',
            'pages' => ['/web-hosting'],
            'articles' => ['what-is-web-hosting-and-why-does-your-website-need-it'],
        ],
        'care' => [
            'label' => 'Website Care Plans',
            'pages' => ['/website-care-plans'],
            'articles' => [
                'my-website-was-hacked-what-to-do-now',
                'web-designer-disappeared-how-to-take-back-control-of-your-website',
            ],
        ],
        'domains' => [
            'label' => 'Domains',
            'pages' => ['/domains', '/domain-registration', '/domain-transfer', '/domain-renewal', '/domain-pricing'],
            'articles' => [
                'domain-expired-how-to-get-your-website-and-email-back',
                'com-vs-comng-vs-ng-which-domain-should-your-business-use',
                'how-much-does-domain-registration-cost-in-nigeria',
            ],
        ],
        'email' => [
            'label' => 'Business email (Green Mail)',
            'pages' => ['/business-email-hosting', '/green-mail', '/get-business-email'],
            'articles' => [
                'why-are-my-business-emails-going-to-spam-and-how-to-fix-it',
                'from-webmail-to-green-mail-professional-business-email',
                'why-every-business-needs-a-professional-email-address',
            ],
        ],
        'ssl' => [
            'label' => 'SSL certificates',
            'pages' => ['/ssl-certificate'],
            'articles' => ['why-does-my-website-say-not-secure-and-how-to-fix-it'],
        ],
        'website' => [
            'label' => 'Website design',
            'pages' => ['/website-design', '/get-a-website'],
            'articles' => ['website-design-cost-in-nigeria-what-business-owners-should-know'],
        ],
        'seo' => [
            'label' => 'SEO',
            'pages' => ['/seo-services'],
            'articles' => ['why-cant-customers-find-my-business-on-google'],
        ],
        'voice' => [
            'label' => 'NAI TALK Voice',
            'pages' => [],
            'articles' => [
                'introducing-nai-talk-voice-business-phone-line-in-your-browser',
                'missing-customer-calls-how-to-stop-losing-business',
            ],
            'outbound' => 'voice',
        ],
        'naipay' => [
            'label' => 'NaiPay escrow',
            'pages' => [],
            'articles' => [
                'introducing-naipay-escrow-safe-payments-for-nigerian-buyers-and-sellers',
                'how-to-avoid-online-shopping-scams-in-nigeria',
            ],
            'outbound' => 'naipay',
        ],
        'call' => [
            'label' => 'Naitalk Call (developers)',
            'pages' => ['/naitalk-call'],
            'articles' => ['introducing-naitalk-call-voice-calls-for-developers'],
        ],
    ];

    public function overview(?string $from = null, ?string $to = null): array
    {
        $rangeEnd = $to ? Carbon::parse($to)->endOfDay() : now();
        $rangeStart = $from ? Carbon::parse($from)->startOfDay() : (clone $rangeEnd)->subDays(29)->startOfDay();

        // path => [group key, kind]
        $pathIndex = [];
        foreach (self::GROUPS as $key => $group) {
            foreach ($group['pages'] as $path) {
                $pathIndex[$path] = [$key, 'page'];
            }
            foreach ($group['articles'] as $slug) {
                $pathIndex["/blog/{$slug}"] = [$key, 'article'];
            }
        }

        $allPaths = array_keys($pathIndex);
        $placeholders = implode(',', array_fill(0, count($allPaths), '?'));

        $rows = AnalyticsPageView::query()
            ->join('analytics_visits', 'analytics_visits.id', '=', 'analytics_page_views.analytics_visit_id')
            ->whereBetween('analytics_page_views.viewed_at', [$rangeStart, $rangeEnd])
            ->whereRaw("TRIM(TRAILING '/' FROM SUBSTRING_INDEX(analytics_page_views.path, '?', 1)) in ({$placeholders})", $allPaths)
            ->get([
                'analytics_page_views.path as path',
                'analytics_visits.visitor_id as visitor_id',
                'analytics_visits.suspected_bot_reason as bot_reason',
                'analytics_visits.engagement_tracked as tracked',
                'analytics_visits.engaged_at as engaged_at',
            ]);

        $emptyBuckets = ['verified' => 0, 'unverifiable' => 0, 'bounced' => 0, 'bots' => 0];
        $pathCounts = [];
        // group key => kind => visitor id => true
        $verified = [];
        $pageVisitorsAll = [];

        foreach ($rows as $row) {
            $path = rtrim(explode('?', $row->path, 2)[0], '/');
            [$groupKey, $kind] = $pathIndex[$path];
            $bucket = $this->bucketFor($row);
            $pathCounts[$path] ??= $emptyBuckets;
            $pathCounts[$path][$bucket]++;

            if ($bucket === 'verified') {
                $verified[$groupKey][$kind][$row->visitor_id] = true;
                if ($kind === 'page') {
                    $pageVisitorsAll[$row->visitor_id] = true;
                }
            }
        }

        $outboundVisitors = $this->outboundVisitors($rangeStart, $rangeEnd);

        $groups = [];
        $pagesByGroup = [];
        $totals = $emptyBuckets + ['total' => 0];

        foreach (self::GROUPS as $key => $group) {
            $groupPageTotals = $emptyBuckets;
            $rowsForGroup = [];

            foreach ([...array_map(fn ($p) => [$p, 'page'], $group['pages']), ...array_map(fn ($s) => ["/blog/{$s}", 'article'], $group['articles'])] as [$path, $kind]) {
                $counts = $pathCounts[$path] ?? $emptyBuckets;
                $total = array_sum($counts);
                $rowsForGroup[] = ['path' => $path, 'group' => $group['label'], 'kind' => $kind] + $counts + ['total' => $total];

                if ($kind === 'page') {
                    foreach ($counts as $bucket => $count) {
                        $groupPageTotals[$bucket] += $count;
                        $totals[$bucket] += $count;
                    }
                    $totals['total'] += $total;
                }
            }

            $pageVisitors = $verified[$key]['page'] ?? [];
            $articleReaders = $verified[$key]['article'] ?? [];
            $clickers = isset($group['outbound']) ? ($outboundVisitors[$group['outbound']] ?? []) : [];

            $groups[] = [
                'key' => $key,
                'label' => $group['label'],
                'has_pages' => $group['pages'] !== [],
                'tracks_clicks_out' => isset($group['outbound']),
                'interested_people' => count($pageVisitors + $articleReaders + $clickers),
                'verified_visitors' => count($pageVisitors),
                'article_readers' => count($articleReaders),
                'clicked_out' => count($clickers),
                'verified_views' => $groupPageTotals['verified'],
                'total_views' => array_sum($groupPageTotals),
                'bot_views' => $groupPageTotals['bots'],
            ];
            $pagesByGroup[$key] = $rowsForGroup;
        }

        // Most interest first, so the card answers "what do people want?".
        // Ties keep the order above (stable sort).
        usort($groups, fn (array $a, array $b) => [$b['interested_people'], $b['total_views']] <=> [$a['interested_people'], $a['total_views']]);
        $pages = collect($groups)->flatMap(fn (array $g) => $pagesByGroup[$g['key']])->values()->all();

        $totals['verified_visitors'] = count($pageVisitorsAll);

        $verificationStart = AnalyticsVisit::query()->where('engagement_tracked', true)->min('started_at');
        $clicksOutStart = AnalyticsFunnelEvent::query()->where('funnel', FunnelDefinitions::OUTBOUND_FUNNEL)->min('created_at');

        return [
            'date_range' => ['from' => $rangeStart->toDateString(), 'to' => $rangeEnd->toDateString()],
            'verification_started_on' => $verificationStart ? Carbon::parse($verificationStart)->toDateString() : null,
            'clicks_out_started_on' => $clicksOutStart ? Carbon::parse($clicksOutStart)->toDateString() : null,
            'groups' => $groups,
            'pages' => $pages,
            'totals' => $totals,
        ];
    }

    /**
     * service key => visitor id => true, for people who clicked a link to
     * that service's own site. Visitors whose every visit was a bot are left
     * out, the same rule the funnels use.
     *
     * @return array<string, array<string, true>>
     */
    private function outboundVisitors(Carbon $from, Carbon $to): array
    {
        $botOnly = AnalyticsVisit::query()
            ->select('visitor_id')
            ->groupBy('visitor_id')
            ->havingRaw('sum(case when suspected_bot_reason is null then 1 else 0 end) = 0');

        $result = [];
        AnalyticsFunnelEvent::query()
            ->where('funnel', FunnelDefinitions::OUTBOUND_FUNNEL)
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('visitor_id', $botOnly)
            ->get(['event_name', 'visitor_id'])
            ->each(function (AnalyticsFunnelEvent $event) use (&$result) {
                $result[$event->event_name][$event->visitor_id] = true;
            });

        return $result;
    }

    private function bucketFor(object $row): string
    {
        if ($row->bot_reason) {
            return 'bots';
        }

        if (! $row->tracked) {
            return 'unverifiable';
        }

        return $row->engaged_at ? 'verified' : 'bounced';
    }
}
