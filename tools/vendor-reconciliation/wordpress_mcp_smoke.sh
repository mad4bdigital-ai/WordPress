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
# Capture the core-only baseline, then one-plugin-at-a-time snapshots.
snapshot() {
  local outfile="$1"
  wp eval --path="$WP_PATH" --skip-themes '
  $abilities = class_exists("WP_Abilities_Registry") ? array_keys(WP_Abilities_Registry::get_instance()->get_all_registered()) : [];
  $routes = array_keys(rest_get_server()->get_routes());
  echo json_encode(["abilities" => $abilities, "rest_routes" => $routes]);
  ' > "$outfile"
}
snapshot /tmp/mad4b-core-capabilities.json
python3 - /tmp/mad4b-runtime-plan.json "$PACKAGE_DIR" <<'PY'
import json, os, pathlib, subprocess, sys
plan = json.loads(pathlib.Path(sys.argv[1]).read_text())
directory = pathlib.Path(sys.argv[2])
wp = ["wp", "--path=" + os.environ["WP_PATH"]]
snapshots = {}
for plugin in plan["plugins"]:
    slug = plugin["slug"]
    matches = list(directory.glob(slug + ".*.zip"))
    if len(matches) != 1:
        raise SystemExit(f"{slug}: expected exactly one ZIP, found {len(matches)}")
    subprocess.run(wp + ["plugin", "install", str(matches[0])], check=True)
    subprocess.run(wp + ["plugin", "activate", slug], check=True)
    subprocess.run(wp + ["plugin", "is-active", slug], check=True)
    php = '$a=class_exists("WP_Abilities_Registry")?array_keys(WP_Abilities_Registry::get_instance()->get_all_registered()):[];$r=array_keys(rest_get_server()->get_routes());echo json_encode(["abilities"=>$a,"rest_routes"=>$r]);'
    result = subprocess.run(wp + ["eval", php], check=True, capture_output=True, text=True)
    snapshots[slug] = json.loads(result.stdout)
    subprocess.run(wp + ["plugin", "deactivate", slug], check=True)
pathlib.Path("/tmp/mad4b-isolated-snapshots.json").write_text(json.dumps(snapshots))
for plugin in plan["plugins"]:
    subprocess.run(wp + ["plugin", "activate", plugin["slug"]], check=True)
PY
python3 "$(dirname "$0")/discover_capabilities.py" --baseline /tmp/mad4b-core-capabilities.json --snapshots /tmp/mad4b-isolated-snapshots.json --output vendor-discovered-capabilities.json
# Preserve category metadata for the MAD4B adapter contract audit.
wp eval --path="$WP_PATH" '
$out = ["abilities" => []];
if (class_exists("WP_Abilities_Registry")) {
    foreach (WP_Abilities_Registry::get_instance()->get_all_registered() as $name => $ability) {
        $meta = method_exists($ability, "get_meta") ? $ability->get_meta() : [];
        $mcp = is_array($meta) && isset($meta["mcp"]) && is_array($meta["mcp"]) ? $meta["mcp"] : [];
        $out["abilities"][$name] = ["category" => method_exists($ability, "get_category") ? $ability->get_category() : null, "surface" => $mcp["surface"] ?? null, "reversible_contract" => $mcp["mad4b_reversible_contract"] ?? ""];
    }
}
file_put_contents("vendor-ability-metadata.json", json_encode($out, JSON_PRETTY_PRINT));
'
# An adapter inventory must be explicitly supplied; never infer or approve one.
if [[ -n "${ADAPTER_CONTRACTS:-}" ]]; then
  python3 "$(dirname "$0")/adapter_contract_audit.py" --contracts "$ADAPTER_CONTRACTS" --discovered vendor-ability-metadata.json --output vendor-adapter-contract-verdict.json
fi
# Capture a separate combined-runtime snapshot, after all plugins are active.
wp eval --path="$WP_PATH" --skip-themes '
$abilities = class_exists("WP_Abilities_Registry") ? array_keys(WP_Abilities_Registry::get_instance()->get_all_registered()) : [];
$routes = array_keys(rest_get_server()->get_routes());
echo json_encode(["abilities" => $abilities, "rest_routes" => $routes]);
' > vendor-combined-runtime.json
# Compare approved probes against actual full-runtime registration, independent of namespace.
wp eval --path="$WP_PATH" '
$abilities = class_exists("WP_Abilities_Registry") ? WP_Abilities_Registry::get_instance()->get_all_registered() : [];
$routes = rest_get_server()->get_routes();
$plan = json_decode(file_get_contents("/tmp/mad4b-runtime-plan.json"), true);
$out = ["plugins" => []];
foreach ($plan["plugins"] as $plugin) {
    $out["plugins"][$plugin["slug"]] = ["abilities" => array_keys($abilities), "rest_routes" => array_keys($routes)];
}
file_put_contents("/tmp/mad4b-runtime-discovered.json", json_encode($out, JSON_PRETTY_PRINT));
'
# Discovery is observational; approval is a separate, explicit fail-closed gate.
# Missing approved probes must never be reported as successful compatibility.
if [[ "${ENFORCE_VENDOR_CONTRACTS:-0}" == "1" ]]; then
  python3 "$(dirname "$0")/verify_runtime.py" --plan /tmp/mad4b-runtime-plan.json --discovered /tmp/mad4b-runtime-discovered.json --report vendor-runtime-verdict.json
else
  python3 - <<'PY'
import json
from pathlib import Path
plan = json.loads(Path("/tmp/mad4b-runtime-plan.json").read_text())
missing = [p["slug"] for p in plan["plugins"] if not p["probes_configured"]]
Path("vendor-runtime-verdict.json").write_text(json.dumps({
    "eligible": False, "mode": "discovery_only",
    "reason": "explicit_contract_approval_required",
    "plugins_without_contracts": missing
}, indent=2) + "\\n")
PY
fi
# Verify that the combined installation bootstraps and exposes core REST.
wp eval --path="$WP_PATH" '
if (!class_exists("WP_Abilities_Registry")) { fwrite(STDERR, "Abilities registry missing\\n"); exit(3); }
$routes = rest_get_server()->get_routes();
if (!isset($routes["/wp/v2/types"])) { fwrite(STDERR, "Core REST route missing\\n"); exit(5); }
echo "Combined WordPress bootstrap passed\\n";
'
