<?php

namespace Tests\Feature;

use App\Jobs\ProvisionHostingServiceJob;
use App\Models\AppSetting;
use App\Models\HostingService;
use App\Services\Ssl\FakeCertificateChecker;
use App\Services\Ssl\FreeSsl;
use App\Services\Ssl\LiveCertificateChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesDomainFixtures;
use Tests\Concerns\CreatesHostingFixtures;
use Tests\Concerns\FakesIspConfig;
use Tests\TestCase;

class FreeSslPauseTest extends TestCase
{
    use CreatesDomainFixtures, CreatesHostingFixtures, FakesIspConfig, RefreshDatabase;

    private function site(): HostingService
    {
        $this->fakeIspConfig();
        $this->app->instance(LiveCertificateChecker::class, new FakeCertificateChecker);
        $service = $this->createProvisionableHostingService();
        ProvisionHostingServiceJob::dispatch($service->id);

        return $service->fresh();
    }

    private function url(HostingService $service, string $path = ''): string
    {
        return "/api/v1/client/services/{$service->id}/website{$path}";
    }

    public function test_free_ssl_is_paused_by_default_and_clients_cannot_request_it(): void
    {
        $service = $this->site();
        $token = $service->client->user->createToken('client')->plainTextToken;

        $this->withToken($token)->getJson($this->url($service))->assertOk()
            ->assertJsonPath('ssl.free_available', false)->assertJsonPath('ssl.free_paused', true);
        $this->withToken($token)->postJson($this->url($service, '/ssl/free'))->assertStatus(422)
            ->assertJsonPath('message', 'SSL is now ordered separately. Order an SSL certificate and our team will set it up for you.');

        $this->assertNull($service->fresh()->website_ssl_mode);
    }

    public function test_a_site_that_already_has_free_ssl_can_request_it_again(): void
    {
        $service = $this->site();
        $service->forceFill(['website_ssl_mode' => 'free'])->save();
        $token = $service->client->user->createToken('client')->plainTextToken;

        $this->withToken($token)->postJson($this->url($service, '/ssl/free'))->assertOk()
            ->assertJsonPath('ssl.mode', 'free')->assertJsonPath('ssl.free_available', true);
    }

    public function test_our_team_can_set_up_a_paid_certificate_while_viewing_as_the_client(): void
    {
        $service = $this->site();
        $token = $service->client->user->createToken('admin-impersonation')->plainTextToken;

        $this->withToken($token)->getJson($this->url($service))->assertOk()->assertJsonPath('ssl.free_available', true);
        $this->withToken($token)->postJson($this->url($service, '/ssl/free'))->assertOk()->assertJsonPath('ssl.enabled', true);
    }

    public function test_admin_can_turn_it_back_on_and_the_plans_follow(): void
    {
        $this->seed();
        $admin = $this->domainAdminToken();
        DB::table('hosting_plans')->where('slug', 'starter-website-care')->update(['public_features' => json_encode(['SSL certificate', 'Weekly backups'])]);
        $features = fn () => collect($this->getJson('/api/v1/public/hosting-plans')->assertOk()->json('data') ?? $this->getJson('/api/v1/public/hosting-plans')->json())
            ->firstWhere('slug', 'starter-website-care')['public_features'];

        $this->assertSame(['Weekly backups'], $features());

        $this->withToken($admin)->getJson('/api/v1/admin/settings/free-ssl')->assertOk()->assertJsonPath('enabled', false);
        $this->withToken($admin)->putJson('/api/v1/admin/settings/free-ssl', ['enabled' => true])->assertOk()->assertJsonPath('enabled', true);
        $this->assertTrue(FreeSsl::isEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'free_ssl_setting_changed']);
        $this->assertSame(['SSL certificate', 'Weekly backups'], $features());

        $this->withToken($admin)->putJson('/api/v1/admin/settings/free-ssl', [])->assertStatus(422);
        $this->assertTrue(FreeSsl::isEnabled());
    }

    public function test_clients_cannot_change_the_switch(): void
    {
        $this->seed();
        ['token' => $token] = $this->registerVerifiedDomainClient('ssl-client@example.test');

        $this->withToken($token)->putJson('/api/v1/admin/settings/free-ssl', ['enabled' => true])->assertForbidden();
        $this->assertNull(AppSetting::get(FreeSsl::SETTING_KEY));
    }
}
