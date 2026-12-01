#!/usr/bin/env bash
# Integration smoke test against disposable WordPress; never a production host.
set -euo pipefail
: "${WP_PATH:?WP_PATH required}"
: "${WP_URL:?WP_URL required}"
: "${WP_ADMIN_USER:?WP_ADMIN_USER required}"
: "${WP_ADMIN_PASSWORD:?WP_ADMIN_PASSWORD required}"
: "${WP_ADMIN_EMAIL:?WP_ADMIN_EMAIL required}"
: "${WP_DB_HOST:?WP_DB_HOST required}"
: "${WP_DB_NAME:?WP_DB_NAME required}"
: "${WP_DB_USER:?WP_DB_USER required}"
: "${WP_DB_PASSWORD:?WP_DB_PASSWORD required}"
: "${PACKAGE_DIR:?PACKAGE_DIR required}"
mkdir -p "$WP_PATH"
wp core download --path="$WP_PATH" --quiet
wp config create --path="$WP_PATH" --dbname="$WP_DB_NAME" --dbuser="$WP_DB_USER" --dbpass="$WP_DB_PASSWORD" --dbhost="$WP_DB_HOST" --skip-check --quiet
wp core install --path="$WP_PATH" --url="$WP_URL" --title="Vendor integration" --admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" --admin_email="$WP_ADMIN_EMAIL" --skip-email --quiet
wp core version --path="$WP_PATH"
# The manifest is the single source of plugin inventory and optional probes.
: "${VENDOR_MANIFEST:?VENDOR_MANIFEST required}"
python3 "$(dirname "$0")/runtime_plan.py" --manifest "$VENDOR_MANIFEST" --output /tmp/mad4b-runtime-plan.json
python3 - /tmp/mad4b-runtime-plan.json "$PACKAGE_DIR" <<'PY'
import json, pathlib, subprocess, sys
plan = json.loads(pathlib.Path(sys.argv[1]).read_text())
directory = pathlib.Path(sys.argv[2])
for plugin in plan["plugins"]:
    slug = plugin["slug"]
    matches = list(directory.glob(slug + ".*.zip"))
    if len(matches) != 1:
        raise SystemExit(f"{slug}: expected exactly one ZIP, found {len(matches)}")
    subprocess.run(["wp", "plugin", "install", "--path=" + __import__("os").environ["WP_PATH"],
                    str(matches[0]), "--activate"], check=True)
    subprocess.run(["wp", "plugin", "is-active", "--path=" + __import__("os").environ["WP_PATH"], slug], check=True)
PY
wp eval --path="$WP_PATH" '
if (!class_exists("WP_Abilities_Registry")) { fwrite(STDERR, "Abilities registry missing\\n"); exit(3); }
$abilities = WP_Abilities_Registry::get_instance()->get_all_registered();
$routes = rest_get_server()->get_routes();
if (!isset($routes["/wp/v2/types"])) { fwrite(STDERR, "Core REST route missing\\n"); exit(5); }
$plan = json_decode(file_get_contents("/tmp/mad4b-runtime-plan.json"), true);
foreach ($plan["plugins"] as $plugin) {
    if (empty($plugin["probes_configured"])) { fwrite(STDERR, "No vendor-specific probes configured for " . $plugin["slug"] . "\\n"); exit(8); }
    foreach ($plugin["abilities"] as $name) {
        if (!isset($abilities[$name])) { fwrite(STDERR, "Missing ability: " . $name . "\\n"); exit(6); }
    }
    foreach ($plugin["rest_routes"] as $route) {
        if (!isset($routes[$route])) { fwrite(STDERR, "Missing REST route: " . $route . "\\n"); exit(7); }
    }
}
echo "Dynamic runtime probes passed\\n";
'
