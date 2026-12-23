#!/usr/bin/env bash
#
# Test for bin/deploy/assemble-artifact.sh and check-artifact.sh: the artifact keeps every plugin's own .htaccess and leaves out only the
# docroot's. A temp tree with fake plugins; no network, nothing outside the temp dir.

set -uo pipefail
REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"
T="$(mktemp -d)" || { echo "mktemp failed" >&2; exit 2; }
trap 'rm -rf "$T"' EXIT

pass=0; fail=0
check() { if [ "$2" = "$3" ]; then pass=$((pass + 1)); else fail=$((fail + 1)); echo "FAIL: $1 (expected '$3', got '$2')"; fi; }

# The smallest tree both scripts accept.
site="$T/site"
mkdir -p "$site/web/app/plugins/wordfence/lib" "$site/web/app/plugins/w3-total-cache/pub" "$site/web/app/plugins/w3-total-cache/ini" \
         "$site/web/app/mu-plugins/pkde-platform/modules/user-privacy/private-usernames" "$site/web/app/mu-plugins/pkde-platform/modules/mail" "$site/web/app/mu-plugins/bedrock-disallow-indexing" \
         "$site/web/app/themes/sage/public/build" "$site/web/app/themes/sage/vendor/pkde/sage-kit/src" "$site/web/wp" "$site/vendor" "$site/config" "$site/bin"
for f in web/.htaccess.dist web/index.php web/wp-config.php web/wp/wp-load.php vendor/autoload.php config/application.php config/shared-paths.php \
         composer.json composer.lock wp-cli.yml web/app/themes/sage/public/build/manifest.json web/app/themes/sage/vendor/autoload.php \
         web/app/mu-plugins/bedrock-autoloader.php web/app/mu-plugins/pkde-platform/pkde-platform.php \
         web/app/mu-plugins/pkde-platform/modules/mail/staging-mail-guard.php web/app/themes/sage/vendor/pkde/sage-kit/src/KitServiceProvider.php \
         web/app/mu-plugins/pkde-platform/modules/user-privacy/private-usernames/private-usernames.php \
         web/app/mu-plugins/pkde-platform/modules/safe-svg.php web/app/mu-plugins/pkde-platform/modules/login-slug.php; do
  echo x > "$site/$f"
done
echo 'Require all denied' > "$site/web/app/plugins/wordfence/lib/.htaccess"
echo 'Require all denied' > "$site/web/app/plugins/w3-total-cache/pub/.htaccess"
echo 'Require all denied' > "$site/web/app/plugins/w3-total-cache/ini/.htaccess"
echo 'ROOT RULES' > "$site/web/.htaccess"
# The theme's folder READMEs are for developers: they must not ship (docs folders).
mkdir -p "$site/web/app/themes/sage/resources/views/vendor/pkde-kit" "$site/web/app/themes/sage/app"
echo '# readme' > "$site/web/app/themes/sage/resources/views/README.md"
echo '# readme' > "$site/web/app/themes/sage/resources/views/vendor/pkde-kit/README.md"
echo '# readme' > "$site/web/app/themes/sage/app/README.md"

# A site's repeatable content ships next to config/ (apply-pages.php), and so do the migration and page scripts.
mkdir -p "$site/content/pages"
echo '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' > "$site/content/pages/home.html"

# the pinned WP-CLI is fetched on the runner: here a fake phar and its hash stand in (no network)
echo "fake wp-cli phar" > "$T/fake.phar"
export PKDE_WP_CLI_SOURCE="$T/fake.phar"
if command -v sha512sum >/dev/null 2>&1; then export PKDE_WP_CLI_SHA512="$(sha512sum "$T/fake.phar" | cut -d' ' -f1)"; else export PKDE_WP_CLI_SHA512="$(shasum -a 512 "$T/fake.phar" | cut -d' ' -f1)"; fi
(cd "$site" && bash "$REPO_ROOT/bin/deploy/assemble-artifact.sh" dist >/dev/null 2>&1)
check "the pinned WP-CLI phar ships at bin/deploy/wp-cli.phar" "$(cmp -s "$T/fake.phar" "$site/dist/bin/deploy/wp-cli.phar" && echo yes || echo no)" yes
check "content/pages/home.html is in the artifact" "$([ -f "$site/dist/content/pages/home.html" ] && echo yes || echo no)" yes
check "site-details-migrate.php ships with its library" "$(ls "$site/dist/bin/deploy/site-details-migrate.php" "$site/dist/bin/deploy/site-details-migrate-lib.php" 2>/dev/null | wc -l | tr -d ' ')" 2
check "legal-migrate.php ships with its library" "$(ls "$site/dist/bin/deploy/legal-migrate.php" "$site/dist/bin/deploy/legal-migrate-lib.php" 2>/dev/null | wc -l | tr -d ' ')" 2
check "apply-pages.php and faq-migrate.php ship with their libraries" "$(ls "$site/dist/bin/deploy/apply-pages.php" "$site/dist/bin/deploy/apply-pages-lib.php" "$site/dist/bin/deploy/faq-migrate.php" "$site/dist/bin/deploy/faq-migrate-lib.php" 2>/dev/null | wc -l | tr -d ' ')" 4
check "wordfence lib/.htaccess is in the artifact" "$([ -f "$site/dist/web/app/plugins/wordfence/lib/.htaccess" ] && echo yes || echo no)" yes
check "w3tc pub/.htaccess is in the artifact" "$([ -f "$site/dist/web/app/plugins/w3-total-cache/pub/.htaccess" ] && echo yes || echo no)" yes
check "w3tc ini/.htaccess is in the artifact" "$([ -f "$site/dist/web/app/plugins/w3-total-cache/ini/.htaccess" ] && echo yes || echo no)" yes
check "the docroot's own .htaccess is not in the artifact" "$([ -e "$site/dist/web/.htaccess" ] && echo yes || echo no)" no
check ".htaccess.dist is in the artifact" "$([ -f "$site/dist/web/.htaccess.dist" ] && echo yes || echo no)" yes
check "the theme folder READMEs are not in the artifact" "$(ls "$site/dist/web/app/themes/sage/resources/views/README.md" "$site/dist/web/app/themes/sage/resources/views/vendor/pkde-kit/README.md" "$site/dist/web/app/themes/sage/app/README.md" 2>/dev/null | wc -l | tr -d ' ')" 0

(cd "$site" && bash "$REPO_ROOT/bin/deploy/check-artifact.sh" dist >/dev/null 2>&1); check "check-artifact passes on a complete artifact" "$?" 0
ln -s /etc/hostname "$site/dist/web/app/stray-absolute"
(cd "$site" && bash "$REPO_ROOT/bin/deploy/check-artifact.sh" dist >"$T/abslink.out" 2>&1); check "check-artifact fails on an absolute symlink in the artifact" "$?" 1
check "and names the link" "$(grep -q 'stray-absolute' "$T/abslink.out" && echo yes || echo no)" yes
rm "$site/dist/web/app/stray-absolute"
ln -s ../uploads "$site/dist/web/app/relative-ok"
(cd "$site" && bash "$REPO_ROOT/bin/deploy/check-artifact.sh" dist >/dev/null 2>&1); check "a relative symlink in the artifact is fine" "$?" 0
rm "$site/dist/web/app/relative-ok"

# the paths assemble-artifact leaves out are also forbidden by the check (a packaging slip that ships one is caught)
for item in package-lock.json public/hot bin .editorconfig .gitignore; do
  theme="$site/dist/web/app/themes/sage"; mkdir -p "$theme/$(dirname "$item")"
  if [ "$item" = bin ]; then mkdir -p "$theme/bin"; else : > "$theme/$item"; fi
  out=$(cd "$site" && bash "$REPO_ROOT/bin/deploy/check-artifact.sh" dist 2>&1); status=$?
  check "check-artifact fails on theme/$item in the artifact" "$status" 1
  case "$out" in *"themes/sage/$item"*) pass=$((pass + 1)) ;; *) fail=$((fail + 1)); echo "FAIL: theme/$item is not named: $out" ;; esac
  if [ "$item" = bin ]; then rmdir "$theme/bin"; else rm -f "$theme/$item"; fi
done
rmdir "$site/dist/web/app/themes/sage/public" 2>/dev/null || true

rm "$site/dist/web/app/plugins/wordfence/lib/.htaccess"
out=$(cd "$site" && bash "$REPO_ROOT/bin/deploy/check-artifact.sh" dist 2>&1); status=$?
check "check-artifact fails when a plugin .htaccess was dropped" "$status" 1
case "$out" in *"web/app/plugins/wordfence/lib/.htaccess"*) pass=$((pass + 1)) ;; *) fail=$((fail + 1)); echo "FAIL: the dropped file is not named: $out" ;; esac

# the shipped phar must be the pinned one
echo "tampered" > "$site/dist/bin/deploy/wp-cli.phar"
out=$(cd "$site" && bash "$REPO_ROOT/bin/deploy/check-artifact.sh" dist 2>&1); status=$?
check "check-artifact fails when bin/deploy/wp-cli.phar is not the pinned WP-CLI" "$status" 1
case "$out" in *"not the pinned WP-CLI"*) pass=$((pass + 1)) ;; *) fail=$((fail + 1)); echo "FAIL: the tampered phar is not named: $out" ;; esac
rm "$site/dist/bin/deploy/wp-cli.phar"
out=$(cd "$site" && bash "$REPO_ROOT/bin/deploy/check-artifact.sh" dist 2>&1); status=$?
check "check-artifact fails when the phar is missing" "$status" 1

# fetch-wp-cli.sh: a file that does not match the pin stops the build; a pre-release version in the pin file is refused
out=$(PKDE_WP_CLI_SHA512=deadbeef bash "$REPO_ROOT/bin/deploy/fetch-wp-cli.sh" "$T/o/wp-cli.phar" 2>&1); status=$?
check "fetch-wp-cli fails on a phar that does not match the pinned sha512" "$status" 1
check "and writes nothing" "$([ -e "$T/o/wp-cli.phar" ] && echo yes || echo no)" no
check "the version pin is a stable version and the hash pin is 128 hex characters" "$(grep -qE '^[0-9]+\.[0-9]+\.[0-9]+$' "$REPO_ROOT/bin/deploy/wp-cli.version" && grep -qE '^[0-9a-f]{128}$' "$REPO_ROOT/bin/deploy/wp-cli.sha512" && echo yes || echo no)" yes

echo "assemble-artifact: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
