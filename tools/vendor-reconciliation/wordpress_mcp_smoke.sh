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
wp plugin install --path="$WP_PATH" "$PACKAGE_DIR"/mcp-adapter.*.zip --activate
wp plugin install --path="$WP_PATH" "$PACKAGE_DIR"/fluent-crm.*.zip --activate
wp plugin install --path="$WP_PATH" "$PACKAGE_DIR"/fluent-boards.*.zip --activate
wp plugin list --path="$WP_PATH" --format=json
wp plugin status --path="$WP_PATH" mcp-adapter
wp plugin status --path="$WP_PATH" fluent-crm
wp plugin status --path="$WP_PATH" fluent-boards
wp eval --path="$WP_PATH" '
if (!class_exists("WP_Abilities_Registry")) { fwrite(STDERR, "Abilities API missing\\n"); exit(3); }
$registry = WP_Abilities_Registry::get_instance();
$all = $registry->get_all_registered();
if (empty($all)) { fwrite(STDERR, "No abilities registered\\n"); exit(4); }
echo "Abilities registered: " . count($all) . "\n";
'
wp eval --path="$WP_PATH" '
$routes = rest_get_server()->get_routes();
if (!isset($routes["/wp/v2/types"])) { fwrite(STDERR, "Core REST route absent\n"); exit(5); }
echo "REST route count: " . count($routes) . "\n";
'
