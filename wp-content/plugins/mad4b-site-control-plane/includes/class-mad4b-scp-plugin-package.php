<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Governed certified plugin-package install/replace surface.
 *
 * Authority is repository/provider-contract derived. Callers cannot supply
 * arbitrary package URLs, filesystem paths, versions, hashes, or plugin files.
 * The mutation is plan-bound, Staging-only by default, preserves activation
 * state, creates an out-of-webroot backup, verifies exact archive SHA-256 and
 * certified critical-file hashes, and rolls back on same-request disk readback
 * failure.
 */
final class MAD4B_SCP_Plugin_Package {
	const PLAN_CONTRACT  = 'mad4b.plugin-package-plan.v1';
	const APPLY_CONTRACT = 'mad4b.plugin-package-apply.v1';

	public static function boot() {
		// Reuse the existing certified provider package pipeline for any plugin;
		// the recovery layer never installs unregistered plugin archives.
		if ( ! class_exists( 'MAD4B_SCP_Plugin_Update_Recovery', false ) )
			require_once __DIR__ . '/class-mad4b-scp-plugin-update-recovery.php';
		MAD4B_SCP_Plugin_Update_Recovery::boot();
		if ( ! class_exists( 'MAD4B_SCP_Plugin_Update_Evidence', false ) )
			require_once __DIR__ . '/class-mad4b-scp-plugin-update-evidence.php';
		MAD4B_SCP_Plugin_Update_Evidence::boot();
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 34 );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;

		if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( 'mad4b/plugin-package-plan' ) ) {
			wp_register_ability(
				'mad4b/plugin-package-plan',
				array(
					'label' => 'Plan Certified Plugin Package Install or Replace',
					'description' => 'Read-only exact-artifact preflight for a repository-certified plugin package.',
					'category' => 'mad4b-read',
					'execute_callback' => array( __CLASS__, 'plan' ),
					'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
					'input_schema' => self::plan_schema(),
					'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
					'meta' => array(
						'public' => false,
						'show_in_rest' => false,
						'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
						'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					),
				)
			);
		}

		if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( 'mad4b/plugin-package-apply' ) ) {
			wp_register_ability(
				'mad4b/plugin-package-apply',
				array(
					'label' => 'Apply Certified Plugin Package Install or Replace',
					'description' => 'Governed Staging install/replace of an exact repository-certified plugin package with rollback.',
					'category' => 'mad4b-admin',
					'execute_callback' => array( __CLASS__, 'apply' ),
					'permission_callback' => array( __CLASS__, 'can_apply' ),
					'input_schema' => self::apply_schema(),
					'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
					'meta' => array(
						'public' => false,
						'show_in_rest' => false,
						'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ),
						'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
					),
				)
			);
		}
	}

	public static function can_apply( $input = null ) {
		$granted = MAD4B_SCP_Policy::can_admin();
		if ( is_wp_error( $granted ) || ! $granted ) return $granted;
		if ( ! MAD4B_SCP_Policy::can_mutate() ) return new WP_Error( 'mad4b_mutation_disabled', 'MAD4B mutation surfaces are disabled.' );
		if ( ! class_exists( 'MAD4B_SCP_Authorization' ) ) return new WP_Error( 'mad4b_authorization_unavailable', 'MAD4B central authorization is unavailable.' );
		return MAD4B_SCP_Authorization::authorize_mutation( 'mad4b/plugin-package-apply', 'mad4b-admin', 'core', is_array( $input ) ? $input : array() );
	}

	public static function plan( $input ) {
		$input = is_array( $input ) ? $input : array();
        // Optional security plugins reuse this same governed package-plan ability.
        $security_id = sanitize_key( (string) ( $input['provider_id'] ?? '' ) );
        if ( 0 === strpos( $security_id, 'security-' ) ) {
            require_once __DIR__ . '/class-mad4b-scp-official-security-packages.php';
            return MAD4B_SCP_Official_Security_Packages::plan( $input );
        }
		$provider = isset( $input['provider_id'] ) ? sanitize_key( (string) $input['provider_id'] ) : '';
		$component = isset( $input['component'] ) ? sanitize_key( (string) $input['component'] ) : '';
		$source = isset( $input['source'] ) ? sanitize_key( (string) $input['source'] ) : 'auto_certified';
		$reason = isset( $input['reason'] ) ? sanitize_text_field( (string) $input['reason'] ) : '';

		// Resolve route before provider authority. The resolver is pure and
		// cannot authorize a plan, download a package, or start a mutation.
		require_once __DIR__ . '/class-mad4b-scp-package-route-resolver.php';
		$inventory = class_exists( 'MAD4B_SCP_Provider_Contracts' ) ? ( method_exists( 'MAD4B_SCP_Provider_Contracts', 'package_inventory' ) ? MAD4B_SCP_Provider_Contracts::package_inventory() : MAD4B_SCP_Provider_Contracts::all() ) : array();
		// Package planning must use the same exact, deployment-bound Site Profile
		// as write authority. Hostname and raw WordPress environment alone do
		// not authorize an update, especially on copied staging sandboxes.
		$environment = 'unknown';
		if ( class_exists( 'MAD4B_SCP_Site_Profile' )
			&& method_exists( 'MAD4B_SCP_Site_Profile', 'environment_resolution' ) ) {
			$resolution = MAD4B_SCP_Site_Profile::environment_resolution();
			if ( is_array( $resolution ) && ! empty( $resolution['profile_environment_authoritative'] )
				&& empty( $resolution['wordpress_profile_mismatch'] ) ) {
				$environment = sanitize_key( (string) ( $resolution['effective_environment'] ?? 'unknown' ) );
			}
		}
		$route = MAD4B_SCP_Package_Route_Resolver::resolve( $provider, $environment, $inventory );
		if ( 'control_plane_host_local_git' === $route['route'] ) {
			return new WP_Error( 'mad4b_control_plane_host_release_router_required',
				'Use the exact signed Host release router for the locally pinned Git candidate. This is not WordPress installation authority.', $route );
		}
        if ( 'control_plane_official_release' === $route['route'] ) {
            return new WP_Error( 'mad4b_control_plane_self_update_route_required',
                'Use the dedicated native Control Plane official release planner. Package routing does not authorize installation.', $route );
        }
		if ( 'control_plane_exact_head' === $route['route'] ) {
			return new WP_Error( 'mad4b_control_plane_self_update_route_required', 'Use the governed Control Plane selected-head planner.', $route );
		}
		if ( 'certified_provider_package' !== $route['route'] ) {
			return new WP_Error( 'mad4b_plugin_package_provider_uncertified', 'Requested plugin provider has no certified package authority.', $route );
		}

		$authority = self::authority( $provider, $component );
		if ( is_wp_error( $authority ) ) return $authority;

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		$plugin_file = $authority['plugin_file'];
		$installed = isset( $plugins[ $plugin_file ] );
		$current_version = $installed && isset( $plugins[ $plugin_file ]['Version'] ) ? (string) $plugins[ $plugin_file ]['Version'] : '';
		$current_active = false;
		$current_site_active = false;
		$current_network_active = false;
		if ( $installed ) {
			$activation_state = class_exists( 'MAD4B_SCP_Plugin_Activation_State' ) ? MAD4B_SCP_Plugin_Activation_State::snapshot( $plugin_file ) : new WP_Error( 'mad4b_plugin_activation_state_unavailable', 'Shared plugin activation-state service is unavailable.' );
			if ( is_wp_error( $activation_state ) ) return $activation_state;
			$current_active = ! empty( $activation_state['effective_active'] );
			$current_site_active = ! empty( $activation_state['site_active'] );
			$current_network_active = ! empty( $activation_state['network_active'] );
		}
		$blockers = array();

		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::environment_allowed( array( 'staging' ), 'write' ) ) {
			$blockers[] = 'staging_enrolled_write_profile_required';
		}
		if ( self::protected_plugin( $plugin_file ) ) $blockers[] = 'protected_control_plane_dependency';
		if ( $installed && hash_equals( $authority['version'], $current_version ) ) $blockers[] = 'already_on_certified_target_version';
		if ( $installed && '' !== $current_version && version_compare( $current_version, $authority['version'], '>' ) ) $blockers[] = 'certified_target_is_older_than_runtime';
		if ( ! $installed && ! current_user_can( 'install_plugins' ) ) $blockers[] = 'install_plugins_capability_required';
		if ( $installed && ! current_user_can( 'update_plugins' ) ) $blockers[] = 'update_plugins_capability_required';

		$source_state = self::source_state( $source, $plugin_file, $authority );
		if ( is_wp_error( $source_state ) ) {
			$blockers[] = $source_state->get_error_code();
			$source_state = array(
				'source' => $source,
				'available' => false,
				'package_sha256_verified' => false,
				'caller_supplied_location_allowed' => false,
			);
		} elseif ( empty( $source_state['available'] ) ) {
			$blockers[] = 'certified_package_source_unavailable';
		}

		$state_payload = array(
			'plugin_file' => $plugin_file,
			'installed' => $installed,
			'current_version' => $current_version,
			'current_active' => (bool) $current_active,
			'current_site_active' => (bool) $current_site_active,
			'current_network_active' => (bool) $current_network_active,
		);
		$state_sha = self::digest( $state_payload );

		$plan = array(
			'contract' => self::PLAN_CONTRACT,
			'provider_id' => $provider,
			'component' => $component,
			'operation' => $installed ? 'replace' : 'install',
			'plugin_file' => $plugin_file,
			'archive' => $authority['archive'],
			'current_version' => $current_version,
			'target_version' => $authority['version'],
			'certified_archive_sha256' => $authority['archive_sha256'],
			'critical_file_count' => count( $authority['critical_files'] ),
			'state_sha256' => $state_sha,
			'current_active' => (bool) $current_active,
			'current_site_active' => (bool) $current_site_active,
			'current_network_active' => (bool) $current_network_active,
			'source' => $source_state,
			'caller_supplied_url_allowed' => false,
			'caller_supplied_path_allowed' => false,
			'github_ci_terminal_verdict_required' => false,
			'source_owned_provider_package_digest_required' => true,
			'unsigned_or_unregistered_plugin_update_allowed' => false,
			'independent_native_test_failure_is_not_a_ci_outage' => true,
			'production_allowed' => false,
			'backup_required' => $installed,
			'activation_state_preserved' => true,
			'rollback_on_failed_disk_readback' => true,
			'separate_runtime_readback_required' => true,
			'eligible' => empty( $blockers ),
			'blockers' => array_values( array_unique( $blockers ) ),
			'reason' => $reason,
			'mutation_performed' => false,
			'authority_created' => false,
			'authorizing' => false,
		);
		sort( $plan['blockers'], SORT_STRING );
		$plan['plan_sha256'] = self::digest( $plan );
		$plan['write_binding'] = array( 'expected_plan_sha256' => $plan['plan_sha256'] );
		return $plan;
	}

	public static function apply( $input ) {
		$input = is_array( $input ) ? $input : array();
        // Reuse the existing high-impact OAuth/Write ability for official security packages.
        $security_id = sanitize_key( (string) ( $input['provider_id'] ?? '' ) );
        if ( 0 === strpos( $security_id, 'security-' ) ) {
            require_once __DIR__ . '/class-mad4b-scp-official-security-packages.php';
            return MAD4B_SCP_Official_Security_Packages::apply( $input );
        }
		$expected_plan = isset( $input['expected_plan_sha256'] ) ? strtolower( trim( (string) $input['expected_plan_sha256'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected_plan ) ) return new WP_Error( 'mad4b_plugin_package_plan_digest_required', 'expected_plan_sha256 from a reviewed plugin package plan is required.' );

		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) return $plan;
		if ( ! hash_equals( $plan['plan_sha256'], $expected_plan ) ) {
			return new WP_Error( 'mad4b_plugin_package_plan_changed', 'Plugin package plan changed since review.', array( 'current_plan_sha256' => $plan['plan_sha256'], 'expected_plan_sha256' => $expected_plan ) );
		}
		if ( empty( $plan['eligible'] ) ) return new WP_Error( 'mad4b_plugin_package_preflight_blocked', 'Plugin package preflight blocked the mutation.', array( 'blockers' => $plan['blockers'] ) );

		$provider = sanitize_key( (string) $input['provider_id'] );
		$component = isset( $input['component'] ) ? sanitize_key( (string) $input['component'] ) : '';
		$source = isset( $input['source'] ) ? sanitize_key( (string) $input['source'] ) : 'auto_certified';
		$authority = self::authority( $provider, $component );
		if ( is_wp_error( $authority ) ) return $authority;

		$resolved_source = isset( $plan['source']['resolved_source'] ) ? sanitize_key( (string) $plan['source']['resolved_source'] ) : $source;
		$package = self::materialize_package( $resolved_source, $authority['plugin_file'], $authority );
		if ( is_wp_error( $package ) ) return $package;

		$before = self::disk_state( $authority['plugin_file'] );
		if ( is_wp_error( $before ) && 'install' !== $plan['operation'] ) {
			self::cleanup_package( $package );
			return $before;
		}

		$backup = 'install' === $plan['operation'] ? array( 'backup_id' => '', 'backup_path' => '', 'created' => false ) : self::backup_plugin( $authority['plugin_file'] );
		if ( is_wp_error( $backup ) ) {
			self::cleanup_package( $package );
			return $backup;
		}

		$install = self::install_package( $package['path'] );
		self::cleanup_package( $package );
		if ( is_wp_error( $install ) ) {
			$rollback = self::rollback( $authority['plugin_file'], $backup, $before );
			$rollback_ok = ! is_wp_error( $rollback );
			MAD4B_SCP_Audit::record( 'mad4b/plugin-package-apply', array( 'provider_id' => $provider, 'component' => $component, 'plugin' => $authority['plugin_file'], 'target_version' => $authority['version'], 'plan_sha256' => $expected_plan, 'backup_id' => isset( $backup['backup_id'] ) ? $backup['backup_id'] : '', 'failure_phase' => 'install', 'failure_code' => $install->get_error_code(), 'readback_verified' => false, 'rollback_attempted' => true, 'rollback_ok' => $rollback_ok ), 'failure' );
			return new WP_Error( 'mad4b_plugin_package_install_failed_with_rollback_status', 'Certified plugin package installation failed; rollback status is attached.', array( 'cause_code' => $install->get_error_code(), 'cause_message' => $install->get_error_message(), 'rollback_ok' => $rollback_ok, 'rollback_error_code' => is_wp_error( $rollback ) ? $rollback->get_error_code() : '' ) );
		}

		$activation = self::restore_activation_state( $authority['plugin_file'], is_array( $before ) ? $before : array() );
		if ( is_wp_error( $activation ) ) {
			$rollback = self::rollback( $authority['plugin_file'], $backup, $before );
			$rollback_ok = ! is_wp_error( $rollback );
			MAD4B_SCP_Audit::record( 'mad4b/plugin-package-apply', array( 'provider_id' => $provider, 'component' => $component, 'plugin' => $authority['plugin_file'], 'target_version' => $authority['version'], 'plan_sha256' => $expected_plan, 'backup_id' => isset( $backup['backup_id'] ) ? $backup['backup_id'] : '', 'failure_phase' => 'activation_state_restore', 'failure_code' => $activation->get_error_code(), 'readback_verified' => false, 'rollback_attempted' => true, 'rollback_ok' => $rollback_ok ), 'failure' );
			return new WP_Error( 'mad4b_plugin_package_activation_restore_failed_with_rollback_status', 'Plugin activation-state restoration failed; rollback status is attached.', array( 'cause_code' => $activation->get_error_code(), 'cause_message' => $activation->get_error_message(), 'rollback_ok' => $rollback_ok, 'rollback_error_code' => is_wp_error( $rollback ) ? $rollback->get_error_code() : '' ) );
		}

		$readback = self::verify_disk_readback( $authority );
		if ( is_wp_error( $readback ) ) {
			$rollback = self::rollback( $authority['plugin_file'], $backup, $before );
			MAD4B_SCP_Audit::record( 'mad4b/plugin-package-apply', array( 'provider_id' => $provider, 'component' => $component, 'plugin' => $authority['plugin_file'], 'target_version' => $authority['version'], 'plan_sha256' => $expected_plan, 'backup_id' => isset( $backup['backup_id'] ) ? $backup['backup_id'] : '', 'readback_verified' => false, 'rollback_attempted' => true, 'rollback_ok' => ! is_wp_error( $rollback ) ), 'failure' );
			return new WP_Error( 'mad4b_plugin_package_readback_failed_rolled_back', 'Certified plugin package disk readback failed; previous plugin files were restored when available.', array( 'readback_error' => $readback->get_error_code(), 'rollback_ok' => ! is_wp_error( $rollback ) ) );
		}

		MAD4B_SCP_Audit::record(
			'mad4b/plugin-package-apply',
			array(
				'provider_id' => $provider,
				'component' => $component,
				'plugin' => $authority['plugin_file'],
				'before_version' => is_array( $before ) && isset( $before['version'] ) ? $before['version'] : '',
				'after_version' => $readback['version'],
				'package_sha256' => $package['sha256'],
				'plan_sha256' => $expected_plan,
				'backup_id' => isset( $backup['backup_id'] ) ? $backup['backup_id'] : '',
				'readback_verified' => true,
				'activation_state_preserved' => true,
			)
		);

		return array(
			'contract' => self::APPLY_CONTRACT,
			'provider_id' => $provider,
			'component' => $component,
			'plugin_file' => $authority['plugin_file'],
			'operation' => $plan['operation'],
			'before_version' => is_array( $before ) && isset( $before['version'] ) ? $before['version'] : '',
			'after_version' => $readback['version'],
			'certified_archive_sha256' => $authority['archive_sha256'],
			'package_sha256' => $package['sha256'],
			'plan_sha256' => $expected_plan,
			'backup_id' => isset( $backup['backup_id'] ) ? $backup['backup_id'] : '',
			'readback_verified' => true,
			'activation_state_preserved' => true,
			'runtime_reboot_required' => true,
			'next_readback' => array( 'wp-import-export/status', 'mad4b/provider-capability-certification', 'mad4b/provider-mcp-mount-plan', 'mad4b/runtime-self-test' ),
			'authorizing' => false,
			'authority_created' => false,
		);
	}

	/** Static, non-authorizing resolution hints; never returns URLs or usable grants. */
	private static function package_route_guidance( $reason ) {
		$control_plane = 'control_plane' === $reason;
		return array(
			'contract' => 'mad4b.plugin-package-route-guidance.v1',
			'route' => $control_plane ? 'governed_control_plane_self_update' : 'certified_provider_inventory',
			'next_read_ability' => $control_plane ? 'mad4b/control-plane-selected-head-plan' : '',
			'certified_inventory_path' => $control_plane ? '' : 'config/certified-providers.json',
			'alternative_read_ability' => $control_plane ? 'mad4b/control-plane-upload-plan' : '',
			'reason' => $reason,
			'caller_supplied_package_allowed' => false,
			'auto_apply_allowed' => false,
			'production_allowed' => false,
			'mutation_performed' => false,
		);
	}

	private static function authority( $provider, $component ) {
		// The core control plane owns its separate, exact-artifact self-update workflow.
		// Never route it through third-party provider installation or silently widen
		// the certified-provider catalog to make a self-replacement appear eligible.
		if ( in_array( $provider, array( 'mad4b', 'mad4b-site-control-plane', 'mad4b_site_control_plane' ), true ) ) {
			return new WP_Error(
				'mad4b_control_plane_self_update_route_required',
				'The MAD4B control plane must use the governed control-plane update coordinator, not the certified third-party plugin-package pipeline.',
				self::package_route_guidance( 'control_plane' )
			);
		}
		if ( '' === $provider || ! class_exists( 'MAD4B_SCP_Provider_Contracts' ) ) return new WP_Error( 'mad4b_plugin_package_provider_required', 'A cataloged provider_id is required.', self::package_route_guidance( 'missing_provider' ) );
		$target_version = class_exists( 'MAD4B_SCP_Runtime_Release_Set', false )
			&& MAD4B_SCP_Runtime_Release_Set::component_apply_in_progress( $provider )
			? MAD4B_SCP_Runtime_Release_Set::active_component_target_version( $provider )
			: '';
		$contract = '' !== $target_version && method_exists( 'MAD4B_SCP_Provider_Contracts', 'get_for_version' )
			? MAD4B_SCP_Provider_Contracts::get_for_version( $provider, $target_version )
			: ( method_exists( 'MAD4B_SCP_Provider_Contracts', 'package_contract' ) ? MAD4B_SCP_Provider_Contracts::package_contract( $provider ) : MAD4B_SCP_Provider_Contracts::get( $provider ) );
		if ( ! is_array( $contract ) || empty( $contract ) ) return new WP_Error( 'mad4b_plugin_package_provider_uncertified', 'Provider has no exact repository certification authority for the requested runtime release-set version.', self::package_route_guidance( 'uncertified_provider' ) );

		$authority = $contract;
		if ( '' !== $component ) {
			if ( empty( $contract['components'][ $component ] ) || ! is_array( $contract['components'][ $component ] ) ) return new WP_Error( 'mad4b_plugin_package_component_uncertified', 'Requested provider component has no certification authority.' );
			$authority = $contract['components'][ $component ];
		}
		$plugin_file = isset( $authority['plugin_file'] ) ? wp_normalize_path( (string) $authority['plugin_file'] ) : '';
		$version = isset( $authority['version'] ) ? trim( (string) $authority['version'] ) : '';
		$archive = isset( $authority['archive'] ) ? basename( (string) $authority['archive'] ) : '';
		$sha = isset( $authority['archive_sha256'] ) ? strtolower( trim( (string) $authority['archive_sha256'] ) ) : '';
		$critical = isset( $authority['critical_files'] ) && is_array( $authority['critical_files'] ) ? $authority['critical_files'] : array();
		$certification_authority = isset( $authority['certification_authority'] ) ? trim( (string) $authority['certification_authority'] ) : '';
		$repository_artifact_path = '';
		if ( 0 === strpos( $certification_authority, 'repository_artifact:' ) ) {
			$repository_artifact_path = ltrim( substr( $certification_authority, strlen( 'repository_artifact:' ) ), '/' );
			if ( ! preg_match( '#^wp-content/plugins/[A-Za-z0-9._-]+\.zip$#', $repository_artifact_path ) || basename( $repository_artifact_path ) !== $archive ) $repository_artifact_path = '';
		}
		if ( '' === $plugin_file || '.' === dirname( $plugin_file ) || '' === dirname( $plugin_file ) || '' === $version || '' === $archive || ! preg_match( '/^[a-f0-9]{64}$/', $sha ) || empty( $critical ) ) {
			return new WP_Error( 'mad4b_plugin_package_authority_incomplete', 'Certified provider package authority is incomplete.' );
		}
		return array(
			'provider_id' => $provider,
			'component' => $component,
			'plugin_file' => ltrim( $plugin_file, '/' ),
			'version' => $version,
			'archive' => $archive,
			'archive_sha256' => $sha,
			'critical_files' => $critical,
			'repository_artifact_path' => $repository_artifact_path,
			'certification_authority' => $certification_authority,
			'package_url' => isset( $authority['package_url'] ) ? trim( (string) $authority['package_url'] ) : '',
			'archive_bytes' => isset( $authority['archive_bytes'] ) ? (int) $authority['archive_bytes'] : 0,
		);
	}

	private static function source_state( $source, $plugin_file, array $authority ) {
		$source = sanitize_key( (string) $source );
		if ( 'auto_certified' === $source ) {
			$upstream = self::certified_upstream_release_state( $authority );
			if ( ! empty( $upstream['available'] ) ) {
				$upstream['requested_source'] = 'auto_certified';
				$upstream['resolved_source'] = 'certified_upstream_release';
				return $upstream;
			}
			$offer = self::wordpress_update_offer_state( $plugin_file, $authority );
			if ( ! empty( $offer['available'] ) ) {
				$offer['requested_source'] = 'auto_certified';
				$offer['resolved_source'] = 'wordpress_update_offer';
				return $offer;
			}
			$local = self::certified_local_archive_state( $authority );
			if ( ! empty( $local['available'] ) ) {
				$local['requested_source'] = 'auto_certified';
				$local['resolved_source'] = 'certified_local_archive';
				return $local;
			}
			$repository = self::certified_repository_archive_state( $authority );
			if ( ! empty( $repository['available'] ) ) {
				$repository['requested_source'] = 'auto_certified';
				$repository['resolved_source'] = 'certified_repository_archive';
				return $repository;
			}
			return new WP_Error( 'certified_package_source_unavailable', 'No exact server-resolved certified package source is currently available.' );
		}
		if ( 'certified_upstream_release' === $source ) return self::certified_upstream_release_state( $authority );
		if ( 'certified_local_archive' === $source ) return self::certified_local_archive_state( $authority );
		if ( 'certified_repository_archive' === $source ) return self::certified_repository_archive_state( $authority );
		if ( 'wordpress_update_offer' === $source ) return self::wordpress_update_offer_state( $plugin_file, $authority );
		return new WP_Error( 'plugin_package_source_not_allowed', 'Only server-resolved auto_certified, certified_upstream_release, certified_repository_archive, certified_local_archive, or wordpress_update_offer sources are allowed.' );
	}

	private static function certified_upstream_release_state( array $authority ) {
		$url = isset( $authority['package_url'] ) ? trim( (string) $authority['package_url'] ) : '';
		$bytes = isset( $authority['archive_bytes'] ) ? (int) $authority['archive_bytes'] : 0;
		$valid = self::certified_upstream_url_allowed( $url, $authority )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', isset( $authority['archive_sha256'] ) ? (string) $authority['archive_sha256'] : '' )
			&& $bytes > 0;
		return array(
			'source' => 'certified_upstream_release',
			'resolved_source' => 'certified_upstream_release',
			'available' => $valid,
			'package_sha256_verified' => false,
			'package_sha256_verified_at_apply' => true,
			'expected_bytes' => $bytes,
			'caller_supplied_location_allowed' => false,
			'remote_request_performed' => false,
		);
	}

	private static function certified_upstream_url_allowed( $url, array $authority ) {
		$url = trim( (string) $url );
		if ( '' === $url || 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) return false;
		if ( 'github.com' !== strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) return false;
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		// The existing MCP Adapter lane is unchanged. First-party release
		// transport is available only to an already certified provider row.
		// Published evidence, a caller URL, or a candidate pin is not authority.
		if ( 1 !== preg_match( '#^/WordPress/mcp-adapter/releases/download/v[0-9A-Za-z._-]+/mcp-adapter\.zip$#', $path ) ) {
			$provider = (string) ( $authority['provider_id'] ?? '' );
			$plugin = (string) ( $authority['plugin_file'] ?? '' );
			$sha = (string) ( $authority['archive_sha256'] ?? '' );
			$certificate = (string) ( $authority['certification_authority'] ?? '' );
			if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9-]*$/D', $provider )
				|| in_array( $provider, array( 'mad4b-site-control-plane', 'mcp-adapter', 'dynamic-filter-seo-bridge' ), true )
				|| '' !== (string) ( $authority['component'] ?? '' )
				|| 1 !== preg_match( '#^' . preg_quote( $provider, '#' ) . '/[A-Za-z0-9._-]+[.]php$#D', $plugin )
				|| 1 !== preg_match( '/^first_party_master_release:([a-f0-9]{40})$/D', $certificate, $source )
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $sha ) ) return false;
			$asset = 'mad4b-component-' . $provider . '-' . $source[1] . '-' . $sha . '.zip';
			if ( $asset !== (string) ( $authority['archive'] ?? '' ) ) return false;
			$expected = 'https://github.com/mad4bdigital-ai/WordPress/releases/download/mad4b-site-control-plane-update-channel/' . $asset;
			if ( ! hash_equals( $expected, $url ) ) return false;
		}
		return function_exists( 'wp_http_validate_url' ) ? (bool) wp_http_validate_url( $url ) : true;
	}

	private static function certified_local_archive_state( array $authority ) {
		$path = self::local_archive_path( $authority['archive'] );
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) return array(
			'source' => 'certified_local_archive',
			'resolved_source' => 'certified_local_archive',
			'available' => false,
			'package_sha256_verified' => false,
			'archive' => $authority['archive'],
			'caller_supplied_location_allowed' => false,
			'remote_request_performed' => false,
		);
		$sha = hash_file( 'sha256', $path );
		$verified = is_string( $sha ) && hash_equals( $authority['archive_sha256'], strtolower( $sha ) );
		return array(
			'source' => 'certified_local_archive',
			'resolved_source' => 'certified_local_archive',
			'available' => $verified,
			'package_sha256_verified' => $verified,
			'archive' => $authority['archive'],
			'caller_supplied_location_allowed' => false,
			'remote_request_performed' => false,
		);
	}

	private static function certified_repository_archive_state( array $authority ) {
		$source_sha = self::repository_source_commit_sha();
		$path = isset( $authority['repository_artifact_path'] ) ? (string) $authority['repository_artifact_path'] : '';
		$available = 1 === preg_match( '/^[a-f0-9]{40}$/', $source_sha ) && '' !== $path;
		return array(
			'source' => 'certified_repository_archive',
			'resolved_source' => 'certified_repository_archive',
			'available' => $available,
			'repository_source_commit_sha' => $source_sha,
			'repository_artifact_path' => $path,
			'exact_build_source_bound' => $available,
			'package_sha256_verified' => false,
			'package_sha256_verified_at_apply' => true,
			'caller_supplied_location_allowed' => false,
			'remote_request_performed' => false,
		);
	}

	private static function wordpress_update_offer_state( $plugin_file, array $authority ) {
		$offer = self::update_offer( $plugin_file );
		if ( empty( $offer ) ) return array(
			'source' => 'wordpress_update_offer',
			'resolved_source' => 'wordpress_update_offer',
			'available' => false,
			'target_version_match' => false,
			'package_download_available' => false,
			'package_sha256_verified' => false,
			'package_sha256_verified_at_apply' => true,
			'caller_supplied_location_allowed' => false,
			'remote_request_performed' => false,
		);
		$offered_version = isset( $offer->new_version ) ? trim( (string) $offer->new_version ) : '';
		$package = isset( $offer->package ) ? trim( (string) $offer->package ) : '';
		return array(
			'source' => 'wordpress_update_offer',
			'resolved_source' => 'wordpress_update_offer',
			'available' => '' !== $package && hash_equals( $authority['version'], $offered_version ),
			'offered_version' => $offered_version,
			'target_version_match' => hash_equals( $authority['version'], $offered_version ),
			'package_download_available' => '' !== $package,
			'package_sha256_verified' => false,
			'package_sha256_verified_at_apply' => true,
			'caller_supplied_location_allowed' => false,
			'remote_request_performed' => false,
		);
	}

	private static function materialize_package( $source, $plugin_file, array $authority ) {
		if ( 'certified_upstream_release' === $source ) {
			$url = isset( $authority['package_url'] ) ? trim( (string) $authority['package_url'] ) : '';
			if ( ! self::certified_upstream_url_allowed( $url, $authority ) ) return new WP_Error( 'mad4b_certified_upstream_release_url_invalid', 'Certified upstream package URL is unavailable or outside the exact certified upstream release authority.' );
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$tmp = download_url( $url, 300 );
			if ( is_wp_error( $tmp ) ) return new WP_Error( 'mad4b_certified_upstream_release_download_failed', 'Exact certified upstream package download failed.' );
			$bytes = is_file( $tmp ) ? (int) filesize( $tmp ) : 0;
			$expected_bytes = isset( $authority['archive_bytes'] ) ? (int) $authority['archive_bytes'] : 0;
			$sha = is_file( $tmp ) ? strtolower( (string) hash_file( 'sha256', $tmp ) ) : '';
			if ( $expected_bytes < 1 || $bytes !== $expected_bytes || '' === $sha || ! hash_equals( $authority['archive_sha256'], $sha ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return new WP_Error( 'mad4b_certified_upstream_release_identity_mismatch', 'Downloaded upstream package does not match the exact certified size and SHA-256.' );
			}
			return array( 'path' => $tmp, 'sha256' => $sha, 'temporary' => true, 'resolved_source' => $source );
		}

		if ( 'certified_local_archive' === $source ) {
			$path = self::local_archive_path( $authority['archive'] );
			if ( '' === $path || ! is_file( $path ) ) return new WP_Error( 'mad4b_certified_local_archive_missing', 'Certified local archive is missing.' );
			$sha = strtolower( (string) hash_file( 'sha256', $path ) );
			if ( ! hash_equals( $authority['archive_sha256'], $sha ) ) return new WP_Error( 'mad4b_certified_archive_hash_mismatch', 'Certified local archive SHA-256 does not match repository authority.' );
			return array( 'path' => $path, 'sha256' => $sha, 'temporary' => false, 'resolved_source' => $source );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( 'certified_repository_archive' === $source ) {
			$url = self::repository_archive_url( $authority );
			if ( is_wp_error( $url ) ) return $url;
			$tmp = download_url( $url, 300 );
			if ( is_wp_error( $tmp ) ) return new WP_Error( 'mad4b_repository_package_download_failed', 'Exact repository-certified package download failed.' );
			$sha = is_file( $tmp ) ? strtolower( (string) hash_file( 'sha256', $tmp ) ) : '';
			if ( '' === $sha || ! hash_equals( $authority['archive_sha256'], $sha ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return new WP_Error( 'mad4b_repository_package_hash_mismatch', 'Repository package does not match the exact certified archive SHA-256.' );
			}
			return array( 'path' => $tmp, 'sha256' => $sha, 'temporary' => true, 'resolved_source' => $source );
		}

		if ( 'wordpress_update_offer' !== $source ) return new WP_Error( 'mad4b_plugin_package_resolved_source_invalid', 'Resolved certified package source is invalid.' );
		$offer = self::update_offer( $plugin_file );
		if ( empty( $offer ) || empty( $offer->package ) || empty( $offer->new_version ) || ! hash_equals( $authority['version'], (string) $offer->new_version ) ) {
			return new WP_Error( 'mad4b_wordpress_update_offer_changed', 'WordPress update offer no longer matches the certified target version.' );
		}
		$tmp = download_url( (string) $offer->package, 300 );
		if ( is_wp_error( $tmp ) ) return new WP_Error( 'mad4b_plugin_package_download_failed', 'Server-resolved WordPress update package download failed.' );
		$sha = is_file( $tmp ) ? strtolower( (string) hash_file( 'sha256', $tmp ) ) : '';
		if ( '' === $sha || ! hash_equals( $authority['archive_sha256'], $sha ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return new WP_Error( 'mad4b_plugin_package_download_hash_mismatch', 'Downloaded update package does not match the exact certified archive SHA-256.' );
		}
		return array( 'path' => $tmp, 'sha256' => $sha, 'temporary' => true, 'resolved_source' => $source );
	}

	private static function repository_source_commit_sha() {
		$path = defined( 'MAD4B_SCP_DIR' ) ? MAD4B_SCP_DIR . 'config/functional-gap-contract-evidence.generated.json' : '';
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) return '';
		$decoded = json_decode( (string) file_get_contents( $path ), true );
		$sha = is_array( $decoded ) && isset( $decoded['source_commit_sha'] ) ? strtolower( trim( (string) $decoded['source_commit_sha'] ) ) : '';
		return 1 === preg_match( '/^[a-f0-9]{40}$/', $sha ) ? $sha : '';
	}

	private static function repository_archive_url( array $authority ) {
		$sha = self::repository_source_commit_sha();
		$path = isset( $authority['repository_artifact_path'] ) ? ltrim( (string) $authority['repository_artifact_path'], '/' ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $sha ) || ! preg_match( '#^wp-content/plugins/[A-Za-z0-9._-]+\.zip$#', $path ) ) {
			return new WP_Error( 'mad4b_repository_package_identity_unavailable', 'Exact build-bound repository package identity is unavailable.' );
		}
		$segments = array_map( 'rawurlencode', explode( '/', $path ) );
		return 'https://raw.githubusercontent.com/mad4bdigital-ai/WordPress/' . $sha . '/' . implode( '/', $segments );
	}

	private static function update_offer( $plugin_file ) {
		$updates = get_site_transient( 'update_plugins' );
		return is_object( $updates ) && isset( $updates->response[ $plugin_file ] ) && is_object( $updates->response[ $plugin_file ] ) ? $updates->response[ $plugin_file ] : null;
	}

	private static function local_archive_path( $archive ) {
		$candidates = array(
			trailingslashit( get_temp_dir() ) . 'mad4b-certified-plugin-packages/' . basename( $archive ),
		);
		$filtered = apply_filters( 'mad4b_scp_certified_plugin_package_paths', $candidates, basename( $archive ) );
		if ( is_array( $filtered ) ) $candidates = $filtered;
		foreach ( $candidates as $candidate ) {
			if ( ! is_string( $candidate ) || '' === trim( $candidate ) ) continue;
			$real = realpath( $candidate );
			if ( false === $real || ! is_file( $real ) || ! is_readable( $real ) || ! self::path_outside_web_roots( $real ) ) continue;
			return $real;
		}
		return '';
	}

	private static function path_outside_web_roots( $path ) {
		$real = realpath( $path );
		if ( false === $real ) return false;
		$check = rtrim( wp_normalize_path( $real ), '/' );
		foreach ( array( ABSPATH, WP_CONTENT_DIR ) as $root ) {
			$resolved = realpath( $root );
			if ( false === $resolved ) continue;
			$resolved = rtrim( wp_normalize_path( $resolved ), '/' );
			if ( $check === $resolved || 0 === strpos( $check, $resolved . '/' ) ) return false;
		}
		return true;
	}

	private static function backup_plugin( $plugin_file ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$source = self::plugin_root( $plugin_file );
		if ( '' === $source || ! file_exists( $source ) ) return new WP_Error( 'mad4b_plugin_package_backup_source_missing', 'Installed plugin directory is unavailable for backup.' );
		$root = MAD4B_SCP_Policy::prepare_backup_root();
		if ( is_wp_error( $root ) ) return $root;
		$backup_id = 'plugin-package-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 8, false, false );
		$destination = trailingslashit( $root ) . $backup_id;
		if ( ! WP_Filesystem() ) return new WP_Error( 'mad4b_plugin_package_filesystem_unavailable', 'WordPress filesystem abstraction is unavailable.' );
		$result = copy_dir( $source, $destination );
		if ( is_wp_error( $result ) ) return $result;
		return array( 'backup_id' => $backup_id, 'backup_path' => $destination, 'created' => true );
	}

	private static function install_package( $path ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$skin = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result = $upgrader->install( $path, array( 'overwrite_package' => true ) );
		if ( is_wp_error( $result ) ) return $result;
		if ( true !== $result ) {
			$errors = method_exists( $skin, 'get_errors' ) ? $skin->get_errors() : null;
			return is_wp_error( $errors ) && $errors->has_errors() ? $errors : new WP_Error( 'mad4b_plugin_package_install_failed', 'WordPress Plugin_Upgrader did not complete the certified package install.' );
		}
		wp_clean_plugins_cache( true );
		return true;
	}

	private static function verify_disk_readback( array $authority ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_clean_plugins_cache( true );
		$plugins = get_plugins();
		$file = $authority['plugin_file'];
		if ( ! isset( $plugins[ $file ] ) ) return new WP_Error( 'mad4b_plugin_package_readback_plugin_missing', 'Plugin main file is missing after install/replace.' );
		$version = isset( $plugins[ $file ]['Version'] ) ? trim( (string) $plugins[ $file ]['Version'] ) : '';
		if ( ! hash_equals( $authority['version'], $version ) ) return new WP_Error( 'mad4b_plugin_package_readback_version_mismatch', 'Installed plugin version does not match certified target.', array( 'installed_version' => $version, 'target_version' => $authority['version'] ) );
		$root = self::plugin_root( $file );
		$mismatched = array();
		foreach ( $authority['critical_files'] as $relative => $expected ) {
			$relative = ltrim( wp_normalize_path( (string) $relative ), '/' );
			if ( '' === $relative || false !== strpos( $relative, '..' ) ) { $mismatched[ $relative ] = 'invalid_relative_path'; continue; }
			$path = trailingslashit( $root ) . $relative;
			$actual = is_file( $path ) && is_readable( $path ) ? strtolower( (string) hash_file( 'sha256', $path ) ) : '';
			if ( '' === $actual || ! hash_equals( strtolower( (string) $expected ), $actual ) ) $mismatched[ $relative ] = $actual;
		}
		if ( ! empty( $mismatched ) ) return new WP_Error( 'mad4b_plugin_package_readback_integrity_mismatch', 'Installed plugin critical files do not match certified authority.', array( 'mismatched' => $mismatched ) );
		return array( 'plugin_file' => $file, 'version' => $version, 'critical_files_verified' => count( $authority['critical_files'] ) );
	}

	private static function disk_state( $plugin_file ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		if ( ! isset( $plugins[ $plugin_file ] ) ) return new WP_Error( 'mad4b_plugin_package_plugin_not_installed', 'Plugin is not currently installed.' );
		$activation = class_exists( 'MAD4B_SCP_Plugin_Activation_State' ) ? MAD4B_SCP_Plugin_Activation_State::snapshot( $plugin_file ) : new WP_Error( 'mad4b_plugin_activation_state_unavailable', 'Shared plugin activation-state service is unavailable.' );
		if ( is_wp_error( $activation ) ) return $activation;
		return array(
			'plugin_file' => $plugin_file,
			'version' => isset( $plugins[ $plugin_file ]['Version'] ) ? (string) $plugins[ $plugin_file ]['Version'] : '',
			'active' => ! empty( $activation['effective_active'] ),
			'site_active' => ! empty( $activation['site_active'] ),
			'network_active' => ! empty( $activation['network_active'] ),
		);
	}

	private static function restore_activation_state( $plugin_file, array $before ) {
		if ( ! class_exists( 'MAD4B_SCP_Plugin_Activation_State' ) ) return new WP_Error( 'mad4b_plugin_activation_state_unavailable', 'Shared plugin activation-state service is unavailable.' );
		$desired = array(
			'site_active' => ! empty( $before['site_active'] ),
			'network_active' => ! empty( $before['network_active'] ),
		);
		// Backward compatibility for pre-rc.82 snapshots that carried only
		// effective active + network_active.
		if ( ! array_key_exists( 'site_active', $before ) ) {
			$desired['site_active'] = ! empty( $before['active'] ) && empty( $before['network_active'] );
		}
		$result = MAD4B_SCP_Plugin_Activation_State::restore( $plugin_file, $desired );
		return is_wp_error( $result ) ? $result : true;
	}

	private static function rollback( $plugin_file, array $backup, $before ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( ! WP_Filesystem() ) return new WP_Error( 'mad4b_plugin_package_rollback_filesystem_unavailable', 'WordPress filesystem abstraction is unavailable for rollback.' );
		global $wp_filesystem;
		$root = self::plugin_root( $plugin_file );
		if ( is_plugin_active( $plugin_file ) ) deactivate_plugins( $plugin_file, true, is_multisite() && is_plugin_active_for_network( $plugin_file ) );
		if ( '' !== $root && file_exists( $root ) ) $wp_filesystem->delete( $root, true );
		if ( ! empty( $backup['created'] ) && ! empty( $backup['backup_path'] ) && is_dir( $backup['backup_path'] ) ) {
			$restored = copy_dir( $backup['backup_path'], $root );
			if ( is_wp_error( $restored ) ) return $restored;
			wp_clean_plugins_cache( true );
			if ( is_array( $before ) ) {
				$activation = self::restore_activation_state( $plugin_file, $before );
				if ( is_wp_error( $activation ) ) return $activation;
			}
		}
		return true;
	}

	private static function plugin_root( $plugin_file ) {
		$plugin_file = ltrim( wp_normalize_path( (string) $plugin_file ), '/' );
		if ( '' === $plugin_file || false !== strpos( $plugin_file, '..' ) ) return '';
		$dir = dirname( $plugin_file );
		if ( '.' === $dir || '' === $dir ) return wp_normalize_path( WP_PLUGIN_DIR . '/' . $plugin_file );
		return wp_normalize_path( WP_PLUGIN_DIR . '/' . $dir );
	}

	private static function protected_plugin( $plugin_file ) {
		$self = plugin_basename( MAD4B_SCP_FILE );
		if ( $plugin_file === $self ) return true;
		if ( 0 === strpos( strtolower( $plugin_file ), 'mcp-adapter/' ) ) {
			return ! ( class_exists( 'MAD4B_SCP_Runtime_Release_Set', false )
				&& MAD4B_SCP_Runtime_Release_Set::component_apply_in_progress( 'mcp_adapter' ) );
		}
		return MAD4B_SCP_Policy::plugin_lifecycle_protected( $plugin_file );
	}

	private static function cleanup_package( array $package ) {
		if ( ! empty( $package['temporary'] ) && ! empty( $package['path'] ) && is_file( $package['path'] ) ) @unlink( $package['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	private static function plan_schema() {
		return array(
			'type' => 'object',
			'properties' => array(
				'provider_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
				'component' => array( 'type' => 'string', 'maxLength' => 80, 'default' => '' ),
				'source' => array( 'type' => 'string', 'enum' => array( 'auto_certified', 'certified_upstream_release', 'wordpress_update_offer', 'certified_repository_archive', 'certified_local_archive', 'wordpress_org' ), 'default' => 'auto_certified' ),
				'reason' => array( 'type' => 'string', 'minLength' => 3, 'maxLength' => 500 ),
                'activate_after_install' => array( 'type' => 'boolean', 'default' => false ),
			),
			'required' => array( 'provider_id', 'reason' ),
			'additionalProperties' => false,
		);
	}

	private static function apply_schema() {
		$schema = self::plan_schema();
		$schema['properties']['expected_plan_sha256'] = array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64 );
		$schema['required'][] = 'expected_plan_sha256';
		return $schema;
	}

	private static function digest( $value ) {
		$encoded = wp_json_encode( self::canonicalize( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $encoded ) ? hash( 'sha256', $encoded ) : '';
	}

	private static function canonicalize( $value ) {
		if ( ! is_array( $value ) ) return $value;
		$is_list = empty( $value ) || array_keys( $value ) === range( 0, count( $value ) - 1 );
		if ( ! $is_list ) ksort( $value, SORT_STRING );
		foreach ( $value as $key => $item ) $value[ $key ] = self::canonicalize( $item );
		return $value;
	}
}
