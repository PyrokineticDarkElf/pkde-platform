# Sourced, not run: the ONE place that decides which WP-CLI the deploy tools use. wp.sh, activate-release.sh and wordfence-cloudflare.sh (through wp.sh) all ask it.
#
#   pkde_find_wp [<folder that may hold the shipped wp-cli.phar>]   prints "<path>|<how it was found>", fails when there is none
#
# Order: $WP_CLI (an explicit override), the PINNED STABLE phar the deploy ships (<folder>/wp-cli.phar), `command -v wp`, /usr/local/bin/wp (WP_CLI_SYSTEM_PATH in tests), ~/bin/wp.
pkde_find_wp() {
    local dir="${1:-}" found
    if [ -n "${WP_CLI:-}" ]; then echo "$WP_CLI|WP_CLI from the environment"; return 0; fi
    if [ -n "$dir" ] && [ -f "$dir/wp-cli.phar" ]; then echo "$dir/wp-cli.phar|the stable WP-CLI the deploy ships"; return 0; fi
    if found="$(command -v wp 2>/dev/null)" && [ -n "$found" ] && [ -e "$found" ]; then echo "$found|command -v wp"; return 0; fi
    if [ -e "${WP_CLI_SYSTEM_PATH:-/usr/local/bin/wp}" ]; then echo "${WP_CLI_SYSTEM_PATH:-/usr/local/bin/wp}|system install"; return 0; fi
    if [ -e "$HOME/bin/wp" ]; then echo "$HOME/bin/wp|~/bin/wp"; return 0; fi
    return 1
}
