<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Public\TrackingController;
use Illuminate\Support\Str;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * The tracking endpoint drops page views for paths it doesn't know. Its list
 * must match the frontend's own route list, or visits to new pages vanish.
 */
class TrackingKnownPathsTest extends TestCase
{
    use RefreshDatabase;

    private function frontendList(string $name): array
    {
        $source = file_get_contents(base_path('../src/seo/publicRoutes.mjs'));
        $this->assertSame(1, preg_match('/export const '.$name.' = \[(.*?)\];/s', $source, $match), "{$name} not found");
        preg_match_all('/"([^"]+)"/', $match[1], $paths);

        return $paths[1];
    }

    public function test_known_paths_match_the_frontend_route_list(): void
    {
        $this->assertEqualsCanonicalizing($this->frontendList('KNOWN_PREFIXES'), TrackingController::KNOWN_PATH_PREFIXES);
        $this->assertEqualsCanonicalizing($this->frontendList('KNOWN_EXACT_PATHS'), TrackingController::KNOWN_EXACT_PATHS);
    }

    public function test_a_visit_to_the_ssl_page_is_recorded(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36')
            ->postJson('/api/v1/public/track/pageview', [
                'visitor_id' => (string) Str::uuid(),
                'path' => '/ssl-certificate',
                'engagement_tracking' => true,
            ])
            ->assertSuccessful()
            ->assertJsonStructure(['page_view_id']);

        $this->assertDatabaseHas('analytics_page_views', ['path' => '/ssl-certificate']);
    }
}
