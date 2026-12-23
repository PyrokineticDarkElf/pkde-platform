#!/usr/bin/env bash
#
# The Query Flood Guard rules of activate-release.sh against a REAL Apache (the httpd:2.4 image): WooCommerce's layered-navigation arguments (filter_<x>=, query_type_<x>=,
# rating_filter=) and 120 or more sage_filter_ arguments answer 410, the kit's own sage_filter_ filters below the cap and ordinary arguments are served. It also PINS the
# documented limit: mod_rewrite sees the raw query string, so a name spelled with percent-escapes is not matched (best effort by decision, see the comment above the block).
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

mkdir -p "$T/web"
echo "ok" > "$T/web/index.html"
awk '/^# BEGIN Query Flood Guard$/{f=1} f{print} /^# END Query Flood Guard$/{if(f) exit}' "$REPO_ROOT/bin/deploy/activate-release.sh" > "$T/web/.htaccess"
grep -q 'RewriteRule' "$T/web/.htaccess" || { echo "REFUSING: could not cut the rules out of activate-release.sh" >&2; exit 2; }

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
code() { curl -s -o /dev/null -g -w '%{http_code}' "http://127.0.0.1:$PORT$1"; }
expect() { local got; got="$(code "$2")"; if [ "$got" = "$3" ]; then pass=$((pass + 1)); else fail=$((fail + 1)); echo "FAIL: $1 ($2 gave $got, wanted $3)"; fi; }
many() { local n="$1" q="" i; for i in $(seq 1 "$n"); do q="$q&sage_filter_g$i=a"; done; echo "/?${q#&}"; }

expect "layered-nav filter_<name>= is answered 410" "/?filter_colour=red,blue" 410
expect "query_type_<name>= is answered 410" "/?query_type_colour=or" 410
expect "rating_filter= is answered 410" "/?rating_filter=3" 410
expect "the match is case-insensitive" "/?FILTER_Colour=red" 410
expect "after another argument too" "/?a=1&filter_size=m" 410
expect "the kit's own sage_filter_ argument is served" "/?sage_filter_colour=red" 200
expect "an array-valued filter_product_cat[]= is not matched (by construction)" "/?filter_product_cat[]=a" 200
expect "an ordinary query is served" "/?s=lamp&paged=2" 200
expect "119 sage_filter_ arguments are served" "$(many 119)" 200
expect "120 sage_filter_ arguments are answered 410 (the cap)" "$(many 120)" 410
# the documented limit: raw query string, no decoding
expect "BEST EFFORT, pinned: a name with an escaped underscore (filter%5Fcolour=) is not matched" "/?filter%5Fcolour=red" 200
expect "BEST EFFORT, pinned: a name with an escaped letter (%66ilter_colour=) is not matched" "/?%66ilter_colour=red" 200

echo "flood-guard-apache: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
