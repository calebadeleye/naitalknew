<?php

namespace App\Services\NaiGrowth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * NaiGrowth's "check this website" tool, for finding online shops to offer
 * NaiPay to. It reads a site's home page (and its contact page) and reports
 * what is really there: whether it sells online, on which platform, which
 * payment providers it already uses, and the contact details it publishes —
 * so outreach only ever goes to addresses the business put on its own site.
 */
class WebsiteProspectChecker
{
    private const TIMEOUT_SECONDS = 8;

    private const MAX_BYTES = 1_500_000;

    /** Text in the page source => platform. */
    private const PLATFORMS = [
        'cdn.shopify.com' => 'Shopify',
        'woocommerce' => 'WooCommerce (WordPress)',
        'wc-ajax' => 'WooCommerce (WordPress)',
        'bumpa' => 'Bumpa',
        'selar.co' => 'Selar',
        'paystack.shop' => 'Paystack Storefront',
        'flutterwave.store' => 'Flutterwave Store',
        'wixstatic.com' => 'Wix',
        'squarespace' => 'Squarespace',
        'mage/cookies' => 'Magento',
        'magento' => 'Magento',
        'prestashop' => 'PrestaShop',
        'route=checkout' => 'OpenCart',
        'bigcommerce' => 'BigCommerce',
        'ecwid' => 'Ecwid',
        'jumia.com.ng' => 'Jumia (marketplace link)',
        'konga.com' => 'Konga (marketplace link)',
    ];

    /**
     * Platforms that don't prove a shop on their own: a Paystack/Flutterwave
     * payment page is often a donation link, a Wix or Squarespace site is often
     * just a brochure, and a Jumia/Konga link only means they sell elsewhere.
     */
    private const WEAK_PLATFORMS = ['Paystack Storefront', 'Flutterwave Store', 'Wix', 'Squarespace', 'Jumia (marketplace link)', 'Konga (marketplace link)'];

    /** Text in the page source => payment provider already in use. */
    private const PAYMENTS = [
        'paystack' => 'Paystack',
        'flutterwave' => 'Flutterwave',
        'ravepay' => 'Flutterwave',
        'monnify' => 'Monnify',
        'interswitch' => 'Interswitch',
        'remita' => 'Remita',
        'squadco' => 'Squad',
        'opay' => 'OPay',
        'stripe.com' => 'Stripe',
        'paypal' => 'PayPal',
        'naipay' => 'NaiPay',
    ];

    private const SHOP_SIGNALS = [
        'add to cart', 'add-to-cart', 'add_to_cart', 'buy now', 'shop now', 'checkout', '/cart', 'product-price',
        'in stock', 'out of stock', 'shopping bag', 'order now', 'pay on delivery', 'delivery fee',
    ];

    /** @return array<string, mixed> */
    public function check(string $url): array
    {
        $url = $this->normalise($url);
        $home = $this->fetch($url);

        if ($home === null) {
            return [
                'summary' => "Could not open {$url} — the site didn't answer or refused the visit.",
                'url' => $url,
                'reachable' => false,
            ];
        }

        $html = $home['body'];
        $finalUrl = $home['url'];
        $contactHtml = '';

        if ($contactUrl = $this->contactPageUrl($html, $finalUrl)) {
            $contactHtml = $this->fetch($contactUrl)['body'] ?? '';
        }

        $lower = strtolower($html);
        $platforms = $this->matches($lower, self::PLATFORMS);
        $payments = $this->matches(strtolower($html.$contactHtml), self::PAYMENTS);
        $signals = array_values(array_filter(self::SHOP_SIGNALS, fn (string $signal) => str_contains($lower, $signal)));
        $prices = preg_match_all('/(?:₦|&#8358;|NGN|N)\s?\d{1,3}(?:,\d{3})+(?:\.\d{2})?/u', $html);
        $shopPlatform = array_diff($platforms, self::WEAK_PLATFORMS) !== [];
        $sellsOnline = $shopPlatform
            || count($signals) >= 2
            || ($signals !== [] && ($prices >= 3 || $platforms !== []));

        $emails = $this->emails($html.' '.$contactHtml, $finalUrl);
        $phones = $this->phones(strip_tags($html.' '.$contactHtml));
        $whatsapp = preg_match('~(?:wa\.me|api\.whatsapp\.com/send\?phone=)/?(\+?\d{8,15})~i', $html.$contactHtml, $wa) ? $wa[1] : null;

        $title = $this->title($html);
        $description = preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']{0,300})/i', $html, $d) ? html_entity_decode(trim($d[1])) : null;

        $verdict = $sellsOnline ? 'sells online' : 'does not look like an online shop';
        $contact = $emails !== [] ? 'contact email '.implode(', ', $emails) : 'no email address on the site';

        return [
            'summary' => "{$finalUrl}: {$verdict}".($platforms ? ' ('.implode(', ', $platforms).')' : '').'; payments: '.($payments ? implode(', ', $payments) : 'none seen')."; {$contact}.",
            'url' => $finalUrl,
            'reachable' => true,
            'business_name' => $title,
            'description' => $description,
            'page_highlights' => $this->highlights($html),
            'sells_online' => $sellsOnline,
            'platform' => $platforms,
            'payment_providers_seen' => $payments,
            'shop_signals' => $signals,
            'prices_seen' => $prices,
            'contact_emails' => $emails,
            'phones' => $phones,
            'whatsapp' => $whatsapp,
            'contact_page' => $contactUrl ?: null,
        ];
    }

    private function normalise(string $url): string
    {
        $url = trim($url);

        if (! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || ! str_contains($host, '.')) {
            throw new InvalidArgumentException("\"{$url}\" is not a website address.");
        }

        return $url;
    }

    /** @return array{body: string, url: string}|null */
    private function fetch(string $url): ?array
    {
        if (! $this->isPublicHost((string) parse_url($url, PHP_URL_HOST))) {
            return null;
        }

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(5)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; NaiTalkSiteCheck/1.0; +https://www.naitalk.com)', 'Accept' => 'text/html'])
                ->withOptions(['allow_redirects' => ['max' => 4, 'track_redirects' => true]])
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $history = $response->header('X-Guzzle-Redirect-History');
        $finalUrl = $history ? trim((string) Str::afterLast($history, ',')) : $url;

        // A redirect must not lead the check into our own network.
        if (! $this->isPublicHost((string) parse_url($finalUrl, PHP_URL_HOST))) {
            return null;
        }

        return ['body' => substr($response->body(), 0, self::MAX_BYTES), 'url' => $finalUrl];
    }

    protected function isPublicHost(string $host): bool
    {
        if ($host === '' || in_array(strtolower($host), ['localhost'], true)) {
            return false;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    private function contactPageUrl(string $html, string $base): ?string
    {
        if (! preg_match('~<a[^>]+href=["\']([^"\'#]*contact[^"\']*)["\']~i', $html, $match)) {
            return null;
        }

        $href = html_entity_decode($match[1]);

        if (preg_match('~^(mailto|tel|javascript):~i', $href)) {
            return null;
        }

        if (preg_match('~^https?://~i', $href)) {
            return parse_url($href, PHP_URL_HOST) === parse_url($base, PHP_URL_HOST) ? $href : null;
        }

        $root = parse_url($base, PHP_URL_SCHEME).'://'.parse_url($base, PHP_URL_HOST);

        return $root.'/'.ltrim($href, '/');
    }

    /** @return array<int, string> */
    private function matches(string $haystack, array $map): array
    {
        $found = [];

        foreach ($map as $needle => $label) {
            if (str_contains($haystack, $needle)) {
                $found[$label] = $label;
            }
        }

        return array_values($found);
    }

    /** Free mail providers small shops really use for business. */
    private const FREEMAIL = ['gmail.com', 'yahoo.com', 'yahoo.co.uk', 'ymail.com', 'outlook.com', 'hotmail.com', 'live.com', 'icloud.com', 'aol.com', 'protonmail.com', 'proton.me'];

    /** Mailboxes a sales pitch should never go to. */
    private const NOT_FOR_SALES = ['jobs', 'careers', 'career', 'hr', 'recruitment', 'legal', 'privacy', 'dpo', 'abuse', 'noreply', 'no-reply', 'donotreply', 'webmaster', 'postmaster', 'example', 'name', 'email', 'your', 'yourname', 'user', 'test'];

    /** Customer-facing mailboxes, best first. */
    private const PREFERRED = ['hello', 'sales', 'info', 'contact', 'shop', 'orders', 'order', 'customerservice', 'customercare', 'care', 'support', 'enquiries', 'enquiry'];

    /**
     * Only addresses that belong to the business: on its own domain, or a
     * free mailbox (many small shops run on Gmail). Addresses of app makers,
     * themes and trackers that appear in the page source are dropped, and so
     * are jobs/legal/no-reply mailboxes.
     *
     * @return array<int, string>
     */
    private function emails(string $html, string $siteUrl): array
    {
        $html = html_entity_decode(str_ireplace(['[at]', '(at)'], ['@', '@'], $html));
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,24}/i', $html, $found);

        $siteDomain = $this->baseDomain((string) parse_url($siteUrl, PHP_URL_HOST));

        return collect($found[0])
            ->map(fn (string $email) => strtolower(trim($email, '.')))
            ->reject(fn (string $email) => (bool) preg_match('/\.(png|jpe?g|gif|webp|svg|css|js)$/', $email))
            ->filter(function (string $email) use ($siteDomain) {
                [$local, $domain] = explode('@', $email, 2);

                if (in_array($local, self::NOT_FOR_SALES, true)) {
                    return false;
                }

                return $this->baseDomain($domain) === $siteDomain || in_array($domain, self::FREEMAIL, true);
            })
            ->unique()
            ->sortBy(function (string $email) {
                $rank = array_search(Str::before($email, '@'), self::PREFERRED, true);

                return $rank === false ? 99 : $rank;
            })
            ->take(5)
            ->values()
            ->all();
    }

    /** shop.example.com.ng and www.example.com.ng → example.com.ng */
    private function baseDomain(string $host): string
    {
        $host = strtolower(preg_replace('/^www\./', '', $host));
        $parts = explode('.', $host);
        $keep = preg_match('/\.(com|org|net|edu|gov|co)\.[a-z]{2}$/', $host) ? 3 : 2;

        return implode('.', array_slice($parts, -$keep));
    }

    /**
     * What the shop actually shows: its headings and product names, so a
     * pitch can mention something real instead of a generic line.
     *
     * @return array<int, string>
     */
    private function highlights(string $html): array
    {
        $html = (string) preg_replace('~<(script|style|noscript|svg)[^>]*>.*?</\1>~is', ' ', $html);
        preg_match_all('~<(h1|h2|h3)[^>]*>(.*?)</\1>|<[^>]+class=["\'][^"\']*(?:product[-_]?(?:title|name)|card__heading|woocommerce-loop-product__title)[^"\']*["\'][^>]*>(.*?)</~is', $html, $found, PREG_SET_ORDER);

        return collect($found)
            ->map(fn (array $match) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? ''))))))
            ->filter(fn (string $text) => mb_strlen($text) >= 3 && mb_strlen($text) <= 90)
            ->reject(fn (string $text) => (bool) preg_match('/^(menu|cart|search|log ?in|sign ?in|account|close|newsletter|subscribe|your cart|shopping cart|quick view)$/i', $text))
            ->unique(fn (string $text) => strtolower($text))
            ->take(15)
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    private function phones(string $text): array
    {
        preg_match_all('/(?:\+?234[\s\-]?|0)[789][01]\d[\s\-]?\d{3}[\s\-]?\d{4}/', $text, $found);

        return collect($found[0])->map(fn (string $phone) => preg_replace('/[\s\-]/', '', $phone))->unique()->take(3)->values()->all();
    }

    private function title(string $html): ?string
    {
        foreach (['/<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']+)/i', '/<title[^>]*>(.*?)<\/title>/is'] as $pattern) {
            if (preg_match($pattern, $html, $match)) {
                return Str::limit(trim(html_entity_decode(strip_tags($match[1]))), 120);
            }
        }

        return null;
    }
}
