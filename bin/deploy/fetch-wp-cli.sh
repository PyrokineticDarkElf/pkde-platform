#!/usr/bin/env bash
#
# Puts the PINNED, STABLE WP-CLI phar at <dest> (the deploy artifact's bin/deploy/wp-cli.phar). Run by assemble-artifact.sh on the CI runner; nothing is ever
# downloaded on a server. 20i's system `wp` was a 3.0.0-alpha build whose bundled PSR logger broke every `wp acorn ...` command, so the deploy ships its own.
#
#   bash bin/deploy/fetch-wp-cli.sh dist/bin/deploy/wp-cli.phar
#
# The version is in wp-cli.version and its sha512 in wp-cli.sha512 (both in this folder). The phar comes from the official release
# (github.com/wp-cli/wp-cli/releases/download/v<version>/wp-cli-<version>.phar) and must match BOTH the pinned sha512 and the sha512 the release publishes next to it; a pin that
# does not match the release's own file stops the build. To bump: change the version, run this once with PKDE_WP_CLI_SHA512=skip-pin to see the published hash, copy it into wp-cli.sha512.
#
# Test and offline use: PKDE_WP_CLI_SOURCE=<file> uses that file instead of downloading; PKDE_WP_CLI_SHA512=<hash> replaces the pinned hash.
set -euo pipefail

DEST="${1:?usage: fetch-wp-cli.sh <destination phar path>}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
VERSION="$(tr -d '[:space:]' < "$HERE/wp-cli.version")"
PIN="${PKDE_WP_CLI_SHA512:-$(tr -d '[:space:]' < "$HERE/wp-cli.sha512")}"
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "::error::wp-cli.version must be a stable version like 2.12.0 (got '$VERSION'): a pre-release is exactly what this pin keeps out" >&2; exit 1; }

sha512_of() { if command -v sha512sum >/dev/null 2>&1; then sha512sum "$1" | cut -d' ' -f1; else shasum -a 512 "$1" | cut -d' ' -f1; fi; }

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
BASE_URL="https://github.com/wp-cli/wp-cli/releases/download/v$VERSION"
if [ -n "${PKDE_WP_CLI_SOURCE:-}" ]; then
    cp "$PKDE_WP_CLI_SOURCE" "$TMP/wp-cli.phar"
    PUBLISHED=""
else
    curl -fsSL --retry 3 --retry-delay 5 -o "$TMP/wp-cli.phar" "$BASE_URL/wp-cli-$VERSION.phar"
    PUBLISHED="$(curl -fsSL --retry 3 --retry-delay 5 "$BASE_URL/wp-cli-$VERSION.phar.sha512" | tr -d '[:space:]' | cut -c1-128)"
fi

GOT="$(sha512_of "$TMP/wp-cli.phar")"
if [ "$PIN" = skip-pin ]; then echo "published sha512 of $VERSION: ${PUBLISHED:-$GOT}"; exit 0; fi
[ "$GOT" = "$PIN" ] || { echo "::error::the WP-CLI $VERSION phar does not match the pinned sha512 (got $GOT, pinned $PIN)" >&2; exit 1; }
if [ -n "$PUBLISHED" ] && [ "$PUBLISHED" != "$GOT" ]; then echo "::error::the WP-CLI $VERSION phar does not match the sha512 the release publishes ($PUBLISHED)" >&2; exit 1; fi

mkdir -p "$(dirname "$DEST")"
cp "$TMP/wp-cli.phar" "$DEST"
chmod 0644 "$DEST"
echo "WP-CLI $VERSION phar written to $DEST (sha512 verified${PUBLISHED:+ against the pin and the published file})"
