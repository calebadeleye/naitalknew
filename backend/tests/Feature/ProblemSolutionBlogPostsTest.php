<?php

namespace Tests\Feature;

use App\Console\Commands\SeedProblemSolutionBlogPosts;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The problem/solution articles: published with SEO fields, linking to the service that fixes the problem and to each other. */
class ProblemSolutionBlogPostsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_publishes_every_post_with_seo_fields_and_keeps_date_and_cover_on_a_second_run(): void
    {
        config(['services.pexels.api_key' => 'test-key']);
        Http::fake(['api.pexels.com/*' => Http::response(['photos' => [[
            'id' => 123, 'alt' => 'A laptop on a desk', 'photographer' => 'Someone', 'url' => 'https://www.pexels.com/photo/123/',
            'src' => ['large' => 'https://images.pexels.com/photos/123/pexels-photo-123.jpeg'], 'width' => 940, 'height' => 650,
        ]]])]);

        $this->artisan('blog:seed-problem-solution-posts')->assertSuccessful();

        foreach (SeedProblemSolutionBlogPosts::POSTS as $definition) {
            $post = BlogPost::query()->where('slug', $definition['slug'])->firstOrFail();
            $this->assertSame('published', $post->status);
            $this->assertLessThanOrEqual(60, mb_strlen($post->seo_title), $post->slug);
            $this->assertGreaterThanOrEqual(120, mb_strlen($post->seo_description), $post->slug);
            $this->assertLessThanOrEqual(160, mb_strlen($post->seo_description), $post->slug);
            $this->assertLessThanOrEqual(500, mb_strlen($post->excerpt), $post->slug);
            $this->assertStringStartsWith('https://', $post->og_image);
            $this->assertNotEmpty($post->featured_image_meta['alt_text']);
            $this->assertGreaterThanOrEqual(1000, str_word_count(strip_tags($post->content)), $post->slug);
            $this->assertStringContainsString("\n## Frequently Asked Questions\n", $post->content);
        }

        $dates = BlogPost::query()->pluck('published_at', 'slug');
        Http::fake(['api.pexels.com/*' => Http::response([], 500)]);
        $this->artisan('blog:seed-problem-solution-posts')->assertSuccessful();

        $this->assertSame(count(SeedProblemSolutionBlogPosts::POSTS), BlogPost::query()->count());
        foreach (BlogPost::query()->get() as $post) {
            $this->assertTrue($dates[$post->slug]->equalTo($post->published_at), 'running it again keeps the publish date');
            $this->assertSame('https://images.pexels.com/photos/123/pexels-photo-123.jpeg', $post->featured_image_url, 'and the cover');
        }

        $slug = SeedProblemSolutionBlogPosts::POSTS[0]['slug'];
        $this->getJson('/api/v1/public/blog/'.$slug)->assertOk()->assertJsonPath('data.slug', $slug);
    }

    public function test_without_a_pexels_key_the_posts_still_publish_with_the_placeholder(): void
    {
        config(['services.pexels.api_key' => null]);

        $this->artisan('blog:seed-problem-solution-posts')->assertSuccessful();

        $post = BlogPost::query()->firstOrFail();
        $this->assertSame('/images/placeholder-business.svg', $post->featured_image_url);
        $this->assertNull($post->og_image);
    }

    public function test_each_article_links_to_the_service_that_solves_it_and_internal_links_point_at_real_posts(): void
    {
        $expectedServiceLinks = [
            'why-does-my-website-say-not-secure-and-how-to-fix-it' => '](/ssl-certificate)',
            'domain-expired-how-to-get-your-website-and-email-back' => '](/domain-renewal)',
            'why-are-my-business-emails-going-to-spam-and-how-to-fix-it' => '](/business-email-hosting)',
            'why-cant-customers-find-my-business-on-google' => '](/seo-services)',
            'my-website-was-hacked-what-to-do-now' => '](/website-care-plans)',
            'how-to-avoid-online-shopping-scams-in-nigeria' => '](https://naipay.naitalk.com)',
            'missing-customer-calls-how-to-stop-losing-business' => '](https://voice.naitalk.com)',
            'web-designer-disappeared-how-to-take-back-control-of-your-website' => '](/domain-transfer)',
        ];
        $slugs = array_column(SeedProblemSolutionBlogPosts::POSTS, 'slug');
        $this->assertSame(array_keys($expectedServiceLinks), $slugs);
        $publishedArticles = array_map(fn ($file) => basename($file, '.md'), glob(resource_path('blog-posts/*.md')));

        foreach ($expectedServiceLinks as $slug => $link) {
            $content = file_get_contents(resource_path("blog-posts/{$slug}.md"));
            $this->assertStringContainsString($link, $content, $slug);

            preg_match_all('#\]\(/blog/([^)]+)\)#', $content, $matches);
            $this->assertNotEmpty($matches[1], "{$slug} links to another article");
            foreach ($matches[1] as $linked) {
                $this->assertContains($linked, $publishedArticles, "{$slug} links to /blog/{$linked}");
            }
        }
    }
}
