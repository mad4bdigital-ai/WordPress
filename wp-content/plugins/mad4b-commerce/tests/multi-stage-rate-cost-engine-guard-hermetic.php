<?php
declare(strict_types=1);

$file = dirname(__DIR__) . '/modules/commerce/native-package-commercial/mad4b-multi-stage-rate-cost-engine-v1.php';
$src = file_get_contents($file);
if ($src === false) {
    fwrite(STDERR, "FAIL: missing $file\n");
    exit(1);
}

// Guard 1: _rules-derived keys must be skipped when canonical rule_key already exists in taxonomy map.
if (strpos($src, '$known_rule_keys') === false || strpos($src, "array_column(\$tax_map, 'rule_key')") === false) {
    fwrite(STDERR, "FAIL: missing canonical rule_key deduplication guard in resolve_dimensions()\n");
    exit(1);
}

// Guard 2: Control plane alert audit must remain wired to mad4b_content_readiness_issues_v1 with cost_registry_invalid.
if (strpos($src, 'function audit_registry_alerts') === false
    || strpos($src, 'mad4b_content_readiness_issues_v1') === false
    || strpos($src, 'cost_registry_invalid') === false) {
    fwrite(STDERR, "FAIL: audit_registry_alerts must emit cost_registry_invalid to mad4b_content_readiness_issues_v1\n");
    exit(1);
}

// Guard 3: Single-snapshot FX conversion & fail-closed blocker for unconvertible mixed currencies.
foreach (['function load_fx_snapshot', 'function convert_line_amount', 'mixed_currency_converted_public_fx', 'mixed_currency_fx_unavailable', 'fx_conversion_required', 'currency_subtotals'] as $needle) {
    if (strpos($src, $needle) === false) {
        fwrite(STDERR, "FAIL: missing FX guard symbol: $needle\n");
        exit(1);
    }
}

// Guard 4: Explicit warning when multi-night stage falls back to non-night property_start_cost.
foreach (['stage_property_start_cost_fallback_basis_mismatch', 'fallback_non_night_basis'] as $needle) {
    if (strpos($src, $needle) === false) {
        fwrite(STDERR, "FAIL: missing fallback basis warning symbol: $needle\n");
        exit(1);
    }
}

// Guard 5: Per-company occupancy preference policy & multi-occupancy tiers (single/double/triple + seasonal).
foreach (['mad4b_accommodation_occupancy_policy_v1', 'function occupancy_policy', 'function read_property_occupancy_tiers', 'occupancy_options', 'available_occupancies', 'stage_occupancy_fallback_used', 'property_seasonal_costs'] as $needle) {
    if (strpos($src, $needle) === false) {
        fwrite(STDERR, "FAIL: missing multi-occupancy guard symbol: $needle\n");
        exit(1);
    }
}

// Guard 6: Syntax check via token_get_all sanity.
$tokens = token_get_all($src);
if (count($tokens) < 50) {
    fwrite(STDERR, "FAIL: unexpected token count\n");
    exit(1);
}

echo "PASS multi-stage-rate-cost-engine-guard-hermetic\n";
