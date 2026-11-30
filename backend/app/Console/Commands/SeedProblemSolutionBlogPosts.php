<?php

namespace App\Console\Commands;

use App\Models\BlogPost;
use App\Services\Media\PexelsImageService;
use Illuminate\Console\Command;

/**
 * "You have this problem, here is the fix" articles, each ending at the
 * NAI TALK service that solves it: "Not secure" → SSL, expired domain →
 * domain renewal, emails in spam → Green Mail, not found on Google → SEO,
 * hacked website → Website Care Plans, online shopping scams → NaiPay,
 * missed customer calls → NAI TALK Voice, vanished web designer → domain
 * transfer and Website Care Plans.
 *
 * Safe to run again to update the text: the publish date and a cover photo
 * already chosen are kept. The cover is picked from Pexels on the first run
 * (needs PEXELS_API_KEY, so run it on production); without a key the post
 * gets the local placeholder and the next run tries again.
 */
class SeedProblemSolutionBlogPosts extends Command
{
    protected $signature = 'blog:seed-problem-solution-posts';

    protected $description = 'Create or update the problem/solution articles (Not secure, expired domain, emails in spam, not on Google, hacked website, shopping scams, missed calls, vanished web designer).';

    public const POSTS = [
        [
            'slug' => 'why-does-my-website-say-not-secure-and-how-to-fix-it',
            'title' => 'Why Does My Website Say "Not Secure"? How to Fix It',
            'excerpt' => 'Browsers show "Not secure" when a website has no working SSL certificate, and visitors leave. Learn why it happens, what it costs your business, how to check your website and how to fix it, even if your website is hosted elsewhere.',
            'seo_title' => 'Website Says "Not Secure"? Why It Happens & How to Fix It',
            'seo_description' => 'Seeing "Not secure" next to your website address? Learn why browsers show it, what it costs your business and how to fix it with SSL, set up for you.',
            'image_query' => 'laptop security padlock',
        ],
        [
            'slug' => 'domain-expired-how-to-get-your-website-and-email-back',
            'title' => 'Domain Expired? How to Get Your Website and Email Back',
            'excerpt' => 'Website not opening and emails bouncing? Your domain may have expired. Learn what happens after expiry, how long you have to renew, the steps to get your website and email back, and how to make sure it never happens again.',
            'seo_title' => 'Domain Expired? How to Get Your Website & Email Back',
            'seo_description' => 'Website down and emails bouncing? Your domain may have expired. Learn the grace and redemption periods, how to renew fast and how to never lose it again.',
            'image_query' => 'calendar deadline planning',
        ],
        [
            'slug' => 'why-are-my-business-emails-going-to-spam-and-how-to-fix-it',
            'title' => 'Why Are My Business Emails Going to Spam? How to Fix It',
            'excerpt' => 'Customers finding your quotations and invoices in their spam folder? Learn the real reasons business emails go to spam, how to check SPF, DKIM and DMARC on your domain, and the steps that get your emails back into the inbox.',
            'seo_title' => 'Business Emails Going to Spam? Causes and How to Fix It',
            'seo_description' => 'Customers finding your emails in spam? Learn the real causes, how to check SPF, DKIM and DMARC, and the steps that get your business email into the inbox.',
            'image_query' => 'email inbox laptop',
        ],
        [
            'slug' => 'why-cant-customers-find-my-business-on-google',
            'title' => "Why Can't Customers Find My Business on Google?",
            'excerpt' => "Your website is live, but when customers search for what you sell, your competitors show up and you don't. Here are 10 common reasons Nigerian businesses are invisible on Google, how to check where you stand and what actually fixes it.",
            'seo_title' => "Why Can't Customers Find My Business on Google? 10 Fixes",
            'seo_description' => "Website live but invisible on Google? See 10 common reasons Nigerian businesses don't show up in search, how to check yours and what actually fixes it.",
            'image_query' => 'google search smartphone',
        ],
        [
            'slug' => 'my-website-was-hacked-what-to-do-now',
            'title' => 'My Website Was Hacked: What to Do Now (and How to Prevent It)',
            'excerpt' => 'Redirects to betting sites, a red Google warning or a defaced home page? Learn the signs your website has been hacked, what to do in the first hour, how to clean it up properly and how to stop it happening again.',
            'seo_title' => 'Website Hacked? What to Do Now and How to Prevent It',
            'seo_description' => 'Signs your website has been hacked, what to do in the first hour, how to clean it up and get Google warnings removed, and how backups keep you safe.',
            'image_query' => 'hacker computer code dark',
        ],
        [
            'slug' => 'how-to-avoid-online-shopping-scams-in-nigeria',
            'title' => 'How to Avoid Online Shopping Scams in Nigeria',
            'excerpt' => '"Send the money first and I\'ll dispatch today." Learn the most common online shopping scams in Nigeria, the warning signs, the checks to do before you pay, and how escrow keeps your money safe until the item arrives.',
            'seo_title' => 'How to Avoid Online Shopping Scams in Nigeria (2026 Guide)',
            'seo_description' => 'Paid a seller who disappeared? Learn the common online shopping scams in Nigeria, the warning signs, checks before you pay and how escrow protects you.',
            'image_query' => 'online shopping phone payment',
        ],
        [
            'slug' => 'missing-customer-calls-how-to-stop-losing-business',
            'title' => 'Missing Customer Calls? How to Stop Losing Business',
            'excerpt' => 'When your business number is one person\'s phone, every busy line, dead battery and day off is a lost customer. Learn why businesses miss calls, what it costs, and how to get a proper line your whole team can answer.',
            'seo_title' => 'Missing Customer Calls? How to Stop Losing Business',
            'seo_description' => 'Busy lines, switched-off phones and no call-backs cost Nigerian businesses sales daily. See the fixes, and get a business line your whole team can answer.',
            'image_query' => 'customer service headset laptop',
        ],
        [
            'slug' => 'web-designer-disappeared-how-to-take-back-control-of-your-website',
            'title' => 'Web Designer Disappeared? How to Take Back Control of Your Website',
            'excerpt' => 'Your developer is unreachable and you have no login for your website, hosting or domain. Learn how to find out what you own, gather proof, get access back, transfer your domain and make sure it never happens again.',
            'seo_title' => 'Web Designer Disappeared? Take Back Your Website & Domain',
            'seo_description' => 'Locked out after your web designer vanished? Find out what you own, get your website, hosting and domain back into your name, and keep them safe for good.',
            'image_query' => 'locked laptop office',
        ],
    ];

    public function handle(PexelsImageService $images): int
    {
        foreach (self::POSTS as $index => $definition) {
            $slug = $definition['slug'];
            $content = file_get_contents(resource_path("blog-posts/{$slug}.md"));
            $existing = BlogPost::query()->where('slug', $slug)->first();

            $image = $this->coverImage($existing, $images, $definition['image_query']);
            $hasRealImage = str_starts_with($image['url'], 'https://');

            $post = BlogPost::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'title' => $definition['title'],
                    'excerpt' => $definition['excerpt'],
                    'content' => $content,
                    'featured_image_url' => $image['url'],
                    'featured_image_meta' => $image,
                    'author_name' => 'Admin',
                    'status' => 'published',
                    // A minute apart, so the blog lists them in a fixed order.
                    'published_at' => $existing?->published_at ?? now()->subMinutes(count(self::POSTS) - $index),
                    'seo_title' => $definition['seo_title'],
                    'seo_description' => $definition['seo_description'],
                    'og_image' => $hasRealImage ? $image['url'] : null,
                ],
            );

            $this->info("Blog post ready: #{$post->id} /{$post->slug}".($hasRealImage ? '' : ' (placeholder cover: no Pexels image yet)'));
        }

        return self::SUCCESS;
    }

    /** Keep the cover chosen on an earlier run; otherwise pick one from Pexels. */
    private function coverImage(?BlogPost $existing, PexelsImageService $images, string $query): array
    {
        if ($existing && str_starts_with((string) $existing->featured_image_url, 'https://') && is_array($existing->featured_image_meta)) {
            return $existing->featured_image_meta;
        }

        return $images->firstImageFor($query);
    }
}
