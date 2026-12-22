<?php

namespace App\Console\Commands;

use App\Models\BlogPost;
use Illuminate\Console\Command;

class SeedOdooBlogPost extends Command
{
    protected $signature = 'blog:seed-odoo-hosting';

    protected $description = 'Create or update the "Best hosting for Odoo in Nigeria" blog post.';

    public const SLUG = 'best-hosting-for-odoo-in-nigeria-what-to-look-for';

    public function handle(): int
    {
        $content = file_get_contents(resource_path('blog-posts/'.self::SLUG.'.md'));

        // Keep the original publish date when this is run again to update the text.
        $existing = BlogPost::query()->where('slug', self::SLUG)->first();

        $post = BlogPost::query()->updateOrCreate(
            ['slug' => self::SLUG],
            [
                'title' => 'Best Hosting for Odoo in Nigeria: What to Look For',
                'excerpt' => 'Odoo runs your sales, stock, invoices and accounts in one place, so where you host it matters. Compare your options (Odoo\'s own hosting, shared hosting, an office server, a VPS and a managed VPS), the server size to start with, and eight questions to ask any hosting company.',
                'content' => $content,
                // No cover yet: add one in the admin, or leave it off. The blog shows posts without a cover.
                'featured_image_url' => $existing?->featured_image_url,
                'featured_image_meta' => $existing?->featured_image_meta,
                'author_name' => 'Admin',
                'status' => 'published',
                'published_at' => $existing?->published_at ?? now(),
                'seo_title' => 'Best Hosting for Odoo in Nigeria: What to Look For',
                'seo_description' => 'Where should you host Odoo in Nigeria? Compare Odoo hosting options, the server size to start with, and 8 questions to ask any hosting company.',
                'og_image' => $existing?->og_image,
            ],
        );

        $this->info("Blog post ready: #{$post->id} /{$post->slug}");

        return self::SUCCESS;
    }
}
