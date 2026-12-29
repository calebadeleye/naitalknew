<?php

namespace App\Services\Ssl;

use App\Models\AppSetting;
use App\Models\HostingService;

/**
 * Whether clients may switch on a free certificate themselves. Paused by
 * default: SSL is sold as its own yearly service. An admin turns it back on
 * from Admin > SSL Certificates.
 *
 * Pausing only stops new requests. Sites that already have a free certificate
 * keep it, and ISPConfig goes on renewing it.
 */
class FreeSsl
{
    public const SETTING_KEY = 'free_ssl_enabled';

    public const PLAN_FEATURE = 'SSL certificate';

    public static function isEnabled(): bool
    {
        return (bool) AppSetting::get(self::SETTING_KEY, false);
    }

    /**
     * While paused, two cases still go through: a site already on a free
     * certificate (so it can be requested again if it breaks), and our own
     * team using "view as client", which is how a paid SSL order is set up.
     */
    public static function canRequest(HostingService $service, bool $isAdminViewingAsClient): bool
    {
        return $isAdminViewingAsClient || $service->website_ssl_mode === 'free' || self::isEnabled();
    }

    /**
     * What a plan lists on the sales pages: SSL only while it comes with the plan.
     *
     * @param  array<int, string>|null  $features
     * @return array<int, string>
     */
    public static function planFeatures(?array $features): array
    {
        $features ??= [];

        return self::isEnabled() ? $features : array_values(array_filter(
            $features,
            fn (string $feature) => strcasecmp(trim($feature), self::PLAN_FEATURE) !== 0,
        ));
    }
}
