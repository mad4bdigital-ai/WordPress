#!/usr/bin/env python3
"""Regression contract for the PR #1352 source-review surfaces."""
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parents[1]
PERF = (ROOT / "includes/class-mad4b-scp-perf-parity-audit.php").read_text()
PRESENTATION = (ROOT / "includes/class-mad4b-scp-presentation-integrity.php").read_text()


def require(condition: bool, message: str) -> None:
    if not condition:
        raise SystemExit(f"FAIL: {message}")


def method_body(source: str, start: str, end: str) -> str:
    begin = source.index(start)
    finish = source.index(end, begin)
    return source[begin:finish]


# The perf audit is admin-only, read-only during evaluation, and resource-bounded.
require("return current_user_can( 'manage_options' );" in PERF, "perf audit must require manage_options")
require("'permission_callback' => array( __CLASS__, 'can_manage' )" in PERF, "REST routes must use the admin permission callback")
require("private const MAX_AUDIT_FILE_BYTES = 524288;" in PERF, "source reads must have a 512 KiB ceiling")
require("private const MAX_IMAGE_AUDIT_FILES = 1000;" in PERF, "image inventory must cap matched files")
require("private const MAX_IMAGE_AUDIT_DIRECTORIES = 200;" in PERF, "image inventory must cap traversed directories")
require("private const MAX_IMAGE_DIRECTORY_ENTRIES = 25000;" in PERF, "image inventory must cap traversed entries")
require("new DirectoryIterator( $root )" in PERF and "isLink()" in PERF, "image scan must avoid unbounded globbing and symlink traversal")
require("rawurldecode( $path )" in PERF and "realpath( $candidate )" in PERF, "local hero paths must be canonicalized")
require("strpos( $resolved, $prefix ) === 0" in PERF, "local hero paths must remain under wp-content")
require("wp_safe_remote_head(" in PERF, "ARD probe must use the safe HTTP API")
require("$ard_http === 200" in PERF and "$ard_http === -1" not in PERF, "ARD HTTP errors must fail closed")
require("'hourly', 'mad4b_scp_perf_parity_audit_cron'" in PERF, "scheduled audit must use its declared hourly cron")
require("update_option( 'mad4b_scp_last_perf_parity_audit'" in PERF, "scheduled report persistence must be explicit")
evaluate = method_body(PERF, "public static function evaluate(): array", "public static function run_live_home_probe( bool $force = false ): array")
require("update_option" not in evaluate, "interactive evaluate must not persist state")
require(len(re.findall(r"file_get_contents\s*\(", PERF)) == 1, "all perf source reads must pass through the bounded reader")

# Presentation discovery remains diagnostic; writes are isolated to explicit CLI persistence.
require("private const MAX_SOURCE_FILE_BYTES = 524288;" in PRESENTATION, "hook source reads must be bounded")
require("private const MAX_FX_SNAPSHOT_BYTES = 262144;" in PRESENTATION, "FX snapshot reads must be bounded")
require("$limit=max(1,min(500,$limit));" in PRESENTATION, "component inventory limit must have a hard ceiling")
require(PRESENTATION.count("self::read_bounded_source($file)") == 2, "both hook scanners must use bounded source reads")
require(len(re.findall(r"file_get_contents\s*\(", PRESENTATION)) == 1, "all presentation source reads must pass through the bounded reader")
require("private static function scan_theme_tree_and_taxonomy_drift" in PRESENTATION, "Theme Builder parity scan must remain explicit")
require("if ($is_contextual_query($qobj, $qslug, $qtype))" in PRESENTATION, "context-dependent listing queries must be skipped")
require("wpml_element_language_code" in PRESENTATION and "wpml_object_id" in PRESENTATION, "WPML parity must use native translation identity")
require("finally {" in PRESENTATION and "switch_lang($orig_lang)" in PRESENTATION, "WPML scan must restore the original language")
require("'posts_per_page' => 1" in PRESENTATION and "'number'     => 1" in PRESENTATION, "context probes must use one bounded sample object")
require("private static function probe_query_with_context" in PRESENTATION, "contextual query probe must remain isolated")
require("$wp_query->queried_object = $orig_queried;" in PRESENTATION and "$post = $orig_post;" in PRESENTATION,
        "contextual probe must restore WordPress global query/post state")
require("$je_data->reset_current_object();" in PRESENTATION, "contextual probe must clear JetEngine sample state when no original object exists")
discover = method_body(PRESENTATION, "public static function discover(): array", "public static function cli(")
require("update_option" not in discover, "presentation discover must not write state")
cli = PRESENTATION[PRESENTATION.index("public static function cli("):]
require("isset($assoc['persist'])" in cli and "update_option('mad4b_presentation_integrity_last_audit_v1'" in cli,
        "persistence must remain an explicit complete-report CLI option")

print("PASS: PR #1352 source review and read-only/resource-boundary regression contract")
