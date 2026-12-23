# Changelog

## 2026.12.23

**The first release since 2026.11.25: the deploy pipeline taken in, the merged modules, search hygiene, and a round of deploy fixes.** Read this before adopting: **a site that calls pkde-deploy's reusable workflow must NOT take this tag yet.** pkde-deploy's `check-artifact.sh` still requires the old module paths (`modules/staging-mail-guard.php`, `modules/private-usernames/...`); this release's own check requires the merged ones, so such a site's deploy would stop at "artifact is missing". Adopt it together with this repository's own workflow (`uses: .../pkde-platform/.github/workflows/deploy.yml@2026.12.23`, and `audit.yml`), or wait for the follow-up that moves the callers.
- **Merged modules** (behaviour unchanged): `mail` (local-mail-guard, mailpit-smtp, post-smtp-env, staging-mail-guard), `user-privacy` (author-archives, private-usernames, rest-users-private), `schema` (local-business-schema, product-schema, schema-absolute-urls), `cf7` (cf7-assets-on-demand, cf7-editor-preview, cf7-form-key). Each part keeps its old name: `PKDE_PLATFORM_DISABLE` still accepts it (it switches off that part); the module's own name switches off all of it. `cf7-test-copy` was removed.
- **New module `search-hygiene`:** Rank Math's `SearchAction` is off, robots.txt disallows `/*wordfence_lh=`, comment feeds and archive feeds redirect (the item feed 301 to the item, `/comments/feed/` 410); the main `/feed/` and its link stay only on a site with a blog (`config/pkde-site.php` `['blog' => true|false]`, else any published post). Drift rows check it.
- **The deploy pipeline is in this repository:** the reusable workflows `deploy.yml` and `audit.yml` (stamped with this repository's tag, `PKDE_PLATFORM_VERSION`), the tools in `bin/deploy/`, `bin/diagnostics/` (fingerprint, edges, perf-probe, prelaunch-audit; run by hand) and `bin/migrate/`. `bin/` stays export-ignored. The four repository checks the sites shared by copy (Layout, RepoHygiene, SharedPaths, FaqSeed) are in `tests/shared/` and run in the reusable workflow.
- `disable-emoji` also removes `wp_enqueue_emoji_styles` (WordPress 6.4 and later). `drift-check` prints PASS, SKIP, WARN or FAIL only. `bin/deploy/settings.php <rankmath|w3tc|wordfence|relevanssi|cf7-key|sitemap>` is one entry point to the plugin settings scripts. Deleted: `rcpt-probe`, `safe-push-main`, `sync-template-adrs`.
- **Safe SVG:** the sanitised bytes are written back through a checked write; an upload whose sanitised file cannot be saved is rejected.
- **Coming from 2026.11.19 or 2026.11.25:** change the caller workflow tag and the `pkde/platform` pin together; a repository that copies the four shared tests deletes them (they run in the workflow now); read the drift rows after the first deploy; the first activation may WARN once about a stale Acorn cache (known; the fix is in this release).

**Deploy tooling round (the activation path, the checks and the finder).**
- One WP-CLI finder, `bin/deploy/wp-find.sh` (`WP_CLI`, the shipped phar, `wp` on the PATH, the system install, `~/bin/wp`), used by `wp.sh`, `activate-release.sh` and the WAF script (which now runs through `wp.sh`).
- The deploy step opens a FRESH SSH connection for each phase (20i refuses a new command on a connection older than about 60 s): `activate-release.sh` is copied before the build upload, the activation and the post steps each get a new connection, and a retry of a transport step opens a new one too (`RETRY_BEFORE_RETRY`). `ssh-mux.test.sh` imitates the refusal with a gate; the single-connection step fails it.
- The deploy step ends the run RED when the post exec exits 3 (BROKEN SITE or STALE RELEASE), with a summary block; any other post failure still warns.
- A failed best-effort probe request no longer ends the activation after the symlink switch (`wait $bg || true`); a test makes the last parallel request fail.
- The fresh render check says plainly that it was skipped behind the coming-soon gate (the gate answers 503 with an `X-Pkde-Coming-Soon` header); `env_value` is one helper for the `.env` reads.
- The Upload Hardening rules match any letter case, and an older block is upgraded in place; the query flood guard has an Apache test.
- CI runs every `tests/deploy/*.test.sh`; `check-artifact.sh` also forbids the theme's `package-lock.json`, `public/hot`, `bin`, `.editorconfig` and `.gitignore`.
- Safe SVG: the sanitised bytes are written back through a checked write; an upload whose sanitised file cannot be saved is rejected.
- The drift check prints PASS, SKIP, WARN or FAIL only; `docs/modules.md` no longer documents the removed `cf7-test-copy` module.

**The deploy ships its own pinned, stable WP-CLI.** 20i's system `wp` was a 3.0.0-alpha build; under it `Psr\Log\LoggerInterface` resolved to an old untyped version bundled in the phar, so the theme's Monolog 3 fataled on every `wp acorn ...` command (view:cache, optimize, about) while the web was fine (found read-only on a site; the phar path is inferred, and today's nightly 3.0.0-alpha does not show it, so the cause is not reproduced here). **Adopt:** every site, with the deploy tag that has it.
- `assemble-artifact.sh` fetches the official stable phar on the runner (`fetch-wp-cli.sh`: the version in `wp-cli.version`, the sha512 pinned in `wp-cli.sha512` and checked against the sha512 the release publishes) into the artifact at `bin/deploy/wp-cli.phar`; `check-artifact.sh` requires it and checks it against the pin. Nothing is downloaded on a server.
- `activate-release.sh` and `wp.sh` use that phar before the host's `wp` (`$WP_CLI` still wins), print the WP-CLI version, and WARN when it is a pre-release. An older artifact without the phar falls back to the host's, as before.
- Drift row "WP-CLI used by deploy tools is stable (version ...)" (FAIL for a pre-release; only when run under WP-CLI, which `wp.sh` now does with the shipped phar).
- Proved on the template stack: `wp acorn view:cache` under the pinned 2.12.0 phar (the exact file the pin names) caches the views. Not proved on 20i: that the shipped phar cures the fatal there.

**The post exec log says where Acorn's storage is and why the Acorn steps were skipped.** A site whose Acorn storage is inside each release shows no "Removed Acorn's cached ..." line and no `view:cache` step (by design), which read like a clear that had not run. The post exec now prints "Acorn storage: shared (<folder>)" or "Acorn storage: inside each release", and, when `wp cli has-command acorn` exits non-zero, "Acorn: 'wp cli has-command acorn' exited N, so the Acorn steps ... were skipped" with the first line it printed. Log lines only; nothing else changes.

**The Wordfence activity summary and Wordfence Central follow the environment (owner decision).** **Adopt:** every site with Wordfence, with the next deploy tag that has it; read the drift rows afterwards.
- `bin/deploy/wordfence-standard.php` (run by every release): on production `email_summary_enabled` is 1 and `email_summary_interval` is weekly (a missing report event is scheduled for a day later; Wordfence reschedules it itself after each mail); on any other WP_ENV the summary is off and its cron event is cleared. Real alerts are not touched. New local sites (bin/setup) start with it off.
- Wordfence Central is for production only: on any other WP_ENV the script deletes every `wordfenceCentral%` setting (as Wordfence's own Disconnect does) and the JWT transient, plugin active or not, because a production database copied to staging or local carries the connection's site ID and secret key. Keys are never printed. The documented scrub after a live import has the same step.
- Drift: the `Wordfence email_summary_*` rows are per environment, and a new row "Wordfence Central connected only on production" (production: PASS when connected, WARN when not; any other environment: FAIL when connected).
- Proved on the template stack against the real Wordfence 9.0.2: three planted Central settings removed on development and nothing printed but the count, the summary written as 0 and then 1 on production, the script idempotent, the new drift rows PASS. Pest covers the script (fake database) and the rows. Not proved: on a server, and that Wordfence's own settings page stays consistent with a summary toggled by SQL (it reads the same keys; the cron event is the only other state).

**Rank Math's missing tables are found and can be created.** Rank Math creates its tables (the 404 log, redirections and their cache, the link counter's two) only on a FRESH install, never on an update, so a module enabled later or a site installed by an older Rank Math can lack them and log a database error on every request (a site staging, a week). **Adopt:** every site with Rank Math, read the drift row at its next run.
- Drift row "Rank Math tables present" (FAIL, names the missing tables; the prefix is the site's; only the tables of the modules enabled in `rank_math_modules` count; absent when Rank Math is not active).
- `bin/deploy/rankmath-baseline.php create-missing-tables` (opt-in, no baseline change at all): calls Rank Math's own `Installer::create_tables()` for the enabled modules (dbDelta, so an existing table is untouched) and prints what it created. Written without dashes because WP-CLI rejects an unknown `--flag` on `eval-file`. Run it through `bin/deploy/wp.sh`.
- Proved on the template stack: with the 404 monitor and redirections enabled and their tables absent the first run creates the three, the second says none is missing, a dropped table is created again, the existing link-counter tables are untouched; Pest covers the table map and the row.

**The deploy step retries the post exec on a fresh connection, and says when it did not run.** 20i's SSH gateway closed the shared connection after the activate exec on a site's first deploy with the new tag ("SSH onward connection unavailable; session closed"): the post exec (flushes, cache warm-up, languages, the Acorn step, the prune) never started and the step still ended green with one warning. **Adopt:** every site, with the workflow tag that has it.
- ssh exit 255 means the CONNECTION failed (any other code is the script's own exit): the step drops the dead master, waits 30 s (`POST_RETRY_WAIT`) and runs the post exec once more on a fresh connection. A script failure is not retried. The activate exec is still never retried (a half-run activation needs a person).
- If the post exec still did not finish, the step warns "The post-steps exec failed ... did NOT run to the end", and writes a "Post steps NOT run to the end" block into the run summary naming what did not run and the command to re-run (safe to run twice). **Decided: the step stays green** (the release is live and a rollback is not needed; a red run would send people to redeploy), the warning and the summary are the signal.
- `tests/deploy/ssh-mux.test.sh` cuts the connection during the post exec once (retried, exit 0, no note), twice (one retry only, the clear report, exit 0) and fails the script (exit 7, no retry).

**Hotfix: Acorn's cached config can no longer outlive the release that wrote it.** `acorn optimize` writes its config cache with the absolute paths of the release it ran in; on a site that keeps Acorn's storage in `shared/` (`ACORN_STORAGE_PATH`) that file served every release, and once a deploy pruned the release that wrote it every request failed with "View [layouts.app] not found" (a 500), and a rollback did not help. **Adopt:** every site, with its next deploy (a hotfix on the December and January lines of `pkde-deploy` too).
- `activate-release.sh` deletes the cached bootstrap files (config, packages, services, events, routes) in the shared Acorn storage with a plain `rm` on every activation, a rollback included, before the switch, and again before and after the Acorn step of the post exec. With shared storage it builds only the view cache (`acorn view:cache`): a config, events or routes cache holds the paths of one release and has no place in storage all releases share. A site with Acorn's storage inside each release keeps the full `acorn optimize`.
- A WARN after the post step names any cached file that still points at another release. The drift check has a FAIL row "Acorn config cache points at the active release (or none)". Because no cache survives an activation, the prune cannot delete a release a cache points at.
- The activate-release test replays the case: a cache written by release A, A pruned, a new release activated, a rollback to an older one.
- **A failing WP-CLI step now says why.** `wp acorn optimize` exited 1 on a server and printed nothing, so the log held no cause. A step that prints nothing is reported as that (a PHP fatal with display_errors off prints nothing); a failed Acorn step is run once more with `--debug` and its last lines are printed in the same log. A WP-CLI step that failed with no output at all used to stop the post exec (the detail line was read from an empty file under `set -e`); it now carries on.

## 2026.11.25

Eight modules and two additions moved out of the theme kit (WP-105, TPL-276, phase 1). **Adopt:** with `pkde/sage-kit` 2026.11.25 (take both together): bb and tcs now (staging pilots), the others in February. **No change in behaviour:** every option, meta key, filter name, shortcode tag, REST route and hook priority is the kit's own, and each module defines a constant the kit checks, so the two never both run; `PKDE_PLATFORM_DISABLE=<module>` brings the kit's copy back.

- **New modules:** `media` (PNG sub-sizes as WebP, absolute upload URLs in content), `disable-emoji`, `woocommerce-import-slug`, `product-schema` (Rank Math's Product JSON-LD matched to the shop), `relevanssi-woocommerce` (product search sorting), `shortcodes` (`[years_since]`, from bp and rp), `cf7-form-key` (`cf7_form_id()`, `cf7_form_shortcode()`), `cf7-editor-preview` (the `pkde/v1/form-preview` route).
- **In existing modules:** `faq` owns the page's FAQPage schema (`faq_page_entities()`, `faq_schema_json()`, `faq_schema_add()`); `phone-e164` pushes `generate_lead` to the data layer after a Contact Form 7 submit (a small inline script, the page config carries `lead: true`).
- Proved on the template stack with each module on and off: the Product and FAQPage JSON-LD, the content image URLs, the emoji script, the contact form and its editor preview route, the importer fields, the search sort fields are identical, and each hook has exactly one owner. Not provable there: WebP files (the container's image editor has no WebP). `docs/modules.md`.

## 2026.11.24

New module `site-details`: the business's global details in one place (WP-106, TPL-263). **Adopt:** bb and tcs now (staging pilots, with kit 2026.11.24 and deploy 2026.11.24); the live sites after their December release. Not Train-ready.

- **One option, `pkde_site_details`:** trading name, legal name, company number, VAT number, registered office; phones (label, E.164 number, how it is shown), emails, WhatsApp; addresses (street, town, county, postcode, country, map link); a weekly opening-hours table with holiday exceptions; social profiles (Instagram, Facebook, LinkedIn, YouTube, TikTok, X, Pinterest, Threads, Google Business Profile, other) in drag order.
- **Declared and locked:** `config/pkde-site-details.php` returns `type` (local-business, shop, organization), the `values` that seed every field with no stored value, and the `locked` paths (legal name, company number, VAT number and registered office are the usual ones): a locked field always shows the declared value, is read-only in wp-admin and is never stored, even when forced through the page.
- **The screen:** Settings > Site details, the capability `manage_pkde_site_details` for Administrators and the SEO role (an Editor gets a 403). Phones are checked by the `phone-e164` module's rules and stored in E.164 with the typed form kept for display; emails and links are validated; a value that cannot be read is named and left out.
- **It feeds Rank Math:** the declared type makes the site an Organization (a LocalBusiness where people visit), and the name, address, phone, email, opening hours and `sameAs` come from here (a value Site details does not have is left to Rank Math).
- **A read shim for one release:** `get_option('client_phone')`, `client_email`, `client_address` and `client_<network>` answer with the Site details values, so a view that still reads them is right; the options themselves are not touched.
- **Legal documents go to the trash (TPL-269, bb).** Core's `wp_delete_post()` trashes only posts and pages and deletes any other type for good unless the caller forces it; the module now moves a document to the trash on a delete without force (a script, the REST API, a plugin; also the admin's "Move to trash", which already worked) and an explicit force or an already trashed one still deletes for good. WP-CLI's `wp post delete` refuses any other type without `--force` before WordPress is asked (hard-coded in WP-CLI), so the module adds `wp legal trash <id>...` and `wp legal restore <id>...`. Proved in real WordPress: REST delete as an Editor (draft and published), `wp_delete_post` without force, the two commands, restore, force. Pest 121.
- Proved in real WordPress on the template stack: the screen as Administrator and the SEO role (403 for an Editor); a save with a bad phone refused by name; a tampered locked field not stored; Rank Math's JSON-LD on the home page showing LocalBusiness with the name, telephone, email, address, Monday opening hours and both social profiles; the shim. Per-location opening hours are in the stored shape but not editable on the screen yet. Pest 120.

## 2026.11.20.3

New module `legal`: legal documents as their own content (WP-104, TPL-253). **Adopt:** bb (a shop, staging pilot) and cs (after its December release); every other site through a later manager brief. Not Train-ready. Needs kit 2026.11.20.6 for the page and pkde-deploy 2026.11.20.5 for `legal-migrate.php` and the drift rows.

- **The post type `pkde_legal`:** public, indexable, in the sitemaps (core's; Rank Math's switch for the type is turned on once, and an Administrator may turn it off), out of the site search, title, editor and revisions, its own "Legal" admin menu, no archive.
- **Addresses at the root, `/<slug>/`:** no base. A Page with that slug always wins; a document that would clash (and a Page that would clash with a published document) is saved as a draft with an admin notice. Posts, products, product categories, the shop and every other address are untouched: only a request WordPress would otherwise take for a missing page is looked up as a document.
- **Fields** (registered meta, in REST, in a "Document details" panel): `_pkde_legal_type` (privacy, cookies, terms, returns, delivery, accessibility, modern-slavery, other), `_pkde_legal_effective`, `_pkde_legal_reviewed` (dates), `_pkde_legal_version`.
- **Who:** Administrators and Editors (the SEO role has the Editor's capabilities) through `edit_pkde_legals` and its family, installed on the first request and again when the module version changes. Core's rule that only an Administrator may edit the Privacy Policy page is lifted for a privacy document.
- **Blocks:** headings, paragraphs, lists, tables, quotes, details and separators (existing content with another block keeps rendering).
- **Core and WooCommerce:** the Privacy Policy and WooCommerce Terms page dropdowns list the documents; both settings may hold a document ID (the privacy link and the checkout terms link resolve).
- **The `legal` menu location** ("Legal"): filled automatically from the published documents in document-type order, unless a real menu is assigned to it.
- Proved in real WordPress on the template stack (documents at their addresses with the shop, a product, a category, the cart, a page and the blog beside them; clashes both ways; the roles; the editor as Editor and as Administrator; Settings > Privacy; WooCommerce 11.3 block checkout and its settings screen). Pest 111.

## 2026.11.20.2

`editor-settings` hides the kit's `keepSwatches` that are not `editorVisible` from everyone but Administrators (TPL-249, with kit 2026.11.20.5). **Adopt:** with the kit, on tcs now (staging pilot) and every site that uses `keepSwatches`; nothing changes on a site that has none.

- The theme lists the hidden swatches in its generated `editor-palettes.php` (`editorHidden`); for a user without `manage_options` the module takes them out of the editor's palette lists (`block_editor_settings_all`: `colors` and the theme/default/custom palettes). `theme.json` and the frontend CSS keep every swatch, so a block that already uses one renders the same for everyone and an Editor's page does not lose its colour.
- Pest 102.

## 2026.11.20.1

New module `faq`: FAQs as non-public content (WP-102, TPL-232). **Adopt:** bb now (staging pilot, with kit 2026.11.20.2); tcs, js, el now; rp, bp, mds, jsd, cs after their December production release. Not Train-ready.

- **The post type `pkde_faq`:** no URL, archive, search result or sitemap entry (`public` false, `rewrite` false); its own "FAQs" menu; revisions; the question is the title and the answer is the content, written with paragraphs, lists, h3 and h4 headings and bold, italic and links only.
- **The taxonomy `pkde_faq_group`:** many groups per FAQ, a column and a filter in the FAQs list, a description per group.
- **Order per group:** drag the rows of the FAQs list filtered by one group; the order is stored on the group (`_pkde_faq_order`), so one FAQ can sit in a different place in each of its groups; `menu_order` and the title are the fallback.
- **Who:** every capability of the post type and the groups is `manage_pkde_faqs`, given to Administrators and to the new role **SEO** (`pkde_seo`: the Editor's capabilities, `manage_pkde_faqs`, and Rank Math's SEO capabilities when it is active). Editors do not get it and cannot open the FAQs screen. Installed on the first request and again when the module version changes. Assigning people to the SEO role is the owner's job.
- **Page cache:** saving, trashing, re-grouping or re-ordering a FAQ, and changing a group, purges the pages that show the group (a page records its groups when it is saved); if a page with an FAQ block has not been saved since, the whole page cache is flushed instead.
- Pest 101.

## 2026.11.20

New module `editor-settings` (WP-100, TPL-209, TPL-217, TPL-219, TPL-220, TPL-222, TPL-230): the block editor by role. **Adopt:** bb now (staging pilot, with kit 2026.11.20.1); every other site the February train, through a manager brief.

- **Administrators keep the full editor; everyone else gets a safe one.** Custom colours and gradients, block locking and the unrestricted block list need `manage_options` (per user, through `block_editor_settings_all`); an Editor sees the palette swatches only and a curated list of core blocks plus the kit's and the site's own.
- **Editors cannot move, duplicate or remove a Section** (or any block carrying a Brand style): the block `lock` is set on them (never `templateLock: all`, so the writing inside stays editable) and Duplicate, Copy, Cut, Group and Ungroup are taken out of the options menu, the shortcut and the action. The menu is hidden by a MutationObserver and the editor store (no timers).
- **Fewer ways to wander off the design:** WordPress's and WooCommerce's bundled patterns are removed (only the kit's and the site's own remain), remote patterns stay off, Rank Math's blocks are hidden from the inserter for everyone (existing content still renders), the Contact Form 7 selector and Relevanssi blocks are Administrator-only.
- Pest 95 (run as an Editor and as an Administrator).

## 2026.11.19

Schema URLs and opening hours (WP-91 phase 2, TPL-182). **Adopt:** bump only. A site that sets its real opening hours and a business type loses nothing; a site that printed the seeded week stops printing it.

- **New module `schema-absolute-urls`:** every `url`, `contentUrl`, `thumbnailUrl`, `logo` and `image` in Rank Math's JSON-LD that is site-relative (`/app/uploads/logo.png`) or protocol-relative becomes absolute on the site's own origin (priority 100, after `local-business-schema`). Checked on the template stack: with the module off the logo is `"url":"/app/uploads/logo.png"`, on it is `http://localhost:8092/app/uploads/logo.png`.
- **`local-business-schema`: opening hours only when set.** Hours are printed only on a node with a business type besides Organization, and never when the rows are exactly Rank Math's seed (Monday to Sunday 09:00-17:00). A business that really is open that week returns true from the filter `pkde_platform/opening_hours_are_set`. Checked over HTTP: bare Organization with real hours has none; Store with the seed has none; Store with real hours has them, grouped by identical times.

## 2026.11.18

Staging safety net (WP-91, TPL-176; from tcs's `staging-safeguards.php`). **Adopt:** bump only; a site with its own copy of `staging-safeguards.php` (tcs) deletes it after the bump and a staging check.

- **New module `staging-safety-net`**, active whenever `WP_ENV` is not `production` (an unset `WP_ENV` is production): `X-Robots-Tag: noindex, nofollow` on every response WordPress answers (priority 9999, so it wins over the kit's `noindex, follow` on a filtered shop URL), `noindex, nofollow` in `wp_robots` and in Rank Math's robots meta, `robots.txt` replaced by `User-agent: *` / `Disallow: /` with no sitemap line (after Rank Math's robots.txt editor and `content-signal`), every WooCommerce payment gateway removed and checkout validation refuses an order.
- **Label, staging only:** a small pill "Staging - not the shop", fixed bottom-right, `pointer-events: none`, so it never covers the kit's sticky Apply bar (tcs commit 481e373). A local site shows none.
- Static files (images, PDFs) never reach PHP: pkde-deploy 2026.11.18 adds the matching `.htaccess` block.
- **Fix:** the comment in `content-signal` said staging stays a plain disallow because the site "is not public"; staging is public by WordPress's flag. Nothing changed in that module's behaviour; the new module is what keeps staging out.
- Proved on the template stack over HTTP with `WP_ENV=staging` and `development` (headers, meta, `robots.txt`, zero payment gateways, label) and `production` (none of it). Not run on a real staging site.

## 2026.11.13.1

REST users closed for anonymous visitors (owner yes, WP-88). **Adopt:** bump only.

- **New module `rest-users-private`.** `/wp/v2/users`, `/wp/v2/users/me` and `/wp/v2/users/<id>` (and `.../application-passwords`) are removed from the REST routes (404 `rest_no_route`) for everyone who is not a logged-in user who can `list_users` or `edit_posts`: in every environment, independent of Wordfence's "Prevent discovery of usernames" (so also on staging, where Wordfence is inactive). The block editor's author picker, wp-admin and the Application Passwords of an editor or administrator keep working; a logged-in subscriber or WooCommerce customer gets 404 too. Checked: oEmbed `author_url` and Rank Math's person `url` already point at the home page for users without an archive (module `author-archives`); the `author_name` and the schema name are the public byline (display name), and post responses still carry the numeric author ID and a `_links` entry that leads nowhere.

## 2026.11.13

Author archives only for real authors (WP-88, owner request). **Adopt:** bump only. A site whose blog authors are not in the `author` role sets `AUTHOR_ARCHIVE_ROLES` in `.env` (comma separated role slugs) or `add_filter('pkde_platform/author_archive_roles', ...)` first, or their archives and bylines change (see the feed entry).

- **New module `author-archives`.** Only users with an allowed role (default `author`) keep an author archive. For every other user: the archive (and `?author=N`, and the author feed) answers with the theme's normal 404, noindex, decided on `wp` before Rank Math fixes the page type (so the title is "Page not found", not the author), then again on `template_redirect` priority 1 (before `redirect_canonical`); never cached (`DONOTCACHEPAGE`, `nocache_headers()`, and W3TC does not store a 404). The `author_link` filter returns the home page for those users outside wp-admin, so bylines, Rank Math's person schema and the REST `link` field stop pointing at the dead URL. Rank Math's author sitemap, HTML author sitemap and sitemap index counts exclude every other role (through `sitemap.exclude_roles`, read from the option), and WordPress' own users sitemap is limited to the allowed roles.
- **One source for the allowed roles:** `AUTHOR_ARCHIVE_ROLES` (.env), else `['author']`, then the filter `pkde_platform/author_archive_roles`. No role is hard-coded besides the default.
- **Not changed:** the REST users list and oEmbed. On a site with Wordfence's default "Prevent discovery of usernames" (`loginSec_disableAuthorScan`) the REST list is already closed to anonymous visitors; see the feed entry.

## 2026.11.12

The site's `.env` in 1Password (WP-87, owner go 2026-11-12). **Adopt:** bump only. Nothing changes until the site's `.env` sets `WP_ADMIN_EMAIL`.

- **New module `admin-email-notice`.** A warning on Settings > General, shown to administrators, when `WP_ADMIN_EMAIL` (the constant, else the `.env` value) is a valid address that differs from the `admin_email` option. It overrides nothing, writes nothing and prints no address; the deploy's drift check ("admin_email equals WP_ADMIN_EMAIL (.env)") is the hard check.

## 2026.10.29

ADOPT ALL audit-fix batch (MGR-67, TPL-138). **Adopt:** bump only, for sites on the package; `ALLOW_XMLRPC=true` in `.env` for a site that uses XML-RPC (the WordPress mobile app, Jetpack); see the release feed.

- **XML-RPC is off by default** (new module `disable-xmlrpc`; owner decision 2026-10-29, bp/jsd/rp audits): `xmlrpc_enabled` false, every method removed, the `X-Pingback` header dropped, pings closed. `ALLOW_XMLRPC=true` in `.env` (or `add_filter('pkde_allow_xmlrpc', '__return_true')`) opts a site back in. Even then SVG uploads are refused over XML-RPC (that route writes with `wp_upload_bits()`, which has no sanitiser hook). The deploy tools also deny `xmlrpc.php` in `.htaccess` (pkde-deploy 2026.10.29.1).
- **`unfiltered_html` for administrators only** (new module `restrict-unfiltered-html`; tcs audit): Editors can no longer save script or iframes in content (stored XSS that runs for visitors and for the administrators who open it); Administrators keep it for GTM snippets and embeds. `add_filter('pkde_editors_unfiltered_html', '__return_true')` restores it for a site that needs Editors to have it.
- **safe-svg removes remote references** (`removeRemoteReferences(true)`; tcs audit): external `<use href>`, `xlink:href` and CSS `url()` targets are stripped from uploaded SVGs.
- Pest cases for the three (the pure rules, the hooks and the SVG option).

## 2026.10.28.3

- **Security fix (rp audit, RP-84):** `safe-svg` sanitised an upload only when the client-sent `$file['type']` was `image/svg+xml`, and hooked only `wp_handle_upload_prefilter`. An SVG named `x.svg` but sent as another Content-Type (or none), or uploaded through the REST API's raw-body upload or any programmatic sideload (`wp_handle_sideload_prefilter`), was stored unsanitised (WordPress stores it as `image/svg+xml` from its extension, so script and event-handler attributes survived). Now an upload is sanitised when its type says SVG OR its file name ends in `.svg` (any case), and the same sanitiser is hooked on the sideload prefilter too. Pest cases cover the decision and the two hooks. **Adopt:** bump only (all sites on the package; sites on copies get it at Phase C). Not in this release: `X-Content-Type-Options: nosniff` and a CSP for `/app/uploads` SVG (a server header: a pkde-deploy hardening-block change, tracked separately).

## 2026.10.28.2

- `local-mail-guard` also removes live-capable payment gateways from checkout when `WP_ENV=development` (manager, TPL-128). WooCommerce Stripe was already forced into test mode at runtime (settings filter, no database writes: `testmode=yes`, every non-`test_` key, secret, token and webhook secret blanked); now `woocommerce_available_payment_gateways` (priority 999) drops every gateway that is neither offline (`bacs`, `cheque`, `cod`) nor reporting test mode (`testmode` or `sandbox` = yes/1/true/on), so a live PayPal, WooPayments or Square setup in an imported database cannot take a payment from a local site. Pest cases cover the rule and the filter run with stub gateways. Staging and production are untouched. **Adopt:** nothing; a bump is enough. A gateway that keeps its test flag under another name is dropped (safe side): say so and it is added.

## 2026.10.28.1

- `local-mail-guard` also answers the rest of the live state a database import brings, at runtime and without writing to the database (MGR-61 scope, from js and bb; TPL-128). With `WP_ENV=development`: the site admin email (`admin_email`, `new_admin_email`) and the WooCommerce new/cancelled/failed order recipients and every Contact Form 7 recipient become `LOCAL_TEST_EMAIL` (default `local-test@example.com`); WooCommerce Stripe settings are forced into test mode with every key, secret, token and webhook secret blanked except the `test_` ones (so a live key can never charge a card); requests to Mailchimp, Sender, Brevo/Sendinblue, Klaviyo, MailerLite and HubSpot are refused with a WP_Error. These apply even without `MAIL_HOST`. Staging and production are untouched. The stored values stay in the database, so the scrub in `docs/modules.md` is still done; this makes a forgotten step harmless. Pest cases cover the Stripe blanking, the host list, and the whole module run in a fresh process with live-like values. **Adopt:** nothing; a bump is enough.

## 2026.10.28

- New module `local-mail-guard` (MGR-61, from el; TPL-128): a local site filled from a live database kept Post SMTP's stored `postman_options` (live SMTP login, sender) and the live Contact Form 7 recipients, so a local test form tried to send real mail through the live mailbox. When `WP_ENV` is `development`, every read of `postman_options` now answers a fresh Mailpit option (`MAIL_HOST`/`MAIL_PORT`, no login, no encryption, sender = the admin email) and PHPMailer is pointed at Mailpit last (priority 999). Nothing from the stored row is used, so no live credential is either. Without `MAIL_HOST` every message is dropped and one line goes to the error log. Staging and production are untouched. Pest cases run the module in a fresh PHP process with live-like options and check that none of their values come back.
- Settings fall back to `.env` (TPL-128, manager): a new `Pkde\Platform\setting($name)` reads the constant if `config/application.php` defined it, else `$_ENV`, `$_SERVER`, `getenv()` and Bedrock's `env()`. `phone-e164`, `login-slug`, `post-smtp-env`, `content-signal`, `google-tag-manager` and `local-mail-guard` use it, so a package bump plus a `.env` line is enough: a site no longer has to port the template's `Config::define` lines for `PHONE_DEFAULT_REGION`, `PHONE_PREFERRED_COUNTRIES`, `LOGIN_SLUG`, `SMTP_*`. **Adopt:** nothing to port; sites that already define the constants keep working (a constant wins). The template's `config/application.php` lines stay as the documented default.
- Docs: "After importing a live database" in `docs/modules.md` lists what a live import brings that no module can reach (Post SMTP options and log, CF7 recipients and reCAPTCHA keys, Stripe test mode, WooCommerce email recipients, MailPoet/Sender).

## 2026.10.27

- New opt-in module `phone-e164` (TPL-77, manager MGR-35): every Contact Form 7 `[tel]` field and the WooCommerce billing and shipping phone (classic checkout, checkout block, My Account addresses) is validated with libphonenumber and stored and mailed as E.164, for Google Ads Enhanced Conversions. Switched on by `PHONE_DEFAULT_REGION` in `.env` (blank = nothing happens); the number's own `+` and country code win, then the country the visitor picked (CF7: a hidden `<field>-country` from the kit's picker; WooCommerce: the address form's country), then the default. An invalid number is rejected with a message that names the country it tried. After a sent CF7 form the response carries `pkde_user_data` (phone and email) for the kit's data-layer push. Requires `giggsey/libphonenumber-for-php-lite` (^9.0; 9.0.41 locked in tests). Pest cases cover valid and invalid UK and international numbers, the region choice, the empty value, the message and the preferred countries.
- Hooks verified over HTTP and in Chrome with Contact Form 7 and WooCommerce 11.2.1 (see the template's `bin/docs/phone-e164.md`).

## 2026.10.26

- New module `wordfence-local-dns` (bb, local stacks only): Wordfence's per-request DNS lookup of `localhost:PORT` (its host pattern keeps the port) took about 2.2 s on every local page and was never cached. The module seeds Wordfence's `serverDNS` cache entry with a far-future timestamp and `127.0.0.1` when `WP_ENVIRONMENT_TYPE` is `local` and the entry is missing or expired. Local pages: 2.1 to 3.5 s before, 0.07 to 0.12 s after, on the template's dev stack. No effect on staging or production. Pest cases cover the entry format and the stale rule.

## 2026.10.23.2

- New module `login-slug` (MGR-54): the login slug is the same on staging and production. With `LOGIN_SLUG` set in `.env` (the template's `config/application.php` defines the constant), it answers every read of WPS Hide Login's `whl_page` option (`pre_option_whl_page`), a save of another value is ignored with a notice (Settings > General says the URL is managed in `.env`, and the field is read-only), and the stored row is never written. An unusable value (empty after cleaning, or containing `wp-login`) is ignored with an admin error. Unset = nothing changes. Verified locally with the real plugin: the stored row stays `stored-old`, the effective slug is the constant, `/<constant>/` is the login, the old slug and `wp-login.php` are 404, and a save attempt changes nothing. Pest cases cover the cleaning.

## 2026.10.23.1

- Hotfix (MGR-53), the real cause: Post SMTP 4 only calls its SMTP transport ready when the **envelope sender** is set too ("Envelope-From Email Address can not be empty"), and the overlay did not fill `envelope_sender`. With an empty stored `postman_options` row (a site where the Post SMTP wizard never ran, such as jsd staging) the active transport silently fell back to `PostmanDefaultModuleTransport` (`smtp:none:none://localhost:25`, the web server's local mail) although every other value was in force. The overlay now sets `envelope_sender` to the sender. Reproduced and verified locally with an empty stored row and a Mailpit SMTP server with login auth: before, the active transport is Default and nothing is delivered; after, it is Smtp and the test mail arrives.
- Belt and braces: with `SMTP_HOST` set, the non-secret values (transport, auth type, host, port, encryption, sender, envelope sender, sender name, sender-override lock) are also written into the stored `postman_options` on `plugins_loaded` (priority 0), only when the stored row differs, so nothing that reads the raw row misses them and the Post SMTP screen shows what is in force. The password is never stored: it stays the `POST_SMTP_AUTH_PASSWORD` constant.

## 2026.10.23

- Hotfix (MGR-53): `post-smtp-env` could leave Post SMTP without a From address, and Post SMTP 4.0.2 then marks its transport "not ready" (jsd production). The sender is now the first valid email address of `SMTP_FROM`, `SMTP_USERNAME`, `POST_SMTP_AUTH_USERNAME` (the names are read from the constants, then the environment).
- An admin notice (and one `error_log` line a day) says so when `SMTP_HOST` is set but no usable From exists, and when `SMTP_HOST` is not set on a `WP_ENV=production` site (mail would leave the web server unauthenticated). Strings go through gettext (`pkde-text`). Pest cases cover the sender chain and each notice condition.
- `composer.json` pins `config.platform.php` to 8.3.0 (dev installs only).

## 2026.10.22

- Fix: `cf7-assets-on-demand` logged its "no opt-in" notice on pages whose content has the form. A Sage/Blade view renders before its layout, so the form renders before `wp_enqueue_scripts` has run (Contact Form 7 has not registered its handles yet, so an enqueue then is dropped). The safety net now waits for that action and only enqueues late, and logs, when the page really did not opt in. Pest cases cover the decision.

## 2026.10.21.1

- The CF7 test-copy admin notice goes through gettext (domain `pkde-text`) like every other user-facing string, with the same default wording, so a site can change it with a `gettext` filter or a translation file. A test checks that every module uses only the `pkde-text` and `sage` domains.

## 2026.10.21

- First public release: the shared must-use plugins of a Bedrock WordPress site as one Composer package (cf7-assets-on-demand, cf7-test-copy, coming-soon, content-signal, disable-comments, google-tag-manager, hide-wp-version, local-business-schema, mailpit-smtp, post-smtp-env, private-usernames, safe-svg, staging-mail-guard) behind one loader file; modules can be switched off with PKDE_PLATFORM_DISABLE. GPL-2.0-or-later, SECURITY.md, a secret scan and a public-safety test in CI; the installed package contains no tests, docs or composer.json.
