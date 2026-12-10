<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Local administrator authoring workspace for repeatable Skill workflows.
 * No MCP write tool is added here. File mutation is available only when the
 * explicit Skill editor gate is enabled for the current environment.
 */
final class MAD4B_SCP_Skills_Admin_UI {
	const PAGE_SLUG = 'mad4b-control-plane-skills';
	const OPERATIONS_PAGE_SLUG = 'mad4b-skills-operations';
	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'admin_init', array( __CLASS__, 'intercept_export' ), 1 );
		MAD4B_SCP_Admin_Route_Registry::schedule_submenu( array( __CLASS__, 'register_menu' ), 30 );
	}

	public static function register_menu() {
		// Separate company-scoped read workspace; NEVER loosen the administrator
		// Skill editor, export, POST or script gate below.
		add_menu_page(
			__( 'MAD4B Operations & Skills', 'mad4b-site-control-plane' ),
			__( 'MAD4B Operations', 'mad4b-site-control-plane' ),
			'mad4b_manage_company_operations',
			self::OPERATIONS_PAGE_SLUG,
			array( __CLASS__, 'render_operations_page' ),
			'dashicons-clipboard',
			81
		);
		add_submenu_page(
			MAD4B_SCP_Admin_UI::PAGE_SLUG,
			__( 'MAD4B Skills', 'mad4b-site-control-plane' ),
			__( 'Skills', 'mad4b-site-control-plane' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Compare canonical logical identities with company installed Skills.
	 * This is non-authorizing advisory evidence; optional company packs are not
	 * forced onto every tenant and a missing package is not a write grant.
	 */
    private static function coverage_identity($row) {
        if (!is_array($row)) return null;
        foreach (array('level','target','name') as $field) {
            if (!is_string($row[$field]??null) || !preg_match('/^[a-z0-9_-]+$/D',$row[$field])) return null;
        }
        if (!in_array($row['level'],MAD4B_SCP_Skill_Registry::levels(),true)
            || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$row['name'])) return null;
        return $row['level'].':'.$row['target'].':'.$row['name'];
    }

    public static function coverage_plan( array $skills, array $manifest, $cruise_applicable = false ) {
        $catalog=array();$duplicates=array();$invalid_catalog=0;
        foreach ($skills as $row) {
            $key=self::coverage_identity($row);
            if ($key===null || !is_bool($row['enabled']??null)) {++$invalid_catalog;continue;}
            if (array_key_exists($key,$catalog)) $duplicates[$key]=true;
            $catalog[$key]=$row['enabled'];
        }
        $required=array();$optional=array();$present=0;$seen=array();
        $manifest_duplicates=array();$invalid_manifest=0;
        foreach ($manifest as $item) {
            $key=self::coverage_identity($item);
            if ($key===null || (array_key_exists('enabled',$item)&&!is_bool($item['enabled']))) {
                ++$invalid_manifest;continue;
            }
            if (isset($seen[$key])) {$manifest_duplicates[$key]=true;continue;}
            $seen[$key]=true;
            // Match the original seed default: omitted enabled means true.
            $needed=($item['enabled']??true) && (strpos($item['name'],'nile-')!==0 || $cruise_applicable);
            if (!isset($duplicates[$key]) && !empty($catalog[$key])) {++$present;continue;}
            if ($needed) $required[]=$key;else $optional[]=$key;
        }
        $complete=!empty($manifest)&&!$invalid_manifest&&!$invalid_catalog&&!$manifest_duplicates&&!$duplicates;
        return array(
            'contract'=>'mad4b.skill-company-coverage-plan.v1',
            'read_only'=>true,'execution_allowed'=>false,
            'manifest_rows'=>count($manifest),'available_rows'=>$present,
            'missing_required'=>$required,'missing_optional'=>$optional,
            'cruise_applicable'=>(bool)$cruise_applicable,
            'coverage_observation_complete'=>$complete,
            'coverage_state'=>!$complete?'INVENTORY_REVIEW_REQUIRED':($required?'REQUIRED_SKILLS_MISSING':'REQUIRED_LOGICAL_IDS_OBSERVED'),
            'duplicate_catalog_ids'=>array_keys($duplicates),
            'duplicate_manifest_ids'=>array_keys($manifest_duplicates),
            'invalid_catalog_rows'=>$invalid_catalog,'invalid_manifest_rows'=>$invalid_manifest,
            'content_digest_parity_verified'=>false,
            'next_action'=>!$complete?'inspect_original_manifest_and_catalog':($required?'inspect_exact_seed_pack_before_governed_reconcile':'none'),
        );
    }

	/** Company-scoped, read-only operational view: never a replacement for a grant. */
	public static function operations_snapshot( $offset = 0, $limit = 50 ) {
		if ( true !== current_user_can( 'mad4b_manage_company_operations' ) ) {
			return new WP_Error( 'mad4b_master_skills_view_denied', 'Company operations permission required.', array( 'status' => 403 ) );
		}
		if (!MAD4B_SCP_Skill_Registry::catalog_enabled()) return new WP_Error('mad4b_skill_catalog_unavailable','Exact enrolled Skill catalog required.',array('status'=>403));
		$offset=max(0,(int)$offset);$limit=max(1,min(100,(int)$limit));
		$skills = MAD4B_SCP_Skill_Registry::list_skills();
		$status = MAD4B_SCP_Skill_Registry::status();
		$live = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' )
			? MAD4B_SCP_Skill_Runtime_Certification::current_status() : array();
		$persisted = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' )
			? MAD4B_SCP_Skill_Runtime_Certification::persisted_status() : array();
		// current_status may return historical evidence during reentrant
		// observation. Only fresh live inspection can describe current readiness.
		$checks = 'read_only_live_inspection' === ( $live['persistence'] ?? null )
			&& isset( $live['checks'] ) && is_array( $live['checks'] ) ? $live['checks'] : array();
		$dimensions = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' )
			&& method_exists( 'MAD4B_SCP_Skill_Runtime_Certification', 'capability_readiness' )
			? MAD4B_SCP_Skill_Runtime_Certification::capability_readiness( $checks ) : array();
		$profile = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
		$manifest = array();
		if ( defined( 'MAD4B_SCP_DIR' ) ) {
			$path = MAD4B_SCP_DIR . 'config/skill-seed-manifest.json';
			if ( is_file( $path ) && ! is_link( $path ) && is_readable( $path ) ) {
				$data = json_decode( (string) file_get_contents( $path ), true );
				if ( is_array( $data ) && 'mad4b.skill-seed-manifest.v1' === ( $data['contract'] ?? '' )
					&& is_array( $data['skills'] ?? null )
                    && class_exists('MAD4B_SCP_Skill_Seeder',false)
                    && ($data['seed_version']??null)===MAD4B_SCP_Skill_Seeder::SEED_VERSION ) $manifest = $data['skills'];
			}
		}
		$coverage = self::coverage_plan( $skills, $manifest,
			function_exists( 'post_type_exists' ) && post_type_exists( 'properties' ) );
		$role = get_role( 'master_admin' );
		$role_caps = $role && isset( $role->capabilities ) ? (array) $role->capabilities : array();
		$metadata = array();
		foreach ( array_slice( $skills, $offset, $limit ) as $item ) {
			if ( ! is_array( $item ) ) continue;
			$metadata[] = array(
				'name' => (string) ( $item['name'] ?? '' ),
				'level' => (string) ( $item['level'] ?? '' ),
				'target' => (string) ( $item['target'] ?? '' ),
				'enabled' => ! empty( $item['enabled'] ),
			);
		}
		return array(
			'contract' => 'mad4b.master-admin-skill-operations.v1',
			'read_only' => true,
			'authority_effect' => 'none',
			'company_origin' => home_url( '/' ),
			'profile_skills_enabled' => ! empty( $profile['skills_enabled'] ),
			'catalog_count' => count( $skills ),
			'catalog_enabled_count' => count( array_filter( $skills, static function( $s ) { return ! empty( $s['enabled'] ); } ) ),
			'catalog_enabled' => ! empty( $status['catalog_enabled'] ),
			'coverage' => $coverage,
			'capability_readiness' => $dimensions,
			'local_operations_ready' => ! empty( $dimensions['local_operations_ready'] )
				&& ! empty( $role_caps['mad4b_manage_company_operations'] ),
			'app_binding_optional_for_local_operations' => true,
			'live_blockers' => array_values( (array) ( $live['blockers'] ?? array() ) ),
			'historical_certificate_ready' => ! empty( $persisted['ready'] ),
			'historical_certificate_build_current' => ! empty( $persisted['build_identity_current'] ),
			'role_audit' => array(
				'master_admin_role_exists' => (bool) $role,
				'company_operations_capability' => ! empty( $role_caps['mad4b_manage_company_operations'] ),
				'sensitive_manage_options' => ! empty( $role_caps['manage_options'] ),
				'sensitive_manage_woocommerce' => ! empty( $role_caps['manage_woocommerce'] ),
				'role_review_required' => ! empty( $role_caps['manage_options'] ) || ! empty( $role_caps['manage_woocommerce'] ),
			),
			'skills' => $metadata,
			'truncated' => $offset+count($metadata)<count($skills),
            'offset'=>$offset,'limit'=>$limit,'next_offset'=>$offset+count($metadata)<count($skills)?$offset+count($metadata):null,
		);
	}

	/** Exact-code explanation, never a self-grant or automatic repair. */
	public static function explain_operations_blocker( $code ) {
		$hints = array(
			'profile_app_mapping_mismatch' => 'Optional: register a verified company ChatGPT App only if external MCP projection is needed. Local Skills and Master Admin operations work independently.',
			'site_profile_skills_disabled' => 'Check current Site Profile state before touching feature flags; historical certificates can be stale.',
			'skill_editor_disabled' => 'Production Skill authoring is disabled by policy, not necessarily the read catalog.',
			'seed_pack_ready' => 'Review exact canonical Skill seed digests before authorized reconciliation.',
			'provider_reconciliation_ready' => 'Review currently installed provider Skills and active provider capabilities.',
			'read_abilities_registered' => 'Verify authenticated WordPress Abilities registration and original MCP read bridge.',
			'storage_writable' => 'Check tenant-owned Skill storage and audit readiness without bypassing protections.',
		);
		return isset( $hints[ $code ] ) ? $hints[ $code ] :
			'Inspect the exact native owner, runtime evidence and required approval before planning a repair.';
	}

	public static function render_operations_page() {
		if ( true !== current_user_can( 'mad4b_manage_company_operations' ) ) {
			wp_die( esc_html__( 'Company operations permission required.', 'mad4b-site-control-plane' ), '', array( 'response' => 403 ) );
		}
		$offset=MAD4B_SCP_Admin_Experience::query_string('skill_offset');
		$view = self::operations_snapshot(ctype_digit($offset)?(int)$offset:0);
		if ( is_wp_error( $view ) ) wp_die( esc_html( $view->get_error_message() ), '', array( 'response' => 403 ) );
		$d = $view['capability_readiness'];
		echo '<div class="wrap"><h1>' . esc_html__( 'MAD4B Operations & Skills', 'mad4b-site-control-plane' ) . '</h1>';
		echo '<p>' . esc_html__( 'Company-local read-only operating center. This page never activates Skills, grants permissions, changes site settings or executes remote plans.', 'mad4b-site-control-plane' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Company:', 'mad4b-site-control-plane' ) . '</strong> ' . esc_html( $view['company_origin'] ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>Operating dimension</th><th>Live state</th></tr></thead><tbody>';
		$rows = array(
			'Local Skills & Master Admin operations' => ! empty( $view['local_operations_ready'] ) ? 'Ready (local catalog; no external App required)' : 'Needs catalog or role repair',
			'Company Skill catalog' => ! empty( $d['catalog_read_ready'] ) ? 'Ready to read' : 'Needs repair',
			'External ChatGPT App (optional)' => ! empty( $d['external_app_projection_ready'] ) ? 'Connected' : 'External projection not qualified',
			'Skill authoring' => ! empty( $d['authoring_ready'] ) ? 'Enabled' : 'Disabled by environment policy',
			'Catalog size (enabled / total)' => $view['catalog_enabled_count'] . ' / ' . $view['catalog_count'],
			'Historical full-stack certificate' => $view['historical_certificate_ready'] ? 'Previously ready (not live evidence)' : 'Incomplete for external integration; not local read access',
			'Skill execution authority' => 'None conferred by Skills',
		);
		foreach ( $rows as $name => $value ) {
			echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$coverage = $view['coverage'];
        if (empty($coverage['coverage_observation_complete'])) {
            echo '<div class="notice notice-warning inline"><p>'.esc_html__(
                'Skill coverage is incomplete or ambiguous. Inspect the original seed manifest and installed catalog; no parity or execution readiness is inferred.',
                'mad4b-site-control-plane').'</p></div>';
        }

		if ( ! empty( $coverage['missing_required'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' .
				esc_html( sprintf( '%d company-relevant managed Skills require source-pack review; no files were copied or enabled.', count( $coverage['missing_required'] ) ) ) .
				'</p><ul>';
			foreach ( array_slice( $coverage['missing_required'], 0, 20 ) as $key ) {
				echo '<li><code>' . esc_html( $key ) . '</code></li>';
			}
			echo '</ul></div>';
		}
		// This section contains only local-operation requirements. Do not
		// classify optional external App binding or Production editor policy
		// as errors for a company that needs read-only managed Skills.
		$issues = (array)( $d['catalog_blockers'] ?? array() );
		if ( ! empty( $view['app_binding_optional_for_local_operations'] )
			&& empty( $d['external_app_projection_ready'] ) ) {
			echo '<div class="notice notice-info inline"><p>' .
				esc_html__( 'External ChatGPT App connection is optional and currently deferred. Local managed Skills, task matching and planning are independent. MCP App projection is unavailable until verified company binding.', 'mad4b-site-control-plane' ) .
				'</p></div>';
		}
		if ( ! empty( $d['editor_disabled_by_policy'] ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Skill editing is deliberately disabled; this does not by itself block catalog reading.', 'mad4b-site-control-plane' ) . '</p></div>';
		}
		if ( $issues ) {
			echo '<h2>' . esc_html__( 'Required checks', 'mad4b-site-control-plane' ) . '</h2><ul>';
			foreach ( array_unique( $issues ) as $issue ) {
				echo '<li><code>' . esc_html( (string) $issue ) . '</code> — ' .
					esc_html( self::explain_operations_blocker( (string)$issue ) ) . '</li>';
			}
			echo '</ul>';
		}
		if ( $view['role_audit']['role_review_required'] ) {
			echo '<div class="notice notice-warning inline"><p>' .
				esc_html__( 'Master Admin has a sensitive stored WordPress capability. Review the role source and approved migration before changing it. No role was modified.', 'mad4b-site-control-plane' ) .
				'</p></div>';
		}
		echo '<h2>' . esc_html__( 'Company operations', 'mad4b-site-control-plane' ) . '</h2><p>';
		$links = array(
			array( 'mad4b_work_company_tasks', 'fluent-boards', 'Team tasks' ),
			array( 'edit_shop_orders', 'edit.php?post_type=shop_order', 'Orders' ),
			array( 'edit_products', 'edit.php?post_type=product', 'Catalog' ),
			array( 'fluentform_forms_manager', 'admin.php?page=fluent_forms', 'Inquiry forms' ),
			array( 'manage_options', 'admin.php?page=' . self::PAGE_SLUG, 'Skill authoring (administrator only)' ),
		);
		foreach ( $links as $link ) {
			if ( current_user_can( $link[0] ) ) {
				echo '<a class="button" style="margin-right:6px" href="' .
					esc_url( admin_url( $link[1] ) ) . '">' . esc_html( $link[2] ) . '</a> ';
			}
		}
		echo '</p><h2>' . esc_html__( 'Managed Skill catalog', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>Skill</th><th>Level</th><th>Target</th><th>Enabled</th></tr></thead><tbody>';
		foreach ( $view['skills'] as $skill ) {
			echo '<tr><td>' . esc_html( $skill['name'] ) . '</td><td>' .
				esc_html( $skill['level'] ) . '</td><td>' . esc_html( $skill['target'] ) .
				'</td><td>' . ( $skill['enabled'] ? 'Yes' : 'No' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ($view['offset']>0) echo '<a class="button" href="'.esc_url(add_query_arg(array('page'=>self::OPERATIONS_PAGE_SLUG,'skill_offset'=>max(0,$view['offset']-$view['limit'])),admin_url('admin.php'))).'">Previous</a> ';
        if ($view['next_offset']!==null) echo '<a class="button" href="'.esc_url(add_query_arg(array('page'=>self::OPERATIONS_PAGE_SLUG,'skill_offset'=>$view['next_offset']),admin_url('admin.php'))).'">Next</a>';
		echo '</div>';
	}

	/**
	 * Stream exports before wp-admin emits page headers. Failures redirect back
	 * with a bounded error code so the administrator never gets a silent no-op.
	 */
	public static function intercept_export() {
		if ( ! is_admin() || true !== current_user_can( 'manage_options' ) ) return;
		if ( empty( $_POST['mad4b_skill_action'] ) || 'export' !== sanitize_key( MAD4B_SCP_Admin_Experience::request_string( $_POST, 'mad4b_skill_action' ) ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
		$page = isset( $_GET['page'] ) ? sanitize_key( MAD4B_SCP_Admin_Experience::query_string( 'page' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		if ( self::PAGE_SLUG !== $page ) return;

		check_admin_referer( 'mad4b_skill_export', 'mad4b_skill_export_nonce' );
		$export = MAD4B_SCP_Skill_Exporter::build_temp_zip();
		if ( is_wp_error( $export ) ) {
			self::redirect_export_error( $export->get_error_code() );
		}

		$path = isset( $export['path'] ) ? (string) $export['path'] : '';
		$filename = isset( $export['filename'] ) ? (string) $export['filename'] : 'mad4b-wordpress-skills.zip';
		if ( '' === $path || ! is_file( $path ) ) self::redirect_export_error( 'mad4b_skill_export_file_missing' );
		if ( headers_sent() ) { @unlink( $path ); self::redirect_export_error( 'mad4b_skill_export_headers_sent' ); }

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', basename( $filename ) ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		if ( ! empty( $export['sha256'] ) ) header( 'X-MAD4B-SHA256: ' . (string) $export['sha256'] );
		if ( ! empty( $export['identity_token'] ) ) header( 'X-MAD4B-Snapshot-Identity: ' . (string) $export['identity_token'] );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		@unlink( $path );
		exit;
	}

	private static function redirect_export_error( $code ) {
		$url = add_query_arg(
			array(
				'page' => self::PAGE_SLUG,
				'mad4b_skill_notice' => 'export_error',
				'mad4b_skill_error' => sanitize_key( (string) $code ),
				'mad4b_notice_receipt' => MAD4B_SCP_Admin_Experience::notice_receipt(
					self::PAGE_SLUG, 'skill.export_error.' . sanitize_key( (string) $code )
				),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

    /** Separate local authoring from centrally managed catalog certification. */
    public static function workspace_readiness( array $status, array $certificate ) {
        $local = ! empty( $status['editor_enabled'] );
        $catalog = ! empty( $status['catalog_enabled'] );
        return array(
            'local_authoring' => ! $local ? 'disabled' : ( ! empty( $status['storage_writable'] ) ? 'ready' : 'storage_unavailable' ),
            'managed_catalog' => ! $catalog ? 'not_enabled' : ( ! empty( $certificate['ready'] ) && ! empty( $certificate['build_identity_current'] ) ? 'verified' : 'verification_required' ),
            'authorizing' => false,
        );
    }

	public static function render_page() {
		if ( true !== current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to manage MAD4B Skills.', 'mad4b-site-control-plane' ) );

		$message = null;
		if ( isset( $_POST['mad4b_skill_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handler.
			$action = sanitize_key( MAD4B_SCP_Admin_Experience::request_string( $_POST, 'mad4b_skill_action' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( 'save' === $action ) $message = self::handle_save();
			if ( 'save_resource' === $action ) $message = self::handle_save_resource();
			if ( 'reconcile_managed' === $action ) $message = self::handle_reconcile_managed();
            // Configuration only: the existing provider owns nonce and admin checks.
            if ( class_exists( 'SCP_External_Skill_Sources', false ) ) {
                if ( 'source_add' === $action ) $message = SCP_External_Skill_Sources::handle_admin( 'add', $_POST );
                if ( 'source_remove' === $action ) $message = SCP_External_Skill_Sources::handle_admin( 'remove', $_POST );
            }
		}

		$status = MAD4B_SCP_Skill_Registry::status();
		$skills = MAD4B_SCP_Skill_Registry::list_skills();
		$selected = self::selected_skill();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'MAD4B Skills', 'mad4b-site-control-plane' ) . '</h1>';
		echo '<p>' . esc_html__( 'Create repeatable WordPress workflows as real SKILL.md files. Runtime authoring is stored under wp-content/mad4b-skills and grouped by site, connection, provider, adapter, or workflow ownership.', 'mad4b-site-control-plane' ) . '</p>';
		self::render_query_notice();
		if ( is_wp_error( $message ) ) echo '<div class="notice notice-error"><p>' . esc_html( $message->get_error_message() ) . '</p></div>';
		elseif ( is_string( $message ) && '' !== $message ) echo '<div class="notice notice-success"><p>' . esc_html( $message ) . '</p></div>';

		self::render_status( $status );
		$certificate = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification', false )
			? MAD4B_SCP_Skill_Runtime_Certification::persisted_status() : array();
        $workspace = self::workspace_readiness( $status, $certificate );
        if ( 'not_enabled' === $workspace['managed_catalog'] ) {
            echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Managed company Skills are not enabled. Local authoring follows the local editor and storage settings independently.', 'mad4b-site-control-plane' ) . '</p></div>';
        }
        if ( 'verification_required' === $workspace['managed_catalog'] ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Managed Skills need verification', 'mad4b-site-control-plane' ) . '</strong> — ';
			echo esc_html__( 'A current certificate is missing or stale. Use the managed reconciliation step below, then inspect the renewed certificate; this page does not grant new Write authority.', 'mad4b-site-control-plane' );
			echo '</p></div>';
		}
		if ( empty( $status['editor_enabled'] ) && ! empty( $status['catalog_enabled'] ) ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Managed Skills catalog is active', 'mad4b-site-control-plane' ) . '</strong> — ';
			echo esc_html__( 'Canonical Skills are provisioned and discoverable automatically for this enrolled company. Skill authoring and scripts remain separately permissioned.', 'mad4b-site-control-plane' );
			echo '</p></div>';
		} elseif ( empty( $status['editor_enabled'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Local Skill authoring is disabled by the editor policy. Company enrollment and catalog readiness are separate settings.', 'mad4b-site-control-plane' ) . '</p></div>';
		}
		if ( isset( $status['storage_writable'] ) && false === $status['storage_writable'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Managed Skills storage is not writable. Review the owned filesystem directory and host permissions; do not bypass the governed Skill registry.', 'mad4b-site-control-plane' ) . '</p></div>';
		}
		if ( ! empty( $status['catalog_enabled'] ) ) self::render_reconcile_managed( $status );
		self::render_snapshot_note();
		self::render_skill_table( $skills );
		self::render_editor( $status, $selected );
		self::render_resource_editor( $status, $selected );
		self::render_export( $status );
		if ( class_exists( 'SCP_External_Skill_Sources', false ) ) SCP_External_Skill_Sources::render_admin();
		echo '</div>';
	}

	private static function render_query_notice() {
		if ( empty( $_GET['mad4b_skill_notice'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice.
		$notice = sanitize_key( MAD4B_SCP_Admin_Experience::query_string( 'mad4b_skill_notice' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'export_error' !== $notice ) return;
		$code = isset( $_GET['mad4b_skill_error'] ) ? sanitize_key( MAD4B_SCP_Admin_Experience::query_string( 'mad4b_skill_error' ) ) : 'unknown'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! MAD4B_SCP_Admin_Experience::notice_verified( self::PAGE_SLUG, 'skill.export_error.' . $code ) ) return;
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sprintf( __( 'Portable Plugin export failed. Error: %s', 'mad4b-site-control-plane' ), $code ) ) . '</p></div>';
	}

	private static function render_status( array $status ) {
		$identity = class_exists( 'MAD4B_SCP_Skill_Snapshot_Identity' ) ? MAD4B_SCP_Skill_Snapshot_Identity::build() : array();
		$cert = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' )
			? MAD4B_SCP_Skill_Runtime_Certification::persisted_status()
			: array();

		echo '<h2>' . esc_html__( 'Skill registry', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:1000px"><tbody>';
		self::row( 'Company Skill catalog auto-enabled', ! empty( $status['catalog_enabled'] ) ? 'yes' : 'no' );
		self::row( 'Editor enabled', ! empty( $status['editor_enabled'] ) ? 'yes' : 'no' );
		self::row( 'Scripts editor enabled', ! empty( $status['scripts_editor_enabled'] ) ? 'yes' : 'no' );
		self::row( 'Storage initialized', ! empty( $status['storage_initialized'] ) ? 'yes' : 'no' );
		self::row( 'Storage writable', ! empty( $status['storage_writable'] ) ? 'yes' : 'no' );
		self::row( 'Registered runtime skills', isset( $status['skill_count'] ) ? (string) $status['skill_count'] : '0' );
		self::row( 'OpenAI App mapping configured', ! empty( $status['portable_app_id_configured'] ) ? 'yes' : 'no' );
		if ( ! empty( $status['portable_app_id'] ) ) self::row( 'OpenAI App ID', $status['portable_app_id'] );
		$workspace = self::workspace_readiness( $status, $cert );
		self::row( 'Local Skill authoring readiness', $workspace['local_authoring'] );
		self::row( 'Managed catalog certification', $workspace['managed_catalog'] );
		self::row( 'Runtime certification', isset( $cert['state'] ) ? (string) $cert['state'] : 'unavailable' );
		if ( ! empty( $identity['identity_token'] ) ) self::row( 'Snapshot identity', $identity['identity_token'] );
		echo '</tbody></table>';

		if ( empty( $status['editor_enabled'] ) && empty( $status['catalog_enabled'] ) ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Authoring is fail-closed.', 'mad4b-site-control-plane' ) . '</strong> ';
			echo esc_html__( 'On an explicitly enrolled non-production Site Profile the Control Plane enables the Skill editor automatically unless an explicit MAD4B_SKILLS_EDITOR_ENABLED=false kill-switch is present. Production is never enabled by installation and requires both explicit editor gates. These switches do not enable MCP mutation.', 'mad4b-site-control-plane' );
			echo '</p></div>';
		}
	}

	private static function render_snapshot_note() {
		echo '<div class="notice notice-info inline"><p>';
		echo esc_html__( 'The WordPress registry is dynamic, but installed ChatGPT/Codex Plugin skills are versioned snapshots. After changing a Skill, export a new portable package or redeploy the MCP skill source and run Scan Tools again. Compare the exported MAD4B-SNAPSHOT-ID.txt token with the Snapshot identity shown above.', 'mad4b-site-control-plane' );
		echo '</p></div>';
	}

	private static function render_skill_table( array $skills ) {
		echo '<h2>' . esc_html__( 'Skills', 'mad4b-site-control-plane' ) . '</h2>';
		if ( empty( $skills ) ) { echo '<p>' . esc_html__( 'No runtime-authored skills exist yet.', 'mad4b-site-control-plane' ) . '</p>'; return; }
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Level</th><th>Target</th><th>Enabled</th><th>Resources</th><th>SHA-256</th><th>Action</th></tr></thead><tbody>';
		foreach ( $skills as $skill ) {
			$url = add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'level' => $skill['level'],
					'target' => $skill['target'],
					'skill' => $skill['name'],
				),
				admin_url( 'admin.php' )
			);
			echo '<tr><td><strong><code>' . esc_html( $skill['name'] ) . '</code></strong><br>' . esc_html( $skill['description'] ) . '</td>';
			echo '<td>' . esc_html( $skill['level'] ) . '</td><td><code>' . esc_html( $skill['target'] ) . '</code></td>';
			echo '<td>' . esc_html( ! empty( $skill['enabled'] ) ? 'yes' : 'no' ) . '</td>';
			echo '<td>' . esc_html( isset( $skill['resources'] ) && is_array( $skill['resources'] ) ? (string) count( $skill['resources'] ) : '0' ) . '</td>';
			echo '<td><code>' . esc_html( substr( (string) $skill['sha256'], 0, 16 ) ) . '…</code></td>';
			echo '<td><a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Open', 'mad4b-site-control-plane' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function selected_skill() {
		if ( empty( $_GET['skill'] ) || empty( $_GET['level'] ) ) return null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only selection.
		$level = sanitize_key( MAD4B_SCP_Admin_Experience::query_string( 'level' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$target = isset( $_GET['target'] ) ? sanitize_text_field( MAD4B_SCP_Admin_Experience::query_string( 'target' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$name = sanitize_key( MAD4B_SCP_Admin_Experience::query_string( 'skill' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skill = MAD4B_SCP_Skill_Registry::get_skill( $level, $target, $name );
		return is_wp_error( $skill ) ? null : $skill;
	}

	private static function render_editor( array $status, $selected ) {
		$editing = is_array( $selected );
		$level = $editing ? $selected['level'] : 'site';
		$target = $editing ? $selected['target'] : '';
		$name = $editing ? $selected['name'] : '';
		$description = $editing ? $selected['description'] : '';
		$body = '';
		if ( $editing && isset( $selected['content'] ) ) {
			$body = preg_replace( '/\A---\R.*?\R---\R/s', '', (string) $selected['content'], 1 );
			$body = trim( (string) $body );
		}
		$enabled = ! $editing || ! empty( $selected['enabled'] );
		$context_policy = $editing && isset( $selected['context_policy'] ) && is_array( $selected['context_policy'] )
			? $selected['context_policy']
			: ( class_exists( 'MAD4B_SCP_Context_Preflight' ) ? MAD4B_SCP_Context_Preflight::default_policy() : array( 'preset' => 'none' ) );
		$context_preset = isset( $context_policy['preset'] ) ? (string) $context_policy['preset'] : 'none';
		$context_required_sets = isset( $context_policy['required_context_sets'] ) && is_array( $context_policy['required_context_sets'] ) ? $context_policy['required_context_sets'] : array();
		$context_optional_sets = isset( $context_policy['optional_context_sets'] ) && is_array( $context_policy['optional_context_sets'] ) ? $context_policy['optional_context_sets'] : array();
		$allowed_mutations = isset( $context_policy['allowed_mutation_abilities'] ) && is_array( $context_policy['allowed_mutation_abilities'] ) ? $context_policy['allowed_mutation_abilities'] : array();

		echo '<h2>' . esc_html( $editing ? __( 'Edit Skill', 'mad4b-site-control-plane' ) : __( 'Create Skill', 'mad4b-site-control-plane' ) ) . '</h2>';
		echo '<form method="post" style="max-width:1000px">';
		wp_nonce_field( 'mad4b_skill_save', 'mad4b_skill_nonce' );
		echo '<input type="hidden" name="mad4b_skill_action" value="save">';
		echo '<table class="form-table"><tbody>';
		if ( $editing ) {
			echo '<input type="hidden" name="level" value="' . esc_attr( $level ) . '">';
			echo '<input type="hidden" name="target" value="' . esc_attr( $target ) . '">';
			echo '<input type="hidden" name="name" value="' . esc_attr( $name ) . '">';
			echo '<tr><th>Identity</th><td><code>' . esc_html( $level . ':' . $target . ':' . $name ) . '</code><p class="description">Skill identity is immutable while editing. Create a new Skill when ownership or name must change.</p></td></tr>';
		} else {
			echo '<tr><th><label for="mad4b_skill_level">Level</label></th><td><select id="mad4b_skill_level" name="level">';
			foreach ( MAD4B_SCP_Skill_Registry::levels() as $option ) echo '<option value="' . esc_attr( $option ) . '" ' . selected( $level, $option, false ) . '>' . esc_html( $option ) . '</option>';
			echo '</select><p class="description">site, connection, provider, adapter, or workflow.</p></td></tr>';
			echo '<tr><th><label for="mad4b_skill_target">Target</label></th><td><input class="regular-text" id="mad4b_skill_target" name="target" value=""><p class="description">For provider use a stable plugin slug such as elementor or jet-engine. Site level ignores this field.</p></td></tr>';
			echo '<tr><th><label for="mad4b_skill_name">Name</label></th><td><input class="regular-text" required pattern="[a-z0-9]+(?:-[a-z0-9]+)*" id="mad4b_skill_name" name="name" value=""><p class="description">Globally unique kebab-case name used in portable skills/&lt;name&gt;/SKILL.md.</p></td></tr>';
		}
		echo '<tr><th><label for="mad4b_skill_description">Description</label></th><td><textarea class="large-text" rows="3" required id="mad4b_skill_description" name="description">' . esc_textarea( $description ) . '</textarea><p class="description">Trigger-focused description that tells the model when to consider this workflow.</p></td></tr>';
		echo '<tr><th><label for="mad4b_skill_body">Workflow</label></th><td><textarea class="large-text code" rows="18" required id="mad4b_skill_body" name="body">' . esc_textarea( $body ) . '</textarea><p class="description">Instructions only. MAD4B writes the required YAML frontmatter automatically.</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Brand Context', 'mad4b-site-control-plane' ) . '</th><td>';
		echo '<label for="mad4b_skill_context_preset"><strong>' . esc_html__( 'Context preset', 'mad4b-site-control-plane' ) . '</strong></label><br><select id="mad4b_skill_context_preset" name="context_preset">';
		foreach ( array( 'none' => 'No governed context', 'brand_core' => 'Brand Core required', 'custom' => 'Custom required context' ) as $value => $label ) echo '<option value="' . esc_attr( $value ) . '"' . selected( $context_preset, $value, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select><p class="description">' . esc_html__( 'Reading and generation do not need a write binding. Brand-bearing writes require an exact intended ability selected at Skill retrieval time and allowed below.', 'mad4b-site-control-plane' ) . '</p>';
		$categories = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::categories() : array();
		echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;margin-top:12px">';
		echo '<label><strong>' . esc_html__( 'Custom required sets', 'mad4b-site-control-plane' ) . '</strong><br><select name="context_required_sets[]" multiple size="7" style="width:100%">';
		foreach ( $categories as $key => $label ) echo '<option value="' . esc_attr( $key ) . '"' . selected( in_array( $key, $context_required_sets, true ), true, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select><span class="description">' . esc_html__( 'Used only by Custom preset.', 'mad4b-site-control-plane' ) . '</span></label>';
		echo '<label><strong>' . esc_html__( 'Custom optional sets', 'mad4b-site-control-plane' ) . '</strong><br><select name="context_optional_sets[]" multiple size="7" style="width:100%">';
		foreach ( $categories as $key => $label ) echo '<option value="' . esc_attr( $key ) . '"' . selected( in_array( $key, $context_optional_sets, true ), true, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select><span class="description">' . esc_html__( 'Optional context never replaces required Brand Core.', 'mad4b-site-control-plane' ) . '</span></label></div>';
		echo '<p><label><input type="checkbox" name="context_allow_task" value="1"' . checked( ! empty( $context_policy['allow_task_context'] ), true, false ) . '> ' . esc_html__( 'Allow task-scoped Context sources', 'mad4b-site-control-plane' ) . '</label></p>';
		echo '<label><strong>' . esc_html__( 'Allowed Brand-bearing write abilities', 'mad4b-site-control-plane' ) . '</strong></label><br>';
		echo '<select name="context_allowed_mutations[]" multiple size="9" style="width:100%;max-width:720px">';
		$mutation_options = class_exists( 'MAD4B_SCP_Context_Preflight' ) ? MAD4B_SCP_Context_Preflight::brand_bearing_mutation_abilities() : array();
		foreach ( $mutation_options as $ability ) echo '<option value="' . esc_attr( $ability ) . '"' . selected( in_array( $ability, $allowed_mutations, true ), true, false ) . '>' . esc_html( $ability ) . '</option>';
		echo '</select><p class="description">' . esc_html__( 'Leave empty for a read/generation-only Skill. A mutation Context Receipt is bound to one exact intended ability and cannot be replayed horizontally against another tool.', 'mad4b-site-control-plane' ) . '</p>';
		echo '</td></tr>';
		echo '<tr><th>Enabled</th><td><label><input type="checkbox" name="enabled" value="1" ' . checked( $enabled, true, false ) . '> Include in the next portable snapshot</label></td></tr>';
		echo '</tbody></table>';
		submit_button( $editing ? __( 'Save Skill', 'mad4b-site-control-plane' ) : __( 'Create Skill', 'mad4b-site-control-plane' ), 'primary', 'submit', true, array( 'disabled' => empty( $status['editor_enabled'] ) ? 'disabled' : null ) );
		echo '</form>';
	}

	private static function render_resource_editor( array $status, $selected ) {
		if ( ! is_array( $selected ) ) return;
		echo '<h2>' . esc_html__( 'Supporting file', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p>' . esc_html__( 'Add text resources under references/, assets/, or scripts/. scripts/ requires its own explicit gate and is never executed by WordPress.', 'mad4b-site-control-plane' ) . '</p>';
		echo '<form method="post" style="max-width:1000px">';
		wp_nonce_field( 'mad4b_skill_resource_save', 'mad4b_skill_resource_nonce' );
		echo '<input type="hidden" name="mad4b_skill_action" value="save_resource">';
		echo '<input type="hidden" name="level" value="' . esc_attr( $selected['level'] ) . '">';
		echo '<input type="hidden" name="target" value="' . esc_attr( $selected['target'] ) . '">';
		echo '<input type="hidden" name="name" value="' . esc_attr( $selected['name'] ) . '">';
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="mad4b_skill_resource_path">Relative path</label></th><td><input class="regular-text" id="mad4b_skill_resource_path" name="resource_path" placeholder="references/provider-contract.md" required></td></tr>';
		echo '<tr><th><label for="mad4b_skill_resource_content">Content</label></th><td><textarea class="large-text code" rows="12" id="mad4b_skill_resource_content" name="resource_content" required></textarea></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save Supporting File', 'mad4b-site-control-plane' ), 'secondary', 'submit', true, array( 'disabled' => empty( $status['editor_enabled'] ) ? 'disabled' : null ) );
		echo '</form>';
	}

	private static function render_reconcile_managed( array $status ) {
		echo '<h2>' . esc_html__( 'Managed Skill reconciliation', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p>' . esc_html__( 'Explicitly reconcile canonical seed Skills first, then MAD4B-managed provider Skills. User-owned or locally modified Skill files are never overwritten.', 'mad4b-site-control-plane' ) . '</p>';
		echo '<form method="post">';
		wp_nonce_field( 'mad4b_skill_reconcile_managed', 'mad4b_skill_reconcile_nonce' );
		echo '<input type="hidden" name="mad4b_skill_action" value="reconcile_managed">';
		submit_button( __( 'Reconcile Managed Skills', 'mad4b-site-control-plane' ), 'secondary', 'submit', false, array( 'disabled' => empty( $status['editor_enabled'] ) ? 'disabled' : null ) );
		echo '</form>';
	}

	private static function render_export( array $status ) {
		echo '<h2>' . esc_html__( 'Portable Plugin snapshot', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p>' . esc_html__( 'Exports enabled runtime skills into a portable Agent Plugins ZIP with root plugin.json, snapshot identity files, and skills/. The exact Site Profile App mapping is included, and exported capabilities reflect current governed certification: Read, or Read + Write when write authority is ready.', 'mad4b-site-control-plane' ) . '</p>';
		echo '<form method="post">';
		wp_nonce_field( 'mad4b_skill_export', 'mad4b_skill_export_nonce' );
		echo '<input type="hidden" name="mad4b_skill_action" value="export">';
		submit_button( __( 'Export Portable Plugin ZIP', 'mad4b-site-control-plane' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	private static function handle_reconcile_managed() {
		check_admin_referer( 'mad4b_skill_reconcile_managed', 'mad4b_skill_reconcile_nonce' );
		if ( true !== current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_skill_reconcile_forbidden', 'Administrator permission is required to reconcile managed Skills.' );
		if ( ! class_exists( 'MAD4B_SCP_Skill_Seeder' ) || ! class_exists( 'MAD4B_SCP_Skill_Provider_Discovery' ) ) return new WP_Error( 'mad4b_skill_reconcile_unavailable', 'Managed Skill reconciliation services are unavailable.' );

		$seed = MAD4B_SCP_Skill_Seeder::reconcile();
		if ( is_wp_error( $seed ) ) return $seed;
		if ( ! is_array( $seed ) || 'ready' !== ( isset( $seed['state'] ) ? (string) $seed['state'] : '' ) ) {
			return new WP_Error( 'mad4b_skill_seed_reconcile_failed', 'Canonical Skill seed reconciliation did not reach ready state.' );
		}

		$providers = MAD4B_SCP_Skill_Provider_Discovery::reconcile();
		if ( is_wp_error( $providers ) ) return $providers;
		if ( ! is_array( $providers ) || 'ready' !== ( isset( $providers['state'] ) ? (string) $providers['state'] : '' ) ) {
			return new WP_Error( 'mad4b_skill_provider_reconcile_failed', 'Provider Skill reconciliation did not reach ready state.' );
		}

		if ( class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' ) ) MAD4B_SCP_Skill_Runtime_Certification::observe( true );
		return __( 'Managed Skill seed and provider reconciliation completed with audit evidence.', 'mad4b-site-control-plane' );
	}

	private static function handle_save() {
		check_admin_referer( 'mad4b_skill_save', 'mad4b_skill_nonce' );
		$result = MAD4B_SCP_Skill_Registry::save_skill(
			array(
				'level' => isset( $_POST['level'] ) ? sanitize_key( wp_unslash( $_POST['level'] ) ) : '',
				'target' => isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '',
				'name' => isset( $_POST['name'] ) ? sanitize_key( wp_unslash( $_POST['name'] ) ) : '',
				'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
				'body' => isset( $_POST['body'] ) ? wp_unslash( $_POST['body'] ) : '',
				'enabled' => isset( $_POST['enabled'] ),
				'context_policy' => array(
					'preset' => isset( $_POST['context_preset'] ) ? sanitize_key( wp_unslash( $_POST['context_preset'] ) ) : 'none',
					'required_context_sets' => isset( $_POST['context_required_sets'] ) && is_array( $_POST['context_required_sets'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['context_required_sets'] ) ) : array(),
					'optional_context_sets' => isset( $_POST['context_optional_sets'] ) && is_array( $_POST['context_optional_sets'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['context_optional_sets'] ) ) : array(),
					'allow_task_context' => isset( $_POST['context_allow_task'] ),
					'allowed_mutation_abilities' => isset( $_POST['context_allowed_mutations'] ) && is_array( $_POST['context_allowed_mutations'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['context_allowed_mutations'] ) ) : array(),
				),
			)
		);
		return is_wp_error( $result ) ? $result : __( 'Skill file saved and audit evidence committed.', 'mad4b-site-control-plane' );
	}

	private static function handle_save_resource() {
		check_admin_referer( 'mad4b_skill_resource_save', 'mad4b_skill_resource_nonce' );
		$result = MAD4B_SCP_Skill_Resource_Writer::save(
			isset( $_POST['level'] ) ? sanitize_key( wp_unslash( $_POST['level'] ) ) : '',
			isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '',
			isset( $_POST['name'] ) ? sanitize_key( wp_unslash( $_POST['name'] ) ) : '',
			isset( $_POST['resource_path'] ) ? sanitize_text_field( wp_unslash( $_POST['resource_path'] ) ) : '',
			isset( $_POST['resource_content'] ) ? wp_unslash( $_POST['resource_content'] ) : ''
		);
		return is_wp_error( $result ) ? $result : __( 'Supporting Skill file saved with audit evidence.', 'mad4b-site-control-plane' );
	}

	private static function row( $label, $value ) {
		echo '<tr><th style="width:260px">' . esc_html( $label ) . '</th><td><code style="word-break:break-all">' . esc_html( (string) $value ) . '</code></td></tr>';
	}
}

// Routes are declared without booting menus or provider lifecycle on frontend requests.
if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry', false ) ) MAD4B_SCP_Admin_Route_Registry::register( MAD4B_SCP_Skills_Admin_UI::PAGE_SLUG, 'manage_options' );

if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry', false ) ) MAD4B_SCP_Admin_Route_Registry::register( MAD4B_SCP_Skills_Admin_UI::OPERATIONS_PAGE_SLUG, 'mad4b_manage_company_operations', array(), array('skill_offset') );
