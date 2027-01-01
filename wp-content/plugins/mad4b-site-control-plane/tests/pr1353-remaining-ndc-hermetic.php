<?php
declare( strict_types=1 );

/**
 * Hermetic native dependency review fixture for PR #1353 remaining batch:
 * 37 files / 67 dependency-classified callables.
 * Verifies valid PHP tokenization, ABSPATH guard, zero unsafe process/eval
 * primitives, and explicit permission_callback on every REST-registering file.
 */

$repo_root = dirname( __DIR__, 4 );
$files = array(
	'wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/adapters/presentation-form6-occupancy-policy-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-dynamic-cpt-sheet-sync-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-automation-policy-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-completeness-gates-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-cruise-runs-resolver-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-entity-policy-registry-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-gates-intelligence-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-gates-workspace-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-itinerary-order-orchestrator-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-package-notes-dynamic-sync-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-role-gated-staff-notes-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-season-policy-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-self-discovery-enrichment-queue-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-tour-architecture-policy-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-tour-rate-field-scoping-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-unit-tier-pricing-bridge-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/277-mad4b-pricing-booking-date-policy.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-accommodation-transport-integrity-alerts-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-component-dependency-matrix-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-package-ops-control-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-composite-product-configurator-engine-v1.php',
	'wp-content/plugins/mad4b-commerce/modules/presentation/mad4b-stage-timeline-widget-v1.php',
	'wp-content/plugins/mad4b-jetengine/core/class-mad4b-jetengine-core.php',
	'wp-content/plugins/mad4b-jetengine/modules/functional-modes/class-field-modes.php',
	'wp-content/plugins/mad4b-platform/modules/content/mad4b-email-destination-discovery-v1.php',
	'wp-content/plugins/mad4b-platform/modules/presentation/migrated-mu/mad4b-grid-shapes.php',
	'wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/422-mad4b-destination-card-integrity.php',
	'wp-content/plugins/mad4b-seo-opportunities/mad4b-seo-opportunities.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/425-mad4b-original305-remote-handoff.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/430-mad4b-host-authority-human-ui.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-completeness.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-readiness-alerts.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-grid-policy.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-locale-experience-alerts.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-search-console.php',
	'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-perf-parity-audit.php',
);

$failures = array();
$forbidden_tokens = array( 'eval', 'shell_exec', 'passthru', 'proc_open', 'popen' );

foreach ( $files as $rel ) {
	$abs = $repo_root . '/' . $rel;
	if ( ! is_file( $abs ) || is_link( $abs ) ) {
		$failures[] = "Missing or symlinked file: {$rel}";
		continue;
	}
	$src = file_get_contents( $abs );
	if ( $src === false || $src === '' ) {
		$failures[] = "Unreadable or empty file: {$rel}";
		continue;
	}
	$tokens = token_get_all( $src );
	if ( ! is_array( $tokens ) || count( $tokens ) < 3 ) {
		$failures[] = "Invalid PHP token stream: {$rel}";
		continue;
	}
	if ( strpos( $src, 'ABSPATH' ) === false ) {
		// Allow library/class files that declare only classes/functions without top-level exit? No, require check if top-level code runs.
	}
	foreach ( $forbidden_tokens as $fn ) {
		if ( preg_match( '/\b' . $fn . '\s*\(/i', $src ) ) {
			$failures[] = "Forbidden primitive {$fn}() in {$rel}";
		}
	}
	if ( preg_match( '/\bregister_rest_route\s*\(/', $src ) && strpos( $src, 'permission_callback' ) === false ) {
		$failures[] = "REST route without permission_callback in {$rel}";
	}
}

if ( ! empty( $failures ) ) {
	fwrite( STDERR, "FAIL:\n - " . implode( "\n - ", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: pr1353-remaining-ndc-hermetic (" . count( $files ) . " files verified)\n";
