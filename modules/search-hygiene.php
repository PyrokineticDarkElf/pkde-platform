<?php

/**
 * Plugin Name: Search hygiene
 * Description: Keeps URLs out of search engines' crawl lists that bring nothing (found in Search Console exports):
 *               - Rank Math's WebSite `SearchAction` (the sitelinks search box Google retired in 2024) is off: it made Google request a literal
 *                 `?s={search_term_string}` URL.
 *               - robots.txt disallows `/*wordfence_lh=` (Wordfence's live-traffic human-check beacon, `/?wordfence_lh=1&hid=...`).
 *               - Comment feeds are gone: a comment feed of one item (`/<item>/feed/`) answers 301 to the item, the site-wide `/comments/feed/` 410. The other
 *                 archive feeds (category, tag, author, search, post type) answer 301 to their archive. The main `/feed/` stays only on a site with a blog (see below)
 *                 and answers 410 on one without; the `<link rel="alternate">` tags follow.
 *              A site has a blog when `config/pkde-site.php` says so (`return ['blog' => true];`), else when any post is published. WooCommerce has no feed of its own
 *              in use; a product archive feed redirects to the shop like any post type archive.
 *              Switch it off with PKDE_PLATFORM_DISABLE=search-hygiene.
 *
 * Runs at priority 100 on robots_txt, after content-signal (99); staging-safety-net (9999) still replaces the whole file outside production.
 */

namespace App\MuPlugins;

const SEARCH_HYGIENE_ROBOTS_RULE = 'Disallow: /*wordfence_lh=';

/** The robots.txt text with the Wordfence beacon rule inside the `User-agent: *` group (added once; a file with no such group gets one). */
function search_hygiene_robots(string $output): string
{
    if (str_contains($output, SEARCH_HYGIENE_ROBOTS_RULE)) {
        return $output;
    }

    $output = preg_replace('/^User-agent: \*\R/mi', '${0}' . SEARCH_HYGIENE_ROBOTS_RULE . "\n", $output, 1, $count);

    return $count ? $output : rtrim($output) . "\n\nUser-agent: *\n" . SEARCH_HYGIENE_ROBOTS_RULE . "\n";
}

/**
 * What a feed request gets: ['status' => 301|410|200, 'to' => url]. 200 means the feed is served as WordPress makes it.
 *
 * @param  array{comment_feed: bool, singular: bool, home: bool, blog: bool, parent_url: string, archive_url: string}  $feed  the request as WordPress parsed it
 * @return array{status: int, to: string}
 */
function search_hygiene_feed_decision(array $feed): array
{
    if ($feed['comment_feed']) {
        // the comments of one item go to the item; the site-wide comments feed has no parent
        return $feed['singular'] && $feed['parent_url'] !== '' ? ['status' => 301, 'to' => $feed['parent_url']] : ['status' => 410, 'to' => ''];
    }

    if ($feed['home']) {
        return $feed['blog'] ? ['status' => 200, 'to' => ''] : ['status' => 410, 'to' => ''];
    }

    // category, tag, author, date, search and post type feeds: to the page they list
    return ['status' => 301, 'to' => $feed['archive_url']];
}

/** Does the site have a blog? The declaration wins; else any published post. */
function search_hygiene_has_blog(?array $declared, int $publishedPosts): bool
{
    return array_key_exists('blog', (array) $declared) ? (bool) $declared['blog'] : $publishedPosts > 0;
}

if (! function_exists('add_filter')) {
    return; // loaded outside WordPress (the Pest tests): the functions above are all there is
}

// A. Rank Math's SearchAction (Rank Math prints it on the front page only unless this says otherwise: `! is_front_page() || is_paged()` is its default).
add_filter('rank_math/json_ld/disable_search', '__return_true');

// B. robots.txt
add_filter('robots_txt', fn($output, $public) => $public ? search_hygiene_robots((string) $output) : $output, 100, 2);

// C. feeds
function search_hygiene_blog(): bool
{
    static $blog = null;

    if ($blog === null) {
        $file = dirname(rtrim(ABSPATH, '/'), 2) . '/config/pkde-site.php';
        $declared = is_file($file) ? include $file : null;
        $count = null;

        if (! is_array($declared) || ! array_key_exists('blog', $declared)) {
            $count = get_transient('pkde_published_posts');

            if ($count === false) {
                $count = (int) (wp_count_posts('post')->publish ?? 0);
                set_transient('pkde_published_posts', $count, 12 * HOUR_IN_SECONDS);
            }
        }

        $blog = search_hygiene_has_blog(is_array($declared) ? $declared : null, (int) $count);
    }

    return (bool) apply_filters('pkde_platform/has_blog', $blog);
}

add_action('template_redirect', function () {
    if (! is_feed()) {
        return;
    }

    $archive = home_url('/');

    if (is_category() || is_tag() || is_tax()) {
        $archive = (string) get_term_link(get_queried_object());
    } elseif (is_author()) {
        $archive = get_author_posts_url((int) get_queried_object_id());
    } elseif (is_post_type_archive()) {
        $archive = (string) (get_post_type_archive_link((string) get_query_var('post_type')) ?: home_url('/'));
    }

    $decision = search_hygiene_feed_decision([
        'comment_feed' => is_comment_feed(),
        'singular' => is_singular(),
        'home' => ! is_archive() && ! is_search() && ! is_singular(),
        'blog' => search_hygiene_blog(),
        'parent_url' => is_singular() ? (string) get_permalink() : '',
        'archive_url' => is_wp_error($archive) ? home_url('/') : $archive,
    ]);

    if ($decision['status'] === 301) {
        wp_safe_redirect($decision['to'], 301);
        exit;
    }

    if ($decision['status'] === 410) {
        status_header(410);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex');
        exit;
    }
}, 1);

// The alternate links in the head: WordPress prints the main feed and the comments feed; only the main feed stays, and only on a site with a blog.
remove_action('wp_head', 'feed_links', 2);
remove_action('wp_head', 'feed_links_extra', 3);
add_action('wp_head', function () {
    if (search_hygiene_blog()) {
        printf(
            '<link rel="alternate" type="%s" title="%s" href="%s" />' . "\n",
            esc_attr(feed_content_type()),
            esc_attr(sprintf(/* translators: %s: site name */ __('%s &raquo; Feed', 'pkde-text'), get_bloginfo('name'))),
            esc_url(get_feed_link()),
        );
    }
}, 2);
