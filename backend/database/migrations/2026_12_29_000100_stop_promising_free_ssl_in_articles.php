<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SSL is now ordered separately (see App\Services\Ssl\FreeSsl). Published
 * articles that said it was free or came with hosting are corrected in place;
 * only these exact sentences change, so edits made in the admin are kept.
 */
return new class extends Migration
{
    private const CHANGES = [
        ['blog_posts', 'my-website-was-hacked-what-to-do-now', 'content', 'hosting for one website, SSL, unlimited', 'hosting for one website, unlimited'],
        ['blog_posts', 'web-designer-disappeared-how-to-take-back-control-of-your-website', 'content', 'with hosting, SSL, unlimited', 'with hosting, unlimited'],
        ['blog_posts', 'why-does-my-website-say-not-secure-and-how-to-fix-it', 'content', 'about certificates, renewals and server settings again', 'about backups, updates and server settings again'],
        ['blog_posts', 'why-does-my-website-say-not-secure-and-how-to-fix-it', 'content', 'include SSL along with hosting, backups and support, so your website stays online and secure while you run your business', 'cover hosting, backups and support, and you can add an SSL certificate to the same order'],
        ['blog_posts', 'why-does-my-website-say-not-secure-and-how-to-fix-it', 'content', ' Websites on our Website Care Plans have SSL included.', ''],
        ['knowledge_base_articles', 'how-to-set-up-ssl-and-php', 'summary', 'Turn on HTTPS with a free SSL certificate or your own, and', 'Turn on HTTPS with an SSL certificate, and'],
        ['knowledge_base_articles', 'how-to-set-up-ssl-and-php', 'content', 'click Activate Free SSL to secure your website with HTTPS. It can take a few minutes to become active, and your domain must already point to your NAI TALK hosting.', "if your website doesn't have SSL yet, click Order SSL Certificate. Once you've paid, our team sets it up for you. Your domain must already point to your NAI TALK hosting."],
    ];

    public function up(): void
    {
        foreach (self::CHANGES as [$table, $slug, $column, $from, $to]) {
            $text = DB::table($table)->where('slug', $slug)->value($column);

            if ($text !== null && str_contains($text, $from)) {
                DB::table($table)->where('slug', $slug)->update([$column => str_replace($from, $to, $text)]);
            }
        }
    }

    /** Not reversed: the old sentences would be wrong again while free SSL is paused. */
    public function down(): void {}
};
