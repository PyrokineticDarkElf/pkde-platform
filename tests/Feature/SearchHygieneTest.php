<?php

require_once dirname(__DIR__, 2) . '/modules/search-hygiene.php';

use function App\MuPlugins\search_hygiene_feed_decision;
use function App\MuPlugins\search_hygiene_has_blog;
use function App\MuPlugins\search_hygiene_robots;

it('adds the Wordfence beacon rule inside the User-agent group, once, and keeps the admin rules and the content signal', function () {
    $wp = "User-agent: *\nContent-Signal: search=yes, ai-input=yes, ai-train=no\nDisallow: /wp/wp-admin/\nAllow: /wp/wp-admin/admin-ajax.php\n\nSitemap: https://example.test/sitemap_index.xml\n";
    $out = search_hygiene_robots($wp);

    expect($out)->toContain("User-agent: *\nDisallow: /*wordfence_lh=\n")
        ->and($out)->toContain('Disallow: /wp/wp-admin/', 'Allow: /wp/wp-admin/admin-ajax.php', 'Content-Signal:', 'Sitemap: https://example.test/sitemap_index.xml')
        ->and(substr_count(search_hygiene_robots($out), 'wordfence_lh='))->toBe(1);
});

it('starts a User-agent group when the file has none', function () {
    expect(search_hygiene_robots("Sitemap: https://example.test/s.xml\n"))->toContain("User-agent: *\nDisallow: /*wordfence_lh=\n");
});

it('sends a comment feed of one item to the item and the site-wide comments feed to 410', function () {
    $base = ['comment_feed' => true, 'singular' => true, 'home' => false, 'blog' => true, 'parent_url' => 'https://example.test/about/', 'archive_url' => 'https://example.test/'];

    expect(search_hygiene_feed_decision($base))->toBe(['status' => 301, 'to' => 'https://example.test/about/'])
        ->and(search_hygiene_feed_decision(['singular' => false, 'parent_url' => ''] + $base))->toBe(['status' => 410, 'to' => '']);
});

it('keeps the main feed only on a site with a blog and sends every archive feed to its archive', function () {
    $main = ['comment_feed' => false, 'singular' => false, 'home' => true, 'blog' => true, 'parent_url' => '', 'archive_url' => 'https://example.test/'];

    expect(search_hygiene_feed_decision($main))->toBe(['status' => 200, 'to' => ''])
        ->and(search_hygiene_feed_decision(['blog' => false] + $main))->toBe(['status' => 410, 'to' => ''])
        ->and(search_hygiene_feed_decision(['home' => false, 'archive_url' => 'https://example.test/category/news/'] + $main))->toBe(['status' => 301, 'to' => 'https://example.test/category/news/']);
});

it('has a blog when the declaration says so, else when any post is published', function () {
    expect(search_hygiene_has_blog(['blog' => false], 40))->toBeFalse()
        ->and(search_hygiene_has_blog(['blog' => true], 0))->toBeTrue()
        ->and(search_hygiene_has_blog(null, 3))->toBeTrue()
        ->and(search_hygiene_has_blog([], 0))->toBeFalse();
});
