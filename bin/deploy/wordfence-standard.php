<?php

/**
 * Release step: two Wordfence settings every release re-asserts: loginSec_disableAuthorScan on (no username discovery through ?author=N or the REST
 * users list), and the alert recipients are EXACTLY the effective alert address from .env, re-asserted on every release by activate-release.sh
 * (`wp --skip-plugins --skip-themes eval-file bin/deploy/wordfence-standard.php`). The address is WORDFENCE_ALERT_EMAIL, else WP_ADMIN_EMAIL (alert-email.php). Wordfence
 * keeps alertEmails in its own table, so a constant cannot supply it; it is written with plain SQL (wfconfig-sql.php) so no plugin is loaded for it. A site that sets
 * neither variable is left alone, and so is one where Wordfence is not active. The address is never printed. Idempotent.
 *
 * Two more parts of the standard depend on the environment (owner, 2026-12-01). The activity summary mail: on production `email_summary_enabled` is 1 and
 * `email_summary_interval` is weekly (the report's cron event is scheduled when it is missing); on any other WP_ENV the summary is off and its cron event is cleared.
 * Real alerts are not touched. Wordfence Central: only production is connected. On any other environment every `wordfenceCentral%` setting is deleted, as Wordfence's own
 * Disconnect does, because a production database copied to staging or local carries the site ID and secret key of the production connection. Keys are never printed.
 */

require_once __DIR__ . '/alert-email.php';
require_once __DIR__ . '/wfconfig-sql.php';

$table = pkde_wfconfig_table();
$production = pkde_wordfence_is_production();

// Wordfence Central: connected only on production. The settings are in the table whether or not the plugin is active (a copied production database has them).
if ($table !== '' && ! $production) {
    $siteId = trim((string) pkde_wfconfig_get($table, 'wordfenceCentralSiteID'));
    $removed = pkde_wfconfig_delete_prefix($table, 'wordfenceCentral');

    if ($siteId !== '' && function_exists('delete_transient')) {
        delete_transient('wordfenceCentralJWT' . $siteId);
    }

    echo $removed > 0
        ? "Wordfence Central: $removed connection setting(s) removed (only production is connected).\n"
        : "Wordfence Central: not connected here.\n";
}

if ($table === '' || ! pkde_wordfence_active()) {
    echo "Wordfence settings: Wordfence is not active here; skipped.\n";

    return;
}

// "Prevent discovery of usernames" (?author=N and the REST users list for anonymous visitors) is part of the standard.
if (pkde_wfconfig_get($table, 'loginSec_disableAuthorScan') === '1') {
    echo "Wordfence loginSec_disableAuthorScan: already on.\n";
} else {
    pkde_wfconfig_set($table, 'loginSec_disableAuthorScan', '1');
    echo "Wordfence loginSec_disableAuthorScan: set to on.\n";
}

// The activity summary mail: weekly on production, off everywhere else.
$summary = $production ? ['email_summary_enabled' => '1', 'email_summary_interval' => 'weekly'] : ['email_summary_enabled' => '0'];
foreach ($summary as $key => $want) {
    if (pkde_wfconfig_get($table, $key) === $want) {
        echo "Wordfence $key: already $want.\n";
    } else {
        pkde_wfconfig_set($table, $key, $want);
        echo "Wordfence $key: set to $want.\n";
    }
}

if ($production) {
    // Wordfence reschedules the report itself after each mail; an event that is missing (the summary was off before) would never come back on its own.
    if (function_exists('wp_next_scheduled') && ! wp_next_scheduled('wordfence_email_activity_report')) {
        wp_schedule_single_event(time() + 86400, 'wordfence_email_activity_report');
        echo "Wordfence activity summary: no report was scheduled, the first one is due in a day.\n";
    }
} elseif (function_exists('wp_clear_scheduled_hook')) {
    wp_clear_scheduled_hook('wordfence_email_activity_report');
}

$address = pkde_alert_address(
    pkde_env_setting('WORDFENCE_ALERT_EMAIL'),
    pkde_env_setting('WP_ADMIN_EMAIL'),
);

if ($address === '') {
    echo "Wordfence alertEmails: neither WORDFENCE_ALERT_EMAIL nor WP_ADMIN_EMAIL is set to an address in .env; left alone.\n";

    return;
}

if (pkde_alert_emails_exact((string) pkde_wfconfig_get($table, 'alertEmails'), $address)) {
    echo "Wordfence alertEmails: already exactly the alert address from .env.\n";

    return;
}

pkde_wfconfig_set($table, 'alertEmails', $address);
echo "Wordfence alertEmails: set to exactly the alert address from .env.\n";
