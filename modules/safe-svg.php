<?php

/**
 * Plugin Name: Safe SVG Uploads
 * Description: Allows SVG uploads to the media library, sanitized against XSS via enshrined/svg-sanitize.
 */

namespace App\MuPlugins;

use enshrined\svgSanitize\Sanitizer;

/**
 * True when an upload is (or will be stored as) an SVG: the client-sent type says so, or the file name ends in .svg (any case, also after
 * other dots: logo.min.svg). Pure, so a test can load this file without WordPress.
 *
 * @param  array{name?: string, type?: string}  $file
 */
function svg_upload_needs_sanitising(array $file): bool
{
    $type = strtolower(trim((string) ($file['type'] ?? '')));
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

    return $type === 'image/svg+xml' || $extension === 'svg';
}

/**
 * Sanitises the uploaded file IN PLACE and returns the upload array; on any failure it sets `error`, which makes WordPress reject the upload. An SVG that
 * cannot be read, cannot be sanitised or cannot be written back is never accepted: the unsanitised bytes would still be in the temp file. The writer is a
 * parameter so a test can make the write fail (file permissions do not stop a root user).
 *
 * @param  array{tmp_name?: string, name?: string, type?: string, error?: mixed}  $file
 * @param  (callable(string, string): int|false)|null  $write
 */
function svg_upload_sanitise(array $file, ?callable $write = null): array
{
    if (empty($file['tmp_name']) || ! svg_upload_needs_sanitising($file)) {
        return $file;
    }

    $message = fn(string $text): string => function_exists('__') ? __($text, 'sage') : $text;
    $write ??= 'file_put_contents';
    $dirty = is_readable($file['tmp_name']) ? file_get_contents($file['tmp_name']) : false;

    if ($dirty === false) {
        $file['error'] = $message('Could not read the uploaded SVG file.');

        return $file;
    }

    // Remote references (external <use href>, xlink:href, CSS url()) are removed too: an SVG that pulls in another origin can track whoever views it
    // and can carry the other file's script on browsers that load it.
    $sanitizer = new Sanitizer();
    $sanitizer->removeRemoteReferences(true);
    $clean = $sanitizer->sanitize($dirty);

    if ($clean === false) {
        $file['error'] = $message('This SVG file could not be sanitised and was rejected.');

        return $file;
    }

    // The write is checked: a failed write (disk full, a read-only temp file) would leave the ORIGINAL, unsanitised bytes to be stored.
    if ($write($file['tmp_name'], $clean) === false) {
        $file['error'] = $message('This SVG file could not be saved after sanitising and was rejected.');
    }

    return $file;
}

if (! function_exists('add_filter')) {
    return;
}

// WordPress blocks SVG uploads by default (XSS precaution — an unsanitised
// SVG can carry <script>/event-handler attributes). A real client logo and
// icon set is routinely SVG, so this is near-universal friction rather than
// a project-specific need — allow the mime type, but sanitize every upload
// through enshrined/svg-sanitize before it ever lands on disk.
add_filter('upload_mimes', function (array $mimes): array {
    // Not over XML-RPC: wp.uploadFile writes the bytes with wp_upload_bits(), which has no prefilter to sanitise them.
    if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
        return $mimes;
    }

    $mimes['svg'] = 'image/svg+xml';

    return $mimes;
});

// wp_check_filetype_and_ext() re-derives the real mime type from the file's
// own content (via fileinfo), which doesn't recognise SVG — without this,
// uploads still get rejected even with upload_mimes allowing the extension.
add_filter('wp_check_filetype_and_ext', function (array $data, string $file, string $filename): array {
    if (! empty($data['ext']) && ! empty($data['type'])) {
        return $data;
    }

    $filetype = wp_check_filetype($filename, ['svg' => 'image/svg+xml']);

    if ($filetype['ext'] === 'svg') {
        $data['ext'] = 'svg';
        $data['type'] = 'image/svg+xml';
    }

    return $data;
}, 10, 3);

// The actual XSS mitigation: sanitize the file's own contents before
// WordPress moves it into place. The two filters above only get SVG
// recognised/allowed in the first place — they don't make it safe.
//
// Runs for every upload path: the media library and the classic uploader (wp_handle_upload_prefilter) AND the REST API and
// any raw-body or programmatic sideload (wp_handle_sideload_prefilter, which WordPress core uses for POST /wp/v2/media with a
// raw body). The decision is by the file name's extension as well as the client-sent type: the type is the visitor's word, so a
// file named x.svg sent as text/plain, or with no type at all, is still sanitised (WordPress stores it as image/svg+xml, from
// its extension).
$sanitizeSvg = fn(array $file): array => svg_upload_sanitise($file);

add_filter('wp_handle_upload_prefilter', $sanitizeSvg);
add_filter('wp_handle_sideload_prefilter', $sanitizeSvg);
