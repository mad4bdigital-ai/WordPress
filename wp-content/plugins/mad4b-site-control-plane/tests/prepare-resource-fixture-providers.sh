#!/bin/bash
# Fixture-only provider provisioning; caller supplies a disposable plugins dir.
set -euo pipefail
test "$#" = 1 || { echo "Usage: $0 /disposable/wp-content/plugins" >&2; exit 2; }
tests=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$tests/../../../.." && pwd)
dest=$(realpath "$1")
# Reject ordinary WordPress installations; fixtures must be disposable trees.
test -d "$dest" && test "$(basename "$dest")" = plugins
wp_root=$(dirname "$(dirname "$dest")")
test -f "$wp_root/wp-settings.php" && test ! -e "$wp_root/wp-config.php"
case "$wp_root" in /tmp/*) ;; *) echo "DISPOSABLE_PROVIDER_FIXTURE_REQUIRED" >&2; exit 2;; esac
materialize() {
 python3 "$tests/materialize-packaged-plugin.py" --archive "$1" --plugins-dir "$dest" --slug "$2" --entry-file "$3"
}
if [ ! -f "$dest/jetformbuilder/jet-form-builder.php" ]; then
 materialize "$repo/wp-content/plugins/jetformbuilder.zip" jetformbuilder jet-form-builder.php
fi
if [ ! -f "$dest/woocommerce/woocommerce.php" ]; then
 version=11.2.2
 digest=a4746183efd951de5837396aad119f7cf508f06cb699ccb590a01cada4c44932
 if [ -n "${MAD4B_FIXTURE_WOOCOMMERCE_ARCHIVE:-}" ]; then
  archive="$MAD4B_FIXTURE_WOOCOMMERCE_ARCHIVE"
 else
  scratch=$(mktemp -d /tmp/mad4b-fixture-woo.XXXXXX)
  trap 'rm -f -- "$scratch/woocommerce.zip"; rmdir -- "$scratch"' EXIT
  archive="$scratch/woocommerce.zip"
  curl --fail --location --silent --show-error --proto '=https' --max-time 120 "https://downloads.wordpress.org/plugin/woocommerce.$version.zip" -o "$archive"
 fi
 printf '%s  %s\n' "$digest" "$archive" | sha256sum --check --status || { echo "WOOCOMMERCE_FIXTURE_ARCHIVE_DIGEST_MISMATCH" >&2; exit 1; }
 materialize "$archive" woocommerce woocommerce.php
fi
test -f "$dest/woocommerce/includes/class-wc-data-store.php"
test -f "$dest/jetformbuilder/jet-form-builder.php"
printf 'RESOURCE_FIXTURE_REQUIRED_PROVIDERS: READY\n'
