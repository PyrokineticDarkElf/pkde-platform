<?php

/**
 * bin/deploy/wordfence-standard.php in a child PHP with a fake $wpdb and fake options (no WordPress, no Wordfence): the release step sets Wordfence's
 * alertEmails, in its wfconfig table, to exactly the alert address from .env, leaves a site alone that names none, and never prints an address.
 */
function pkdeRunWordfenceStandard(array $constants, ?string $current, bool $wordfence = true, array $extraRows = [], bool $cronScheduled = true): array
{
    $defines = '';
    foreach ($constants as $name => $value) {
        $defines .= 'define(' . var_export($name, true) . ', ' . var_export($value, true) . ");\n";
    }
    $rows = ($current === null ? [] : ['alertEmails' => $current]) + $extraRows;
    $fake = 'function get_option($k, $d = false) { return $k === "active_plugins" ? ' . ($wordfence ? '["akismet/akismet.php", "wordfence/wordfence.php"]' : '["akismet/akismet.php"]') . ' : $d; }
function is_multisite() { return false; }
class FakeWpdb { public string $base_prefix = "wp_"; public array $rows = ' . var_export($rows, true) . ';
  public function prepare($q, ...$args) { return [$q, $args]; }
  public function get_var($p) { [$q, $a] = $p;
    if (str_contains($q, "information_schema")) { return $a[0] === "wp_wfconfig" ? "wp_wfConfig" : null; }
    return $this->rows[$a[0]] ?? null; }
  public function esc_like($s) { return $s; }
  public function query($p) { [$q, $a] = $p;
    if (str_contains($q, "DELETE")) { $n = 0; $prefix = rtrim($a[0], "%"); foreach (array_keys($this->rows) as $k) { if (str_starts_with($k, $prefix)) { unset($this->rows[$k]); $n++; } } return $n; }
    $this->rows[$a[0]] = $a[1]; return 1; } }
$GLOBALS["cronlog"] = [];
function delete_transient($k) { $GLOBALS["cronlog"][] = "transient:" . (str_starts_with($k, "wordfenceCentralJWT") ? "jwt" : $k); }
function wp_clear_scheduled_hook($h) { $GLOBALS["cronlog"][] = "cleared"; }
function wp_next_scheduled($h) { return ' . ($cronScheduled ? 'time() + 3600' : 'false') . '; }
function wp_schedule_single_event($t, $h) { $GLOBALS["cronlog"][] = "scheduled"; }
$wpdb = new FakeWpdb();';
    $prelude = "<?php\n$defines$fake\nrequire " . var_export(dirname(__DIR__, 2) . '/bin/deploy/wordfence-standard.php', true) . ";\n"
        . "echo 'FINAL=', \$wpdb->rows['alertEmails'] ?? '', \"\\n\", 'SCAN=', \$wpdb->rows['loginSec_disableAuthorScan'] ?? 'unset', \"\\n\";\n"
        . "echo 'ROWS=', json_encode(array_diff_key(\$wpdb->rows, ['alertEmails' => 1])), \"\\n\", 'CRON=', implode(',', \$GLOBALS['cronlog']), \"\\n\";\n";
    $file = tempnam(sys_get_temp_dir(), 'wfstd');
    file_put_contents($file, $prelude);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
    unlink($file);
    preg_match('/FINAL=(.*)/', $out, $m);

    preg_match('/SCAN=(.*)/', $out, $n);
    $GLOBALS['pkdeScan'] = $n[1] ?? null;
    preg_match('/ROWS=(.*)/', $out, $r);
    $GLOBALS['pkdeRows'] = json_decode($r[1] ?? '[]', true) ?: [];
    preg_match('/CRON=(.*)/', $out, $c);
    $GLOBALS['pkdeCron'] = $c[1] ?? '';

    return [$out, $m[1] ?? null];
}

it('sets alertEmails to exactly the admin address when only WP_ADMIN_EMAIL is set', function () {
    [$out, $final] = pkdeRunWordfenceStandard(['WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], 'office@acme-widgets.co.uk, old@else.test');

    expect($final)->toBe('office@acme-widgets.co.uk')
        ->and($out)->toContain('set to exactly the alert address');
});

it('uses WORDFENCE_ALERT_EMAIL when it is set and valid, and falls back to the admin address when it is not', function () {
    [, $final] = pkdeRunWordfenceStandard(['WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk', 'WORDFENCE_ALERT_EMAIL' => 'alerts@acme-widgets.co.uk'], 'office@acme-widgets.co.uk');
    expect($final)->toBe('alerts@acme-widgets.co.uk');

    [, $final] = pkdeRunWordfenceStandard(['WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk', 'WORDFENCE_ALERT_EMAIL' => ''], '');
    expect($final)->toBe('office@acme-widgets.co.uk');
});

it('changes nothing when alertEmails is already exactly the address, and prints no address', function () {
    [$out, $final] = pkdeRunWordfenceStandard(['WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], 'Office@Acme-Widgets.co.uk');
    $printed = preg_replace('/FINAL=.*/', '', $out);

    expect($out)->toContain('already exactly')
        ->and($final)->toBe('Office@Acme-Widgets.co.uk')
        ->and($printed)->not->toContain('@');
});

it('leaves a site alone that names no address, or has no Wordfence', function () {
    [$out, $final] = pkdeRunWordfenceStandard([], 'keep@else.test');
    expect($out)->toContain('left alone')->and($final)->toBe('keep@else.test');

    [$out, $final] = pkdeRunWordfenceStandard(['WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], 'keep@else.test', false);
    expect($out)->toContain('Wordfence is not active')->and($final)->toBe('keep@else.test');
});

it('turns Wordfence\'s username discovery protection on every release, with or without an alert address', function () {
    [$out] = pkdeRunWordfenceStandard([], 'keep@else.test');
    expect($GLOBALS['pkdeScan'])->toBe('1')->and($out)->toContain('loginSec_disableAuthorScan: set to on');

    [$out] = pkdeRunWordfenceStandard(['WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], 'office@acme-widgets.co.uk', true, ['loginSec_disableAuthorScan' => '0']);
    expect($GLOBALS['pkdeScan'])->toBe('1');

    [$out] = pkdeRunWordfenceStandard([], 'keep@else.test', true, ['loginSec_disableAuthorScan' => '1']);
    expect($GLOBALS['pkdeScan'])->toBe('1')->and($out)->toContain('already on');
});

it('leaves the setting alone when Wordfence is not active', function () {
    [$out] = pkdeRunWordfenceStandard([], null, false);
    expect($GLOBALS['pkdeScan'])->toBe('unset')->and($out)->toContain('Wordfence is not active');
});

it('production: the activity summary is on and weekly, a missing report is scheduled, and Central is left alone', function () {
    [$out] = pkdeRunWordfenceStandard(['WP_ENV' => 'production', 'WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], '', true, ['email_summary_enabled' => '0', 'wordfenceCentralSiteID' => 'abc', 'wordfenceCentralConnected' => '1'], false);

    expect($GLOBALS['pkdeRows']['email_summary_enabled'])->toBe('1')
        ->and($GLOBALS['pkdeRows']['email_summary_interval'])->toBe('weekly')
        ->and($GLOBALS['pkdeRows'])->toHaveKeys(['wordfenceCentralSiteID', 'wordfenceCentralConnected'])
        ->and($GLOBALS['pkdeCron'])->toBe('scheduled')
        ->and($out)->toContain('no report was scheduled');

    pkdeRunWordfenceStandard(['WP_ENV' => 'production', 'WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], '', true, ['email_summary_enabled' => '1', 'email_summary_interval' => 'weekly'], true);
    expect($GLOBALS['pkdeCron'])->toBe('');
});

it('staging and local: the summary is off, its event is cleared, and every Wordfence Central setting is removed without printing a key', function () {
    foreach (['staging', 'development'] as $env) {
        [$out] = pkdeRunWordfenceStandard(['WP_ENV' => $env, 'WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], '', true, [
            'email_summary_enabled' => '1', 'email_summary_interval' => 'weekly', 'wordfenceCentralSiteID' => 'site-id-123', 'wordfenceCentralSecretKey' => 'super-secret', 'wordfenceCentralConnected' => '1', 'wordfenceCentralPK' => 'pk',
        ]);

        expect($GLOBALS['pkdeRows']['email_summary_enabled'])->toBe('0')
            ->and(array_filter(array_keys($GLOBALS['pkdeRows']), fn($k) => str_starts_with($k, 'wordfenceCentral')))->toBe([])
            ->and($GLOBALS['pkdeCron'])->toContain('cleared')->toContain('transient:jwt')
            ->and($out)->toContain('4 connection setting(s) removed')->not->toContain('site-id-123')->not->toContain('super-secret');
    }

    [$out] = pkdeRunWordfenceStandard(['WP_ENV' => 'staging', 'WP_ADMIN_EMAIL' => 'office@acme-widgets.co.uk'], '');
    expect($out)->toContain('not connected here');
});

it('removes the Central settings on a non-production site even when Wordfence is inactive there', function () {
    [$out] = pkdeRunWordfenceStandard(['WP_ENV' => 'staging'], null, false, ['wordfenceCentralSiteID' => 'x', 'wordfenceCentralConnected' => '1']);

    expect($GLOBALS['pkdeRows'])->toBe([])
        ->and($out)->toContain('2 connection setting(s) removed')->toContain('Wordfence is not active here; skipped');
});
