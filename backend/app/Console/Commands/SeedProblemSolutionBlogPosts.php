<?php

namespace App\Console\Commands;

use App\Models\BlogPost;
use App\Services\Media\PexelsImageService;
use Illuminate\Console\Command;

/**
 * Four "you have this problem, here is the fix" articles, each ending at the
 * NAI TALK service that solves it: "Not secure" → SSL, expired domain →
 * domain renewal, emails in spam → Green Mail, not found on Google → SEO.
 *
 * Safe to run again to update the text: the publish date and a cover photo
 * already chosen are kept. The cover is picked from Pexels on the first run
 * (needs PEXELS_API_KEY, so run it on production); without a key the post
 * gets the local placeholder and the next run tries again.
 */
class SeedProblemSolutionBlogPosts extends Command
{
    protected $signature = 'blog:seed-problem-solution-posts';

    protected $description = 'Create or update the four problem/solution articles (Not secure, expired domain, emails in spam, not on Google).';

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
