<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Registers read-only proactive health check providers for core uncovered
 * mad4b-* plugins via the `mad4b_scp_proactive_checks` filter.
 */
final class MAD4B_SCP_Plugin_Providers {
	public const VERSION = '1.0.0';

	public static function register(): void {
		add_filter( 'mad4b_scp_proactive_checks', array( __CLASS__, 'register_checks' ), 20 );
	}

	public static function register_checks( array $checks ): array {
		$specs = array(
			'provider_pricing_registry' => array(
				'slug' => 'mad4b-pricing-registry',
				'file' => 'mad4b-pricing-registry/mad4b-pricing-registry.php',
				'tier' => '0_dry_run',
			),
			'provider_cache_lifecycle' => array(
				'slug' => 'mad4b-cache-lifecycle',
				'file' => 'mad4b-cache-lifecycle/mad4b-cache-lifecycle.php',
				'tier' => '1_safe_self_heal',
			),
			'provider_deploy_canary' => array(
				'slug' => 'mad4b-deploy-canary',
				'file' => 'mad4b-deploy-canary/mad4b-deploy-canary.php',
				'tier' => '0_dry_run',
			),
			'provider_tenant_sync' => array(
				'slug' => 'mad4b-tenant-sync',
				'file' => 'mad4b-tenant-sync/mad4b-tenant-sync.php',
				'tier' => '0_dry_run',
			),
			'provider_wpml_taxonomy_parity' => array(
				'slug' => 'mad4b-wpml-taxonomy-parity',
				'file' => 'mad4b-wpml-taxonomy-parity/mad4b-wpml-taxonomy-parity.php',
				'tier' => '0_dry_run',
			),
			'provider_commerce_suite' => array(
				'slug' => 'mad4b-commerce-suite',
				'file' => 'mad4b-commerce-suite/mad4b-commerce-suite.php',
				'tier' => '0_dry_run',
			),
		);

		foreach ( $specs as $id => $spec ) {
			$slug = $spec['slug'];
			$file = $spec['file'];
			$tier = $spec['tier'];
			$checks[] = array(
				'id'            => $id,
				'scope'         => 'plugin_provider',
				'provider_type' => 'external',
				'tier'          => $tier,
				'covers'        => array( $slug ),
				'callback'      => static function ( string $site, string $domain, array &$alerts ) use ( $id, $slug, $file, $tier ): array {
					return self::evaluate_plugin( $id, $slug, $file, $tier, $site, $domain, $alerts );
				},
			);
		}

		return $checks;
	}

	private static function evaluate_plugin( string $id, string $slug, string $rel_file, string $tier, string $site, string $domain, array &$alerts ): array {
		$abs_path = WP_PLUGIN_DIR . '/' . $rel_file;
		$active   = in_array( $rel_file, (array) get_option( 'active_plugins', array() ), true );
		$exists   = is_file( $abs_path ) && filesize( $abs_path ) > 0;
		$mtime    = $exists ? gmdate( 'c', (int) filemtime( $abs_path ) ) : null;
		$ok       = $active && $exists;

		if ( ! $exists ) {
			$alerts[] = array(
				'site'             => $site,
				'domain'           => $domain,
				'source'           => 'proactive-ops-loop-v1',
				'code'             => $id . '_file_missing',
				'severity'         => 'high',
				'title'            => 'Active plugin file missing or empty: ' . $slug,
				'count'            => 1,
				'fingerprint'      => substr( hash( 'sha256', $site . '|provider|' . $slug . '|missing' ), 0, 32 ),
				'samples'          => array( $rel_file ),
				'proposed_action'  => 'Restore plugin bootstrap file from Git baseline.',
				'remediation_tier' => $tier,
			);
		}

		return array(
			'ok'       => $ok,
			'slug'     => $slug,
			'active'   => $active,
			'exists'   => $exists,
			'mtime'    => $mtime,
			'bytes'    => $exists ? (int) filesize( $abs_path ) : 0,
		);
	}
}
