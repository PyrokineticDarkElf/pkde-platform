#!/usr/bin/env bash
#
# The Upload Hardening rewrite rules of activate-release.sh against a REAL Apache (the httpd:2.4 image): a PHP file in uploads is denied whatever the case of its extension
# (Apache maps x.PHP to PHP as well, but a RewriteRule pattern is case-sensitive unless it says NC), theme PHP is denied, and an image and a text file are served.
# The rules are cut out of the script's own heredoc, so the test cannot drift from what ships. Skips (exit 0, says so) without docker.

set -uo pipefail
REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"
command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1 || { echo "SKIP: docker is not available"; exit 0; }
T="$(mktemp -d)" || exit 2
chmod 755 "$T" # mktemp makes it 0700: on a Linux runner the httpd container (another user) could not read the docroot and answered 403 to everything
case "$(cd "$T" && pwd -P)/" in "$REPO_ROOT"/*) echo "REFUSING TO RUN: sandbox inside the repository" >&2; exit 2 ;; esac
T="$(cd "$T" && pwd -P)"
CID=""
cleanup() { [ -z "$CID" ] || docker rm -f "$CID" >/dev/null 2>&1; rm -rf "$T"; }
trap cleanup EXIT

mkdir -p "$T/web/app/uploads/2026" "$T/web/app/themes/t"
echo "plain text" > "$T/web/app/uploads/2026/readme.txt"
echo "image" > "$T/web/app/uploads/2026/pic.png"
for f in x.php x.PHP x.Php x.phtml x.PHTML x.phar x.PHAR x.php5; do echo "<?php echo 1;" > "$T/web/app/uploads/2026/$f"; done
echo "<?php echo 1;" > "$T/web/app/themes/t/functions.php"
echo "<?php echo 1;" > "$T/web/app/themes/t/functions.PHP"
# the Upload Hardening block heredoc of the script (marker line to marker line)
awk '/^# BEGIN Upload Hardening$/{f=1} f{print} /^# END Upload Hardening$/{if(f) exit}' "$REPO_ROOT/bin/deploy/activate-release.sh" > "$T/web/.htaccess"
grep -q 'BEGIN Upload Hardening' "$T/web/.htaccess" || { echo "REFUSING: could not cut the rules out of activate-release.sh" >&2; exit 2; }

cat > "$T/httpd.conf" <<'CONF'
ServerRoot "/usr/local/apache2"
Listen 80
LoadModule mpm_event_module modules/mod_mpm_event.so
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule unixd_module modules/mod_unixd.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule headers_module modules/mod_headers.so
LoadModule alias_module modules/mod_alias.so
User daemon
Group daemon
ServerName localhost
DocumentRoot "/site/web"
ErrorLog /proc/self/fd/2
TypesConfig conf/mime.types
<Directory "/site/web">
    AllowOverride All
    Require all granted
</Directory>
CONF
CID="$(docker run -d --rm -v "$T/httpd.conf:/usr/local/apache2/conf/httpd.conf:ro" -v "$T:/site:ro" -p 127.0.0.1::80 httpd:2.4 2>/dev/null)" || { echo "SKIP: the httpd image could not be started here"; exit 0; }
PORT="$(docker port "$CID" 80/tcp | head -1 | sed 's/.*://')"
for _ in $(seq 1 40); do curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break; sleep 0.25; done

pass=0; fail=0
code() { curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT$1"; }
expect() { local got; got="$(code "$2")"; if [ "$got" = "$3" ]; then pass=$((pass + 1)); else fail=$((fail + 1)); echo "FAIL: $1 ($2 gave $got, wanted $3)"; fi; }
for f in x.php x.PHP x.Php x.phtml x.PHTML x.phar x.PHAR x.php5; do expect "uploads $f is denied" "/app/uploads/2026/$f" 403; done
expect "theme functions.php is denied" "/app/themes/t/functions.php" 403
expect "theme functions.PHP is denied" "/app/themes/t/functions.PHP" 403
expect "an uploaded text file is served" "/app/uploads/2026/readme.txt" 200
expect "an uploaded image is served" "/app/uploads/2026/pic.png" 200

echo "upload-hardening-apache: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
