<?php

namespace Tests\Feature;

use App\Console\Commands\SeedOdooBlogPost;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Odoo hosting article: published once with its SEO fields, FAQs, the price and a link to the Odoo page. */
class OdooBlogPostTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_publishes_the_article_with_its_seo_fields_and_can_be_run_again(): void
    {
        $slug = SeedOdooBlogPost::SLUG;

        $this->artisan('blog:seed-odoo-hosting')->assertSuccessful();

        $post = BlogPost::query()->where('slug', $slug)->firstOrFail();
        $this->assertSame('published', $post->status);
        $this->assertLessThanOrEqual(60, mb_strlen($post->seo_title));
        $this->assertGreaterThanOrEqual(120, mb_strlen($post->seo_description));
        $this->assertLessThanOrEqual(160, mb_strlen($post->seo_description));
        $this->assertLessThanOrEqual(500, mb_strlen($post->excerpt));
        $this->assertGreaterThanOrEqual(1000, str_word_count(strip_tags($post->content)));
        $this->assertStringContainsString("\n## Frequently Asked Questions\n", $post->content);

        $publishedAt = $post->published_at;
        $this->artisan('blog:seed-odoo-hosting')->assertSuccessful();
        $this->assertSame(1, BlogPost::query()->where('slug', $slug)->count());
        $this->assertTrue($publishedAt->equalTo(BlogPost::query()->where('slug', $slug)->first()->published_at), 'running it again keeps the publish date');

        $this->getJson('/api/v1/public/blog/'.$slug)->assertOk()->assertJsonPath('data.slug', $slug);
    }

    public function test_the_article_links_to_the_odoo_page_states_the_price_and_uses_only_markdown_the_blog_renders(): void
    {
        $content = file_get_contents(resource_path('blog-posts/'.SeedOdooBlogPost::SLUG.'.md'));

        $this->assertStringContainsString('](/odoo-hosting)', $content);
        $this->assertStringContainsString('24 hours', $content);
        $this->assertStringContainsString('₦40,000', $content);
        // The blog renders no tables, code or italics.
        $this->assertDoesNotMatchRegularExpression('/^\|.*\|$/m', $content);
        $this->assertStringNotContainsString('```', $content);
    }
}
