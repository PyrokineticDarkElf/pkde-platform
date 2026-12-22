<?php

// The module defines its pure helper and returns early outside WordPress, so it loads here without WordPress.
require_once dirname(__DIR__, 2) . '/modules/safe-svg.php';

use function App\MuPlugins\svg_upload_needs_sanitising;
use function App\MuPlugins\svg_upload_sanitise;

it('sanitises an upload whose client type says SVG', function () {
    expect(svg_upload_needs_sanitising(['name' => 'logo.png', 'type' => 'image/svg+xml']))->toBeTrue()
        ->and(svg_upload_needs_sanitising(['type' => ' IMAGE/SVG+XML ']))->toBeTrue();
});

it('sanitises a .svg file whatever type the client sent, or none', function () {
    foreach (['text/plain', 'application/octet-stream', 'image/png', ''] as $type) {
        expect(svg_upload_needs_sanitising(['name' => 'logo.svg', 'type' => $type]))->toBeTrue();
    }

    expect(svg_upload_needs_sanitising(['name' => 'logo.svg']))->toBeTrue()
        ->and(svg_upload_needs_sanitising(['name' => 'LOGO.SVG', 'type' => 'text/html']))->toBeTrue()
        ->and(svg_upload_needs_sanitising(['name' => 'logo.min.svg', 'type' => 'text/xml']))->toBeTrue();
});

it('leaves other files alone', function () {
    expect(svg_upload_needs_sanitising(['name' => 'photo.jpg', 'type' => 'image/jpeg']))->toBeFalse()
        ->and(svg_upload_needs_sanitising(['name' => 'svg', 'type' => 'text/plain']))->toBeFalse()
        ->and(svg_upload_needs_sanitising(['name' => 'notes.svg.txt', 'type' => 'text/plain']))->toBeFalse()
        ->and(svg_upload_needs_sanitising([]))->toBeFalse();
});

it('hooks both the upload and the sideload prefilter (the REST API raw-body upload uses the sideload one)', function () {
    $source = file_get_contents(dirname(__DIR__, 2) . '/modules/safe-svg.php');

    expect($source)->toContain("add_filter('wp_handle_upload_prefilter'")
        ->and($source)->toContain("add_filter('wp_handle_sideload_prefilter'");
});

function pkdeSvgTmp(string $svg): string
{
    $path = tempnam(sys_get_temp_dir(), 'pkde-svg-');
    file_put_contents($path, $svg);

    return $path;
}

it('sanitises the file in place: script and event handlers are gone', function () {
    $path = pkdeSvgTmp('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script><rect width="1" height="1"/></svg>');
    $result = svg_upload_sanitise(['tmp_name' => $path, 'name' => 'logo.svg', 'type' => 'image/svg+xml']);
    $after = file_get_contents($path);
    unlink($path);

    expect($result)->not->toHaveKey('error')
        ->and($after)->not->toContain('script')->not->toContain('onload')->toContain('<rect');
});

it('rejects the upload when the sanitised bytes cannot be written back (the original would stay in the temp file)', function () {
    $path = pkdeSvgTmp('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $result = svg_upload_sanitise(['tmp_name' => $path, 'name' => 'logo.svg', 'type' => 'image/svg+xml'], fn(string $file, string $data) => false);
    unlink($path);

    expect($result)->toHaveKey('error')
        ->and($result['error'])->toContain('could not be saved');
});

it('rejects an SVG that cannot be read, and leaves other files alone', function () {
    $missing = svg_upload_sanitise(['tmp_name' => sys_get_temp_dir() . '/pkde-no-such-file.svg', 'name' => 'logo.svg', 'type' => 'image/svg+xml']);
    $other = svg_upload_sanitise(['tmp_name' => '/nonexistent', 'name' => 'photo.jpg', 'type' => 'image/jpeg']);

    expect($missing)->toHaveKey('error')->and($other)->not->toHaveKey('error');
});
