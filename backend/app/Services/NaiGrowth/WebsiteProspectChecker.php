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

    private const SSL_PROBLEM = 'SSL certificate problem — browsers warn visitors the site is "Not secure"';

    private const SHOP_SIGNALS = [
        'add to cart', 'add-to-cart', 'add_to_cart', 'buy now', 'shop now', 'checkout', '/cart', 'product-price',
        'in stock', 'out of stock', 'shopping bag', 'order now', 'pay on delivery', 'delivery fee',
    ];

    /** @return array<string, mixed> */
    public function check(string $url): array
    {
        $url = $this->normalise($url);
        $issues = [];
        $home = $this->fetch($url);

        // A broken certificate is a lead in itself: note it, then read the site anyway.
        if (($home['error'] ?? null) === 'ssl') {
            $issues[] = self::SSL_PROBLEM;
            $home = $this->fetch($url, verifySsl: false);
        }

        // Nothing on https at all: does the site only work on plain http?
        if (isset($home['error']) && in_array($home['error'], ['connection', 'timeout'], true) && str_starts_with($url, 'https://')) {
            $plain = $this->fetch('http://'.Str::after($url, 'https://'));

            if (! isset($plain['error'])) {
                $issues[] = 'no HTTPS — the site only opens on insecure http://';
                $home = $plain;
            }
        }

        // 401/403/429 is a firewall turning away automated visits, not a broken
        // site: never tell a business its site is down because of that.
        if (($home['error'] ?? null) === 'http' && in_array($home['status'], [401, 403, 429], true)) {
            return [
                'summary' => "{$url} turned away the automated check (HTTP {$home['status']}, usually a firewall). Not a website problem; look at it in a browser instead.",
                'url' => $url,
                'reachable' => false,
                'website_issues' => [],
            ];
        }

        if (isset($home['error'])) {
            $issues[] = match ($home['error']) {
                'dns' => "the domain doesn't point anywhere (no DNS record)",
                'timeout' => 'the site did not load within '.self::TIMEOUT_SECONDS.' seconds',
                'http' => "the home page answers with an error (HTTP {$home['status']})",
                'blocked' => 'not a public website',
                default => 'the site refused the connection',
            };

            return [
                'summary' => "Could not open {$url}: ".end($issues).'.',
                'url' => $url,
                'reachable' => false,
                'website_issues' => $issues,
            ];
        }

        $html = $home['body'];
        $finalUrl = $home['url'];
        $contactHtml = '';

        if ($contactUrl = $this->contactPageUrl($html, $finalUrl)) {
            $contactHtml = $this->fetch($contactUrl, verifySsl: false)['body'] ?? '';
        }

        $issues = array_merge($issues, $this->healthIssues($html, $finalUrl, (float) $home['seconds']));

        // "Expired N days ago" says the same as the general warning, more precisely.
        if (preg_grep('/^SSL certificate expired/', $issues)) {
            $issues = array_values(array_diff($issues, [self::SSL_PROBLEM]));
        }

        $lower = strtolower($html);
        $platforms = $this->matches($lower, self::PLATFORMS);

        // Hosted builders renew certificates themselves; "expires in N days"
        // there is a routine renewal, not a problem to pitch.
        if (array_intersect(array_map('strtolower', $platforms), ['wix', 'shopify', 'squarespace', 'webflow']) !== []) {
            $issues = array_values(array_filter($issues, fn (string $issue) => ! str_starts_with($issue, 'SSL certificate expires in')));
        }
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
        $health = $issues === [] ? 'no website problems found' : count($issues).' website problem(s): '.implode('; ', $issues);

        return [
            'summary' => "{$finalUrl}: {$verdict}".($platforms ? ' ('.implode(', ', $platforms).')' : '').'; payments: '.($payments ? implode(', ', $payments) : 'none seen')."; {$contact}; {$health}.",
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
            'website_issues' => $issues,
            'load_seconds' => round((float) $home['seconds'], 1),
            'contact_emails' => $emails,
            'phones' => $phones,
            'whatsapp' => $whatsapp,
            'contact_page' => $contactUrl ?: null,
        ];
    }

    /**
     * Problems a visitor (or Google) would notice, each written so it can be
     * repeated to the business owner as-is. Only things actually observed.
     *
     * @return array<int, string>
     */
    private function healthIssues(string $html, string $finalUrl, float $seconds): array
    {
        $issues = [];
        $lower = strtolower($html);
        $host = (string) parse_url($finalUrl, PHP_URL_HOST);
        $isHttps = str_starts_with($finalUrl, 'https://');

        if ($isHttps && ($certificate = $this->certificate($host))) {
            $days = (int) round((($certificate['valid_to'] ?? 0) - time()) / 86400);

            if ($days < 0) {
                $issues[] = 'SSL certificate expired '.abs($days).' day(s) ago';
            } elseif ($days < 21) {
                $issues[] = "SSL certificate expires in {$days} day(s)";
            }
        }

        if ($isHttps) {
            $plain = $this->fetch('http://'.$host.'/', followRedirects: false);

            if (($plain['status'] ?? null) === 200) {
                $issues[] = 'the http:// address does not redirect to the secure https:// one';
            }

            if (preg_match('~<(?:img|script|iframe|link)[^>]+(?:src|href)=["\']http://(?!localhost)~i', $html)) {
                $issues[] = 'some images or scripts load over insecure http://, so browsers may flag the page';
            }
        }

        if ($seconds > 4) {
            $issues[] = sprintf('slow: the home page took %.1f seconds to load', $seconds);
        }

        if (! preg_match('/<meta[^>]+name=["\']viewport["\']/i', $html)) {
            $issues[] = 'no mobile layout (no viewport tag) — the site is hard to use on phones';
        }

        if (preg_match_all('/(?:©|&copy;|&#169;|copyright)\s*(?:\d{4}\s*[-–]\s*)?((?:19|20)\d{2})/i', $html, $years) && $years[1] !== []) {
            $latest = max(array_map('intval', $years[1]));

            if ($latest < (int) now()->year - 1) {
                $issues[] = "the footer still says © {$latest}, so the site looks unmaintained";
            }
        }

        foreach ([
            'error establishing a database connection' => 'the site shows "Error establishing a database connection"',
            'fatal error' => 'the page shows a PHP "Fatal error"',
            'parse error' => 'the page shows a PHP "Parse error"',
            '<b>warning</b>:' => 'the page shows PHP warning messages to visitors',
            '<b>deprecated</b>:' => 'the page shows PHP "Deprecated" messages to visitors',
            'account has been suspended' => 'the hosting account is suspended',
            'account suspended' => 'the hosting account is suspended',
            'index of /' => 'the home page is a bare file listing ("Index of /")',
            'just another wordpress site' => 'the WordPress default tagline "Just another WordPress site" is still showing',
        ] as $needle => $issue) {
            if (str_contains($lower, $needle) && ! in_array($issue, $issues, true)) {
                $issues[] = $issue;
            }
        }

        // Only when it is what the page is about — shops label single products "coming soon".
        $headline = strtolower(($this->title($html) ?? '').' '.(preg_match('~<h1[^>]*>(.*?)</h1>~is', $html, $h1) ? strip_tags($h1[1]) : ''));
        $visibleText = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('~<(script|style)[^>]*>.*?</\1>~is', '', $html))));

        foreach (['coming soon' => 'the site is only a "coming soon" page', 'under construction' => 'the site says it is "under construction"'] as $needle => $issue) {
            if (str_contains($headline, $needle) || (mb_strlen($visibleText) < 600 && str_contains($lower, $needle))) {
                $issues[] = $issue;
            }
        }

        if (preg_match('/<meta[^>]+name=["\']generator["\'][^>]+content=["\']WordPress (\d+)\.(\d+)/i', $html, $wp) && (int) $wp[1] < 6) {
            $issues[] = "runs an outdated WordPress ({$wp[1]}.{$wp[2]}), which is a security risk";
        }

        return $issues;
    }

    /**
     * The site's TLS certificate, or null when it can't be read.
     *
     * @return array{valid_to: int}|null
     */
    protected function certificate(string $host): ?array
    {
        $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $client = @stream_socket_client("ssl://{$host}:443", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);

        if (! $client) {
            return null;
        }

        $parsed = openssl_x509_parse(stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? '');
        fclose($client);

        return is_array($parsed) && isset($parsed['validTo_time_t']) ? ['valid_to' => (int) $parsed['validTo_time_t']] : null;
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

    /**
     * @return array{body: string, url: string, status: int, seconds: float}|array{error: string, detail?: string, status?: int}
     */
    protected function fetch(string $url, bool $verifySsl = true, bool $followRedirects = true): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (! $this->isPublicHost($host)) {
            return ['error' => $this->resolves($host) ? 'blocked' : 'dns'];
        }

        $started = microtime(true);

        try {
            $request = Http::timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(5)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; NaiTalkSiteCheck/1.0; +https://www.naitalk.com)', 'Accept' => 'text/html'])
                ->withOptions(['allow_redirects' => $followRedirects ? ['max' => 4, 'track_redirects' => true] : false]);

            $response = ($verifySsl ? $request : $request->withoutVerifying())->get($url);
        } catch (Throwable $exception) {
            $message = strtolower($exception->getMessage());

            return ['error' => match (true) {
                str_contains($message, 'ssl') || str_contains($message, 'certificate') => 'ssl',
                str_contains($message, 'resolve host') => 'dns',
                str_contains($message, 'timed out') => 'timeout',
                default => 'connection',
            }, 'detail' => Str::limit($exception->getMessage(), 200)];
        }

        $history = $response->header('X-Guzzle-Redirect-History');
        $finalUrl = $history ? trim((string) Str::afterLast($history, ',')) : $url;

        // A redirect must not lead the check into our own network.
        if (! $this->isPublicHost((string) parse_url($finalUrl, PHP_URL_HOST))) {
            return ['error' => 'blocked'];
        }

        if (! $followRedirects && $response->redirect()) {
            return ['error' => 'redirect', 'status' => $response->status()];
        }

        if (! $response->successful()) {
            return ['error' => 'http', 'status' => $response->status()];
        }

        return [
            'body' => substr($response->body(), 0, self::MAX_BYTES),
            'url' => $finalUrl,
            'status' => $response->status(),
            'seconds' => microtime(true) - $started,
        ];
    }

    protected function resolves(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false || (gethostbynamel($host) ?: []) !== [];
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
