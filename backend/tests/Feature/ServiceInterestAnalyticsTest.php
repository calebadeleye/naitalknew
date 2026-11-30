<?php

namespace Tests\Feature;

use App\Models\AnalyticsFunnelEvent;
use App\Services\Analytics\FunnelDefinitions;
use App\Services\Analytics\ServicePagesAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ServiceInterestAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    /** Posts written in the admin, so they exist only in the database. */
    private const ADMIN_WRITTEN_POSTS = [
        'what-is-web-hosting-and-why-does-your-website-need-it',
        'com-vs-comng-vs-ng-which-domain-should-your-business-use',
        'how-much-does-domain-registration-cost-in-nigeria',
        'why-every-business-needs-a-professional-email-address',
        'website-design-cost-in-nigeria-what-business-owners-should-know',
    ];

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    public function test_a_click_out_to_naipay_is_recorded(): void
    {
        $visitor = (string) Str::uuid();

        $this->withHeader('User-Agent', self::BROWSER)
            ->postJson('/api/v1/public/track/event', [
                'visitor_id' => $visitor,
                'funnel' => 'outbound',
                'event_name' => 'naipay',
                'properties' => ['from' => '/blog/how-to-avoid-online-shopping-scams-in-nigeria'],
            ])
            ->assertCreated();

        $this->assertDatabaseHas('analytics_funnel_events', ['visitor_id' => $visitor, 'funnel' => 'outbound', 'event_name' => 'naipay']);
    }

    public function test_an_unknown_click_out_target_is_refused(): void
    {
        $this->withHeader('User-Agent', self::BROWSER)
            ->postJson('/api/v1/public/track/event', [
                'visitor_id' => (string) Str::uuid(),
                'funnel' => 'outbound',
                'event_name' => 'purchase',
            ])
            ->assertStatus(422);

        $this->assertSame(0, AnalyticsFunnelEvent::query()->count());
    }

    public function test_click_outs_do_not_become_a_funnel_chart(): void
    {
        $this->assertArrayNotHasKey(FunnelDefinitions::OUTBOUND_FUNNEL, FunnelDefinitions::FUNNELS);
    }

    public function test_every_service_has_existing_articles_and_known_click_outs(): void
    {
        $seenPaths = [];

        foreach (ServicePagesAnalyticsService::GROUPS as $key => $group) {
            $this->assertTrue($group['pages'] !== [] || isset($group['outbound']), "{$key} has nothing to count");

            foreach ($group['articles'] as $slug) {
                if (! in_array($slug, self::ADMIN_WRITTEN_POSTS, true)) {
                    $this->assertFileExists(resource_path("blog-posts/{$slug}.md"), "{$key} lists a missing article");
                }
                $seenPaths[] = "/blog/{$slug}";
            }

            if (isset($group['outbound'])) {
                $this->assertArrayHasKey($group['outbound'], FunnelDefinitions::OUTBOUND_SERVICES);
            }

            array_push($seenPaths, ...$group['pages']);
        }

        $this->assertSame($seenPaths, array_unique($seenPaths), 'A path is counted for two services');
    }
}
