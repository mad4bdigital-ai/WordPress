<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Read-only workspace for Core, plugins, MU plugins, drop-ins and themes. */
final class MAD4B_SCP_Runtime_Components_Admin_UI {
	const PAGE_SLUG = 'mad4b-runtime-components';
	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		MAD4B_SCP_Admin_Route_Registry::schedule_submenu( array( __CLASS__, 'register_menu' ), 31 );
        require_once __DIR__ . '/class-mad4b-scp-staging-selected-head-admin.php';
        MAD4B_SCP_Staging_Selected_Head_Admin::boot();
	}

	public static function register_menu() {
		add_submenu_page(
			MAD4B_SCP_Admin_UI::PAGE_SLUG,
			__( 'Runtime Components', 'mad4b-site-control-plane' ),
			__( 'Runtime Components', 'mad4b-site-control-plane' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function snapshot() {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_runtime_components_capability_denied', 'Administrator capability is required to inspect runtime components.' );
		if ( ! class_exists( 'MAD4B_SCP_Runtime_Component_Catalog' ) ) return new WP_Error( 'mad4b_runtime_components_unavailable', 'Runtime component inventory is unavailable.' );
		return MAD4B_SCP_Runtime_Component_Catalog::inventory();
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to inspect runtime components.', 'mad4b-site-control-plane' ) );
		$snapshot = self::snapshot();
		$tabs = array(
			'overview' => __( 'Overview', 'mad4b-site-control-plane' ),
			'core' => __( 'WordPress Core', 'mad4b-site-control-plane' ),
			'plugins' => __( 'Plugins', 'mad4b-site-control-plane' ),
			'mu-plugins' => __( 'MU Plugins', 'mad4b-site-control-plane' ),
			'drop-ins' => __( 'Drop-ins', 'mad4b-site-control-plane' ),
			'themes' => __( 'Themes', 'mad4b-site-control-plane' ),
			'astra' => __( 'Astra / Child', 'mad4b-site-control-plane' ),
			'maintenance' => __( 'Runtime Update', 'mad4b-site-control-plane' ),
			'diagnostics' => __( 'Diagnostics & Recovery', 'mad4b-site-control-plane' ),
		);
		$tab = isset( $_GET['tab'] ) ? sanitize_key( MAD4B_SCP_Admin_Experience::query_string( 'tab' ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		if ( ! isset( $tabs[ $tab ] ) ) $tab = 'overview';

		MAD4B_SCP_Admin_Experience::styles();
		echo '<div class="wrap mad4b-scp-admin-page"><h1>' . esc_html__( 'MAD4B Runtime Components', 'mad4b-site-control-plane' ) . '</h1>';
		if ( class_exists( 'MAD4B_SCP_Admin_Experience' ) ) { MAD4B_SCP_Admin_Experience::render_infra_nav( self::PAGE_SLUG ); }
		echo '<p class="description">' . esc_html__( 'Runtime inventory across WordPress Core, regular plugins, must-use plugins, bootstrap drop-ins and themes. Inspection tabs remain read-only; certified Control Plane + MCP Adapter maintenance is isolated in the Runtime Update tab.', 'mad4b-site-control-plane' ) . '</p>';
		if ( is_wp_error( $snapshot ) ) { echo '<div class="notice notice-error"><p>' . esc_html( $snapshot->get_error_message() ) . '</p></div></div>'; return; }

		MAD4B_SCP_Admin_Experience::stages( self::stages( $snapshot ) );
		MAD4B_SCP_Admin_Experience::tabs( self::PAGE_SLUG, $tabs, $tab );

		if ( 'overview' === $tab ) self::render_overview( $snapshot );
		if ( 'core' === $tab ) self::render_core( isset( $snapshot['wordpress_core'] ) ? $snapshot['wordpress_core'] : array() );
		if ( 'plugins' === $tab ) self::render_plugins( isset( $snapshot['regular_plugins'] ) ? $snapshot['regular_plugins'] : array() );
		if ( 'mu-plugins' === $tab ) self::render_mu_plugins( isset( $snapshot['mu_plugins'] ) ? $snapshot['mu_plugins'] : array() );
		if ( 'drop-ins' === $tab ) self::render_drop_ins( isset( $snapshot['drop_ins'] ) ? $snapshot['drop_ins'] : array() );
		if ( 'themes' === $tab ) self::render_themes( isset( $snapshot['themes'] ) ? $snapshot['themes'] : array() );
		if ( 'astra' === $tab ) self::render_astra( isset( $snapshot['astra'] ) ? $snapshot['astra'] : array(), isset( $snapshot['astra_children'] ) ? $snapshot['astra_children'] : array() );
		if ( 'maintenance' === $tab ) self::render_maintenance();
		if ( 'diagnostics' === $tab ) self::render_diagnostics();
		echo '</div>';
	}

	private static function stages( array $snapshot ) {
		$core = isset( $snapshot['wordpress_core'] ) && is_array( $snapshot['wordpress_core'] ) ? $snapshot['wordpress_core'] : array();
		$themes = isset( $snapshot['themes'] ) && is_array( $snapshot['themes'] ) ? $snapshot['themes'] : array();
		return array(
			array( 'label' => __( 'Discover runtime', 'mad4b-site-control-plane' ), 'state' => 'complete', 'detail' => __( 'Inventory all WordPress component classes without mutation.', 'mad4b-site-control-plane' ), 'url' => MAD4B_SCP_Admin_Experience::tab_url( self::PAGE_SLUG, 'overview' ) ),
			array( 'label' => __( 'Classify lifecycle', 'mad4b-site-control-plane' ), 'state' => 'complete', 'detail' => __( 'Separate regular plugins, MU plugins, drop-ins, themes and Core.', 'mad4b-site-control-plane' ), 'url' => MAD4B_SCP_Admin_Experience::tab_url( self::PAGE_SLUG, 'mu-plugins' ) ),
			array( 'label' => __( 'Inspect theme topology', 'mad4b-site-control-plane' ), 'state' => ! empty( $themes['count'] ) ? 'complete' : 'pending', 'detail' => __( 'Resolve parent/child themes and specialized Astra state.', 'mad4b-site-control-plane' ), 'url' => MAD4B_SCP_Admin_Experience::tab_url( self::PAGE_SLUG, 'themes' ) ),
			array( 'label' => __( 'Keep bootstrap authority closed', 'mad4b-site-control-plane' ), 'state' => empty( $core['mutation_exposed'] ) ? 'complete' : 'blocked', 'detail' => __( 'Core, MU plugins and drop-ins expose no normal mutation abilities.', 'mad4b-site-control-plane' ), 'url' => MAD4B_SCP_Admin_Experience::tab_url( self::PAGE_SLUG, 'core' ) ),
		);
	}

	private static function render_overview( array $snapshot ) {
		$counts = isset( $snapshot['counts'] ) && is_array( $snapshot['counts'] ) ? $snapshot['counts'] : array();
		$core = isset( $snapshot['wordpress_core'] ) && is_array( $snapshot['wordpress_core'] ) ? $snapshot['wordpress_core'] : array();
		$astra = isset( $snapshot['astra'] ) && is_array( $snapshot['astra'] ) ? $snapshot['astra'] : array();
		MAD4B_SCP_Admin_Experience::cards( array(
			array( 'label' => 'WordPress Core', 'value' => isset( $core['version'] ) ? (string) $core['version'] : '', 'state' => 'complete', 'help' => 'Runtime version and policy state; no Core mutation authority.' ),
			array( 'label' => 'Regular plugins', 'value' => isset( $counts['regular_plugins'] ) ? (string) $counts['regular_plugins'] : '0', 'state' => 'complete', 'help' => 'Governed separately by Adapter Coverage.' ),
			array( 'label' => 'MU plugins', 'value' => isset( $counts['mu_plugins'] ) ? (string) $counts['mu_plugins'] : '0', 'state' => 'complete', 'help' => 'Always-loaded bootstrap extensions; no activation toggle.' ),
			array( 'label' => 'Drop-ins', 'value' => isset( $counts['drop_ins'] ) ? (string) $counts['drop_ins'] : '0', 'state' => empty( $counts['drop_ins'] ) ? 'pending' : 'attention', 'help' => 'Bootstrap replacements such as object-cache.php or db.php.' ),
			array( 'label' => 'Themes', 'value' => isset( $counts['themes'] ) ? (string) $counts['themes'] : '0', 'state' => ! empty( $counts['themes'] ) ? 'complete' : 'pending', 'help' => 'Parent/child topology is resolved at runtime.' ),
			array( 'label' => 'Astra', 'value' => ! empty( $astra['available'] ) ? 'installed' : 'not installed', 'state' => ! empty( $astra['available'] ) ? 'complete' : 'pending', 'help' => 'Runtime-first specialized Astra adapter.' ),
		) );
		MAD4B_SCP_Admin_Experience::next_step( 'Runtime coverage boundary', 'Use Adapter Coverage for plugin-specific write readiness. This page intentionally keeps WordPress Core, MU plugins, drop-ins and theme inspection read-only until a separate certified mutation contract is designed.', 'complete' );
		echo '<div class="mad4b-scp-panel"><h2>' . esc_html__( 'Component classes', 'mad4b-site-control-plane' ) . '</h2><p><code>wordpress_core</code> · <code>regular_plugin</code> · <code>mu_plugin</code> · <code>drop_in</code> · <code>theme</code> · <code>child_theme</code></p></div>';
	}


    // Presentation only. Never treat an unsigned report as a release verdict.
    private static function selected_release_source_notice() {
        if (!class_exists('MAD4B_Release_Source_Admission',false)
            || !is_callable(array('MAD4B_Release_Source_Admission','request'))) return '';
        $request=MAD4B_Release_Source_Admission::request();
        $kind=(string)($request['type']??'');
        if($kind==='')return '';
        $labels=array('local_integration'=>'Local Git','github_candidate'=>'GitHub candidate','github_master'=>'GitHub stable','live_toursdev'=>'Live Tours.dev');
        $label=$labels[$kind]??$kind;
        $ref=(string)($request['reference']??'');
        $label.=$ref!==''?' / '.$ref:'';
        if(is_callable(array('MAD4B_Release_Source_Admission','presentation_status'))){
            $view=MAD4B_Release_Source_Admission::presentation_status();
            $state=(string)($view['host_reconciliation']??'AWAITING_CURRENT_PREFLIGHT');
            $sha=(string)($view['report_source_sha']??'');
            $count=$view['conflicts']??null;
        }else{
            $view=MAD4B_Release_Source_Admission::host_report_status();
            $state=(string)($view['state']??'AWAITING_HOST_PREFLIGHT');
            $sha=(string)($view['source_sha']??'');
            $count=$view['conflicts']??null;
        }
        echo '<div class="notice notice-info inline"><p><strong>'.esc_html__('Selected release source','mad4b-site-control-plane').':</strong> <code>'.esc_html($label).'</code> · '.esc_html($state);
        if(is_int($count))echo ' · '.esc_html(sprintf(__('%d differences in report','mad4b-site-control-plane'),$count));
        if(preg_match('/^[a-f0-9]{40}$/D',$sha))echo ' · '.esc_html__('Report commit (not a current HEAD assertion)','mad4b-site-control-plane').' <code>'.esc_html(substr($sha,0,12)).'</code>';
        echo '</p><p>'.esc_html__('Source reconciliation is not release approval. The separate certified Stable channel does not install the selected local or candidate branch.','mad4b-site-control-plane').'</p></div>';
        return $kind;
    }

	private static function render_maintenance() {
		echo '<h2>' . esc_html__( 'Certified runtime update', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p class="mad4b-scp-section-lead">' . esc_html__( 'Update MAD4B Site Control Plane and the official MCP Adapter only as one certified compatible runtime set. The operation re-plans the exact release pair before mutation and preserves the existing governed verification, rollback and readback boundaries.', 'mad4b-site-control-plane' ) . '</p>';
        $selected_kind=self::selected_release_source_notice();
        if($selected_kind==='')echo '<div class="notice notice-info inline"><p>' . esc_html__( 'No release source selected. The separate WordPress Plugins channel shows certified Stable releases only.', 'mad4b-site-control-plane' ) . '</p></div>';
        if ( class_exists( 'MAD4B_Release_Source_Admission', false ) && is_callable( array( 'MAD4B_Release_Source_Admission', 'render_selector' ) ) )
            MAD4B_Release_Source_Admission::render_selector();
        MAD4B_SCP_Staging_Selected_Head_Admin::render();
        // A passive GET must not make outbound update-channel requests.
        // Place the read-only refresh in its own admin screen (not inside
        // the WordPress Plugins bulk-action form).
        echo '<section id="mad4b-self-update-check" class="mad4b-scp-panel"><h3>'
            . esc_html__( 'Check separate certified Stable channel', 'mad4b-site-control-plane' )
            . '</h3><p>' . esc_html__( 'Check the signed stable release pointer. This only refreshes verification evidence; it does not install packages or change authorizations.', 'mad4b-site-control-plane' )
            . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="mad4b_control_plane_refresh_update">';
        wp_nonce_field( 'mad4b_control_plane_refresh_update' );
        echo '<button type="submit" class="button button-secondary">'
            . esc_html__( 'Check Stable updates', 'mad4b-site-control-plane' ) . '</button></form></section>';


		if ( ! current_user_can( 'update_plugins' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Plugin update capability is required to change the certified runtime set.', 'mad4b-site-control-plane' ) . '</p></div>';
			return;
		}
		if ( ! class_exists( 'MAD4B_SCP_Runtime_Release_Set' ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Certified runtime-set maintenance is unavailable in this build.', 'mad4b-site-control-plane' ) . '</p></div>';
			return;
		}
		$runtime = MAD4B_SCP_Runtime_Release_Set::status();
		echo '<table class="widefat striped"><tbody>';
		foreach ( array( 'Runtime state' => $runtime['state'], 'Transaction state' => isset( $runtime['transaction']['state'] ) ? $runtime['transaction']['state'] : 'Not requested', 'Installed Control Plane version' => isset( $runtime['current']['control_plane']['version'] ) ? $runtime['current']['control_plane']['version'] : 'Not checked', 'Installed MCP Adapter version' => $runtime['current']['mcp_adapter']['version'] ) as $label => $value ) echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		echo '</tbody></table>';

		// A cached release pointer can lag behind an installed Staging candidate.
		// Do not present a generic update action for a visible downgrade.
		// The mutation handler must still verify an exact independent plan.
		$current_version = (string) ( $runtime['current']['control_plane']['version'] ?? '' );
		$target_version = (string) ( $runtime['target']['control_plane']['version'] ?? '' );
		$stale_release_pointer = '' !== $current_version && '' !== $target_version
			&& version_compare( $target_version, $current_version, '<' );
		$target_commit = (string) ( $runtime['target']['control_plane']['source_commit_sha'] ?? '' );
		$installed_commit = (string) ( $runtime['current']['control_plane']['source_commit_sha'] ?? '' );
		$missing_release_target = '' === $target_version || ! preg_match( '/^[a-f0-9]{40}$/D', $target_commit )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $installed_commit )
			|| ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $runtime['release_set_sha256'] ?? '' ) );
        echo '<table class="widefat striped"><tbody>';
        foreach(array('Certified Stable Control Plane target'=>$missing_release_target?'Unavailable':$target_version,
            'Certified Stable MCP Adapter target'=>$missing_release_target?'Unavailable':($runtime['target']['mcp_adapter']['version']??'Unavailable')) as $label=>$value)
            echo '<tr><th>'.esc_html($label).'</th><td>'.esc_html($value?:'Unavailable').'</td></tr>';
        echo '</tbody></table>';
		echo '<div class="mad4b-scp-panel"><h3>' . esc_html__( 'Control Plane + MCP Adapter', 'mad4b-site-control-plane' ) . '</h3>';
		echo '<p>' . esc_html__( 'Use this explicit maintenance action instead of the generic Plugins action row. It never converts the MCP Adapter into a generic independently updatable dependency.', 'mad4b-site-control-plane' ) . '</p>';
		if ( ! empty( $runtime['transaction']['state'] ) && ! in_array( $runtime['transaction']['state'], array( 'committed', 'cancelled', 'rolled_back' ), true ) ) {
			$recovery = is_array( $runtime['transaction_recovery'] ?? null ) ? $runtime['transaction_recovery'] : array();
			$safe_reconciliation = ! empty( $runtime['transaction_integrity_ready'] ) && ! empty( $recovery['eligible'] )
				&& 'failed_transaction_requires_reconciliation' === (string) ( $runtime['state'] ?? '' );
			if ( ! $safe_reconciliation ) {
				echo '<div class="notice notice-warning inline"><p>'
					. esc_html__( 'Transaction still active or uncertain: no retry or metadata clearing. Inspect its signed receipt, maintenance lease and independent component readback.', 'mad4b-site-control-plane' )
					. '</p></div></div>';
				return;
			}
			echo '<div class="notice notice-warning inline"><p>'
				. esc_html__( 'A failed pre-replacement transaction has verified unchanged installed components. Reconciliation only cancels the failed metadata; it does not update plugins or grant authority.', 'mad4b-site-control-plane' )
				. '</p></div>';
			$review_requested = isset( $_GET['mad4b_runtime_recovery_review'] )
				&& '1' === (string) wp_unslash( $_GET['mad4b_runtime_recovery_review'] );
			if ( ! $review_requested ) {
				$review_url = add_query_arg( array( 'page' => self::PAGE_SLUG, 'tab' => 'maintenance',
					'mad4b_runtime_recovery_review' => '1' ), admin_url( 'admin.php' ) );
				echo '<p><a class="button" href="' . esc_url( $review_url ) . '">'
					. esc_html__( 'Review exact failed-transaction recovery plan', 'mad4b-site-control-plane' )
					. '</a></p></div>';
				return;
			}
			// Only this explicit review request performs the potentially expensive
			// planning read. A passive admin GET never fetches the release channel.
			$reason = 'WordPress administrator reviewed exact reconciliation of a verified failed runtime transaction.';
			$plan = MAD4B_SCP_Runtime_Release_Set::plan( array( 'reason' => $reason ) );
			if ( is_wp_error( $plan ) || ! is_array( $plan ) || empty( $plan['eligible'] )
				|| 'reconcile_failed_transaction' !== (string) ( $plan['operation'] ?? '' )
				|| ! hash_equals( (string) ( $runtime['release_set_sha256'] ?? '' ),
					(string) ( $plan['release_set_sha256'] ?? '' ) ) ) {
				echo '<div class="notice notice-error inline"><p>'
					. esc_html__( 'The exact recovery plan is no longer eligible. Inspect evidence and reload; no change has been made.', 'mad4b-site-control-plane' )
					. '</p></div></div>';
				return;
			}
			echo '<p><strong>' . esc_html__( 'Reconciliation plan SHA-256', 'mad4b-site-control-plane' )
				. ':</strong> <code>' . esc_html( (string) $plan['plan_sha256'] ) . '</code></p>';
			echo '<p class="description">' . esc_html__( 'Confirm only after checking the complete current transaction and unaffected component identities. The handler independently replans and rejects any change.', 'mad4b-site-control-plane' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mad4b_runtime_release_set_apply' );
			echo '<input type="hidden" name="action" value="mad4b_runtime_release_set_apply">';
			foreach ( array( 'expected_operation' => 'reconcile_failed_transaction',
				'expected_plan_sha256' => (string) $plan['plan_sha256'],
				'expected_release_set_sha256' => (string) $plan['release_set_sha256'],
				'expected_current_source_commit_sha' => $installed_commit ) as $key => $value ) {
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
			}
			echo '<button class="button button-primary" type="submit">'
				. esc_html__( 'Reconcile verified failed transaction (no package update)', 'mad4b-site-control-plane' )
				. '</button></form></div>';
			return;
		}
		if ( $missing_release_target ) {
			echo '<div class="notice notice-warning inline"><p><strong>'
				. esc_html__( 'Certified Stable runtime target is missing or incomplete.', 'mad4b-site-control-plane' )
				. '</strong> ' . esc_html__( 'The Stable channel does not identify a certified compatible release set. This is separate from the selected source reconciliation above; no generic update is offered.', 'mad4b-site-control-plane' )
				. '</p></div></div>';
			return;
		}
		if ( $stale_release_pointer ) {
			echo '<div class="notice notice-warning inline"><p><strong>'
				. esc_html__( 'Stable update channel points to an older Control Plane release.', 'mad4b-site-control-plane' )
				. '</strong> ' . esc_html( sprintf( __( 'Installed: %1$s · channel target: %2$s. The generic update action is not offered for a downgrade. Review the exact candidate/update plan instead.', 'mad4b-site-control-plane' ), $current_version, $target_version ) )
				. '</p></div></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mad4b_runtime_release_set_apply' );
		echo '<input type="hidden" name="action" value="mad4b_runtime_release_set_apply">';
		echo '<input type="hidden" name="expected_release_set_sha256" value="' . esc_attr( (string) $runtime['release_set_sha256'] ) . '">';
		echo '<input type="hidden" name="expected_current_source_commit_sha" value="' . esc_attr( $installed_commit ) . '">';
		echo '<button class="button button-primary" type="submit">' . esc_html__( 'Update certified Stable runtime', 'mad4b-site-control-plane' ) . '</button>';
		echo '</form></div>';
	}

	private static function render_core( array $core ) {
		echo '<h2>' . esc_html__( 'WordPress Core', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p class="mad4b-scp-section-lead">' . esc_html__( 'Local runtime facts and cached update evidence only. No remote checksum request, Core update or filesystem mutation is performed.', 'mad4b-site-control-plane' ) . '</p>';
		self::key_value_table( $core );
	}

	private static function render_plugins( array $plugins ) {
		$counts = isset( $plugins['counts'] ) && is_array( $plugins['counts'] ) ? $plugins['counts'] : array();
		echo '<h2>' . esc_html__( 'Regular plugins', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p>' . esc_html__( 'Regular plugin lifecycle and adapter certification remain in the dedicated Adapter Coverage workspace.', 'mad4b-site-control-plane' ) . '</p>';
		self::key_value_table( $counts );
		$url = admin_url( 'admin.php?page=' . MAD4B_SCP_Adapter_Coverage_Admin_UI::PAGE_SLUG . '&tab=installed' );
		echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Open Adapter Coverage', 'mad4b-site-control-plane' ) . '</a></p>';
	}

	private static function render_mu_plugins( array $inventory ) {
		echo '<h2>' . esc_html__( 'Must-Use plugins', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p class="mad4b-scp-section-lead">' . esc_html__( 'MU plugins are always-loaded bootstrap code. They do not support the normal activate/deactivate lifecycle, and normal MAD4B write authority remains denied.', 'mad4b-site-control-plane' ) . '</p>';
		$items = isset( $inventory['items'] ) && is_array( $inventory['items'] ) ? $inventory['items'] : array();
		if ( ! $items ) echo '<p>' . esc_html__( 'No runtime MU plugins discovered.', 'mad4b-site-control-plane' ) . '</p>';
		else {
			echo '<div class="mad4b-scp-table-wrap"><table class="widefat striped"><thead><tr><th>Plugin</th><th>Version</th><th>File</th><th>Lifecycle</th><th>Mutation scope</th></tr></thead><tbody>';
			foreach ( $items as $item ) echo '<tr><td><strong>' . esc_html( isset( $item['name'] ) ? $item['name'] : '' ) . '</strong></td><td>' . esc_html( isset( $item['version'] ) ? $item['version'] : '' ) . '</td><td><code>' . esc_html( isset( $item['plugin_file'] ) ? $item['plugin_file'] : '' ) . '</code></td><td>' . esc_html( isset( $item['activation_model'] ) ? $item['activation_model'] : '' ) . '</td><td><code>' . esc_html( isset( $item['mutation_scope'] ) ? $item['mutation_scope'] : '' ) . '</code></td></tr>';
			echo '</tbody></table></div>';
		}
		if ( ! empty( $inventory['repository_artifacts'] ) ) echo '<p><strong>' . esc_html__( 'Repository evidence:', 'mad4b-site-control-plane' ) . '</strong> <code>' . esc_html( implode( ', ', $inventory['repository_artifacts'] ) ) . '</code></p>';
	}

	private static function render_drop_ins( array $inventory ) {
		echo '<h2>' . esc_html__( 'WordPress Drop-ins', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p class="mad4b-scp-section-lead">' . esc_html__( 'Drop-ins participate in WordPress bootstrap and are intentionally separated from both regular and MU plugins.', 'mad4b-site-control-plane' ) . '</p>';
		$items = isset( $inventory['items'] ) && is_array( $inventory['items'] ) ? $inventory['items'] : array();
		if ( ! $items ) { echo '<p>' . esc_html__( 'No recognized drop-ins discovered.', 'mad4b-site-control-plane' ) . '</p>'; return; }
		echo '<div class="mad4b-scp-table-wrap"><table class="widefat striped"><thead><tr><th>File</th><th>Name</th><th>Version</th><th>Runtime signal</th><th>Mutation scope</th></tr></thead><tbody>';
		foreach ( $items as $item ) echo '<tr><td><code>' . esc_html( isset( $item['file'] ) ? $item['file'] : '' ) . '</code></td><td>' . esc_html( isset( $item['name'] ) ? $item['name'] : '' ) . '</td><td>' . esc_html( isset( $item['version'] ) ? $item['version'] : '' ) . '</td><td>' . esc_html( null === $item['runtime_signal'] ? 'n/a' : ( $item['runtime_signal'] ? 'yes' : 'no' ) ) . '</td><td><code>' . esc_html( isset( $item['mutation_scope'] ) ? $item['mutation_scope'] : '' ) . '</code></td></tr>';
		echo '</tbody></table></div>';
	}

	private static function render_themes( array $inventory ) {
		echo '<h2>' . esc_html__( 'Themes', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p class="mad4b-scp-section-lead">' . esc_html__( 'Runtime-first parent/child topology. Repository-tracked WordPress themes and externally installed themes are both visible.', 'mad4b-site-control-plane' ) . '</p>';
		$items = isset( $inventory['items'] ) && is_array( $inventory['items'] ) ? $inventory['items'] : array();
		if ( ! $items ) { echo '<p>' . esc_html__( 'No themes discovered.', 'mad4b-site-control-plane' ) . '</p>'; return; }
		echo '<div class="mad4b-scp-table-wrap"><table class="widefat striped"><thead><tr><th>Theme</th><th>Version</th><th>Stylesheet</th><th>Parent template</th><th>Type</th><th>Active</th><th>Repository</th><th>Errors</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$active = ! empty( $item['active_stylesheet'] ) ? 'stylesheet' : ( ! empty( $item['active_template'] ) ? 'parent' : 'no' );
			echo '<tr><td><strong>' . esc_html( isset( $item['name'] ) ? $item['name'] : '' ) . '</strong></td><td>' . esc_html( isset( $item['version'] ) ? $item['version'] : '' ) . '</td><td><code>' . esc_html( isset( $item['stylesheet'] ) ? $item['stylesheet'] : '' ) . '</code></td><td><code>' . esc_html( isset( $item['template'] ) ? $item['template'] : '' ) . '</code></td><td>' . esc_html( isset( $item['component_type'] ) ? $item['component_type'] : '' ) . '</td><td>' . esc_html( $active ) . '</td><td>' . esc_html( ! empty( $item['repository_tracked'] ) ? 'tracked' : 'runtime-only' ) . '</td><td><code>' . esc_html( ! empty( $item['error_codes'] ) ? implode( ',', $item['error_codes'] ) : '' ) . '</code></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function render_astra( array $astra, array $children ) {
		echo '<h2>' . esc_html__( 'Astra runtime', 'mad4b-site-control-plane' ) . '</h2>';
		MAD4B_SCP_Admin_Experience::cards( array(
			array( 'label' => 'Astra installed', 'value' => ! empty( $astra['available'] ) ? 'yes' : 'no', 'state' => ! empty( $astra['available'] ) ? 'complete' : 'pending', 'help' => 'Detected from the live WordPress theme registry.' ),
			array( 'label' => 'Astra version', 'value' => isset( $astra['version'] ) ? (string) $astra['version'] : '', 'state' => ! empty( $astra['available'] ) ? 'complete' : 'pending', 'help' => 'Runtime theme header version.' ),
			array( 'label' => 'Astra Child themes', 'value' => isset( $children['count'] ) ? (string) $children['count'] : '0', 'state' => ! empty( $children['count'] ) ? 'complete' : 'pending', 'help' => 'Any theme declaring Template: astra.' ),
			array( 'label' => 'Astra Addon runtime', 'value' => ! empty( $astra['astra_addon_runtime_detected'] ) ? 'detected' : 'not detected', 'state' => ! empty( $astra['astra_addon_runtime_detected'] ) ? 'complete' : 'pending', 'help' => 'Separate plugin-layer runtime signal.' ),
		) );
		if ( ! empty( $astra['theme_mods'] ) ) {
			echo '<div class="mad4b-scp-panel"><h3>' . esc_html__( 'Astra theme mods', 'mad4b-site-control-plane' ) . '</h3><p>' . esc_html__( 'Values are intentionally not exposed. Only keys and a fingerprint are returned.', 'mad4b-site-control-plane' ) . '</p>';
			self::key_value_table( $astra['theme_mods'] );
			echo '</div>';
		}
		$items = isset( $children['items'] ) && is_array( $children['items'] ) ? $children['items'] : array();
		if ( ! $items ) return;
		echo '<h3>' . esc_html__( 'Astra Child override inventory', 'mad4b-site-control-plane' ) . '</h3><div class="mad4b-scp-table-wrap"><table class="widefat striped"><thead><tr><th>Child</th><th>Version</th><th>Active</th><th>Files</th><th>Overrides</th><th>Scan bounded</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$fs = isset( $item['filesystem'] ) && is_array( $item['filesystem'] ) ? $item['filesystem'] : array();
			echo '<tr><td><code>' . esc_html( isset( $item['stylesheet'] ) ? $item['stylesheet'] : '' ) . '</code></td><td>' . esc_html( isset( $item['version'] ) ? $item['version'] : '' ) . '</td><td>' . esc_html( ! empty( $item['active_stylesheet'] ) ? 'yes' : 'no' ) . '</td><td>' . esc_html( isset( $fs['returned_file_count'] ) ? (string) $fs['returned_file_count'] : '0' ) . '</td><td><code>' . esc_html( ! empty( $fs['override_files'] ) ? implode( ', ', $fs['override_files'] ) : '' ) . '</code></td><td>' . esc_html( ! empty( $fs['truncated'] ) ? 'truncated' : 'complete' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}


	/** Observational native WordPress diagnostics. GET never triggers network probes or writes. */
	private static function render_diagnostics() {
		if ( ! class_exists( 'MAD4B_SCP_Native_Runtime_Diagnostics', false ) ) {
			echo '<div class="notice notice-warning"><p>Native recovery evidence is not loaded.</p></div>';
			return;
		}
		$status = MAD4B_SCP_Native_Runtime_Diagnostics::status();
		if ( is_wp_error( $status ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $status->get_error_message() ) . '</p></div>';
			return;
		}
		$incidents = isset( $status['incidents'] ) && is_array( $status['incidents'] ) ? $status['incidents'] : array();
		$rejections = isset( $status['mcp_rejections'] ) && is_array( $status['mcp_rejections'] ) ? $status['mcp_rejections'] : array();
		$qm = isset( $status['query_monitor'] ) && is_array( $status['query_monitor'] ) ? $status['query_monitor'] : array();
		$health = isset( $status['wordpress_site_health'] ) && is_array( $status['wordpress_site_health'] ) ? $status['wordpress_site_health'] : array();
		echo '<div class="mad4b-scp-panel"><h2>' . esc_html__( 'Native diagnostics', 'mad4b-site-control-plane' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Read-only status from WordPress Site Health, the existing Query Monitor evidence bridge and a staging-only early PHP fatal recorder. No raw PHP messages, paths, cookies or credentials are displayed.', 'mad4b-site-control-plane' ) . '</p>';
		MAD4B_SCP_Admin_Experience::cards( array(
			array( 'label' => 'Enrolled site identity', 'value' => ! empty( $status['read_only_scope_ready'] ) ? 'verified' : 'not verified', 'state' => ! empty( $status['read_only_scope_ready'] ) ? 'complete' : 'blocked' ),
			array( 'label' => 'Staging paired probe', 'value' => ! empty( $status['paired_probe']['available'] ) ? 'available' : 'not available in this scope', 'state' => ! empty( $status['paired_probe']['available'] ) ? 'complete' : 'pending' ),
			array( 'label' => 'PHP incident recorder', 'value' => isset( $incidents['state'] ) ? (string) $incidents['state'] : 'unavailable', 'state' => ! empty( $incidents['recorder_loaded'] ) ? 'complete' : 'attention' ),
			array( 'label' => 'Captured diagnostic events', 'value' => (string) (int) ( $incidents['count'] ?? 0 ), 'state' => ! empty( $incidents['count'] ) ? 'attention' : 'pending' ),
			array( 'label' => 'Query Monitor bridge', 'value' => ! empty( $qm['existing_collector_bridge_available'] ) ? 'available' : 'not loaded', 'state' => ! empty( $qm['existing_collector_bridge_available'] ) ? 'complete' : 'attention' ),
		) );
		echo '<p><a class="button button-secondary" href="' . esc_url( admin_url( 'site-health.php' ) ) . '">' . esc_html__( 'Open WordPress Site Health', 'mad4b-site-control-plane' ) . '</a> '
			. '<a class="button button-secondary" href="' . esc_url( admin_url( 'plugins.php?s=query-monitor' ) ) . '">' . esc_html__( 'Inspect Query Monitor plugin', 'mad4b-site-control-plane' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Site Health runs its own core tests in WordPress. Query Monitor captures request-specific warnings and DB/HTTP telemetry only when loaded for that request; a missing collector does not prove the plugin is uninstalled.', 'mad4b-site-control-plane' ) . '</p>';
		if ( ! empty( $status['site_profile_staging_enrolled'] ) && ! empty( $status['paired_probe']['available'] ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( MAD4B_SCP_Native_Runtime_Diagnostics::POST_ACTION ) . '">';
			wp_nonce_field( MAD4B_SCP_Native_Runtime_Diagnostics::NONCE_ACTION );
			submit_button( __( 'Check homepage + REST (read-only)', 'mad4b-site-control-plane' ), 'secondary', 'submit', false );
			echo '</form>';
		}
		$timing = $status['runtime_phase_diagnostics'] ?? array();
		if ( ! empty( $timing['available'] ) ) {
			echo '<h3>Native request performance</h3><p>Capture PHP web request timings for ten minutes. Capture is off by default. Phases may overlap; gateway latency is excluded. No request payloads or credentials are retained.</p>';
			echo '<p>' . esc_html( ! empty( $timing['capture_active'] ) ? 'Active until ' . gmdate( 'H:i:s', $timing['capture_until'] ) . ' UTC' : 'Capture inactive' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( MAD4B_SCP_Runtime_Phase_Diagnostics::POST_ACTION ) . '">';
			wp_nonce_field( MAD4B_SCP_Runtime_Phase_Diagnostics::POST_ACTION );
			echo '<button class="button button-secondary" name="capture_mode" value="start">Start capture</button> <button class="button button-secondary" name="capture_mode" value="stop">Stop capture</button></form>';
			echo '<h4>Historical performance comparison</h4><p>Compares matching build, method and HTTP status. Increased durations are investigation candidates, not proven causes. Nested times may overlap.</p><ul>';
			foreach ( $timing['analysis']['families'] ?? array() as $family => $review ) {
				echo '<li>' . esc_html( $family . ': ' . $review['state'] . ' (' . (int) ( $review['baseline_count'] ?? 0 ) . ' comparable prior samples)' );
				foreach ( $review['ranked_increases'] ?? array() as $increase ) echo '<br>' . esc_html( $increase['metric'] . ': +' . $increase['delta_ms'] . ' ms vs median' );
				echo '</li>';
			}
			echo '</ul>';
			echo '<table class="widefat striped"><thead><tr><th>UTC</th><th>Route family</th><th>HTTP</th><th>PHP total (ms)</th><th>Database queries</th><th>Phases (ms)</th></tr></thead><tbody>';
			foreach ( $timing['samples'] as $family => $rows ) {
				foreach ( $rows as $row ) {
					$phases = array();
					foreach ( $row['phases_ms'] as $name => $ms ) $phases[] = $name . ': ' . $ms;
					foreach ( array( 'rest_authentication_ms' => 'REST authentication', 'rest_dispatch_ms' => 'REST dispatch' ) as $key => $label ) if ( null !== ( $row[$key] ?? null ) ) $phases[] = $label . ': ' . $row[$key];
					foreach ( array( 'callback_spans' => 'Callback inclusive', 'observed_db' => 'Observed DB', 'observed_http' => 'Observed HTTP' ) as $key => $label ) {
						foreach ( $row[$key] ?? array() as $owner => $metric ) $phases[] = $label . ' ' . $owner . ': ' . $metric['ms'] . ' ms (' . $metric['count'] . ' observations)';
					}
					echo '<tr><td>' . esc_html( gmdate( 'Y-m-d H:i:s', $row['at'] ) ) . '</td><td>' . esc_html( $family ) . '</td><td>' . esc_html( (string) ( $row['http_status'] ?? 'unknown' ) ) . '</td><td>' . esc_html( (string) ( $row['php_elapsed_ms'] ?? 'unknown' ) ) . '</td><td>' . esc_html( (string) ( $row['db_queries'] ?? 'unknown' ) ) . '</td><td>' . esc_html( implode( ' / ', $phases ) ) . '</td></tr>';
				}
			}
			echo '</tbody></table>';
		}
		$last = MAD4B_SCP_Native_Runtime_Diagnostics::last_local_probe();
		if ( $last ) {
			$summary = array();
			foreach ( array( 'homepage' => 'Homepage', 'rest_root' => 'REST' ) as $route => $label ) {
				$row = isset( $last[ $route ] ) && is_array( $last[ $route ] ) ? $last[ $route ] : array();
				$code = (int) ( $row['http_status'] ?? 0 );
				$class = (string) ( $row['transport_error_class'] ?? '' );
				$display = $label . ' HTTP ' . $code;
				if ( 0 === $code ) $display .= '' !== $class ? ' (' . $class . ')' : ' (no HTTP response)';
				if ( ! empty( $row['elapsed_ms'] ) ) $display .= ' [' . (float) $row['elapsed_ms'] . ' ms]';
				$timing = MAD4B_SCP_HTTP_Probe_Timing::project( $row['network_timing'] ?? array() );
				$parts = array();
				foreach ( array( 'dns_complete_ms' => 'DNS', 'tcp_complete_ms' => 'TCP', 'tls_complete_ms' => 'TLS', 'first_byte_ms' => 'TTFB', 'total_ms' => 'Total' ) as $key => $name ) {
					if ( null !== $timing[ $key ] ) $parts[] = $name . ' ' . $timing[ $key ] . ' ms';
				}
				$display .= $parts ? ' {' . implode( ', ', $parts ) . '}' : ' {network timing unavailable}';
				$summary[] = $display;
			}
			echo '<h3>' . esc_html__( 'Latest local HTTP probe', 'mad4b-site-control-plane' ) . '</h3><p><code>' . esc_html( (string) ( $last['state'] ?? '' ) ) . '</code> '
				. esc_html( implode( ' / ', $summary ) ) . '</p>';
			echo '<p class="description">' . esc_html__( 'HTTP 0 means no HTTP response; its allowlisted transport class is diagnostic evidence, not a confirmed server root cause. Timings are cumulative offsets from the first cURL attempt; missing phases are unmeasured. Transport-internal retries are not separately measured. Same-origin server reachability never proves browser acceptance.', 'mad4b-site-control-plane' ) . '</p>';
		}
		$events = isset( $incidents['events'] ) && is_array( $incidents['events'] ) ? array_slice( $incidents['events'], -12 ) : array();
		if ( $events ) {
			echo '<h3>' . esc_html__( 'Recent sanitized incident metadata', 'mad4b-site-control-plane' ) . '</h3><table class="widefat striped"><thead><tr><th>UTC</th><th>Request</th><th>Component family</th><th>Suspected component</th><th>Kind / Stage</th><th>Ability</th><th>MAD4B source</th><th>Correlation</th><th>PHP error type</th><th>Fingerprint</th></tr></thead><tbody>';
			foreach ( $events as $event ) {
				echo '<tr><td>' . esc_html( gmdate( 'Y-m-d H:i:s', (int) ( $event['last_at'] ?? 0 ) ) ) . '</td><td>' . esc_html( (string) ( $event['request_family'] ?? '' ) )
					. '</td><td>' . esc_html( (string) ( $event['component_family'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $event['suspected_component_slug'] ?? '' ) ) . '</td><td>' . esc_html( (string) ($event['event_kind'] ?? 'fatal') . ' / ' . (string) ($event['stage'] ?? '') )
                    . '</td><td>' . esc_html( (string) ($event['ability_name'] ?? '') )
                    . '</td><td>' . esc_html( (string) ($event['first_party_file'] ?? '') . ':' . (int) ($event['first_party_line'] ?? 0) )
                    . '</td><td><code>' . esc_html( (string) ($event['correlation_id'] ?? '') ) . '</code>'
                    . '</td><td>' . esc_html( (string) ( $event['type'] ?? '' ) )
					. '</td><td><code>' . esc_html( substr( (string) ( $event['incident_fingerprint'] ?? '' ), 0, 12 ) ) . '</code></td></tr>';
			}
			echo '</tbody></table>';
		} else echo '<p>' . esc_html__( 'No incident captured in the bounded journal. This does not prove that PHP or the host has never failed.', 'mad4b-site-control-plane' ) . '</p>';
		// Incident exceptions and ordinary OAuth/transport denials are different
		// journals; absence of either never proves a foreign MCP call did not arrive.
		echo '<h3>' . esc_html__( 'MCP OAuth and transport rejection evidence (Staging only)', 'mad4b-site-control-plane' ) . '</h3>';
		$denials = isset( $rejections['events'] ) && is_array( $rejections['events'] )
			? array_slice( $rejections['events'], -12 ) : array();
		if ( ! empty( $rejections['available'] ) && $denials ) {
			echo '<table class="widefat striped"><thead><tr><th>UTC</th><th>Stage</th><th>HTTP</th><th>Bounded code</th><th>Correlation</th></tr></thead><tbody>';
			foreach ( $denials as $denial ) {
				if ( ! is_array( $denial ) ) continue;
				echo '<tr><td>' . esc_html( gmdate( 'Y-m-d H:i:s', (int) ( $denial['at'] ?? 0 ) ) )
					. '</td><td>' . esc_html( (string) ( $denial['stage'] ?? '' ) )
					. '</td><td>' . esc_html( (string) (int) ( $denial['http_status'] ?? 0 ) )
					. '</td><td><code>' . esc_html( (string) ( $denial['code'] ?? '' ) )
					. '</code></td><td><code>' . esc_html( (string) ( $denial['correlation_id'] ?? '' ) )
					. '</code></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="description">' . esc_html__( 'No bounded OAuth/MCP rejection evidence available. This does not prove that the ChatGPT request did not reach WordPress; pre-WordPress proxy/hosting denials, recorder-unavailable requests and rate-limited events are not captured.', 'mad4b-site-control-plane' ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'A locally registered MCP route is not proof of external OAuth acceptance or JSON-RPC initialize, tools/list, or tools/call success. Correlate these sanitized entries with reverse-proxy and server access logs; do not use this view to change grants.', 'mad4b-site-control-plane' ) . '</p>';
		echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=mad4b-staging-write-owner-review' ) ) . '">' . esc_html__( 'Review exact Write Authority plan (separate owner approval)', 'mad4b-site-control-plane' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Opening this page, reading Query Monitor, or running an HTTP check never approves grants, installs plugins, disables Recovery Mode, or certifies Production.', 'mad4b-site-control-plane' ) . '</p></div>';
	}

	private static function key_value_table( array $values ) {
		echo '<div class="mad4b-scp-table-wrap"><table class="widefat striped"><tbody>';
		foreach ( $values as $key => $value ) {
			if ( is_bool( $value ) ) $display = $value ? 'true' : 'false';
			elseif ( null === $value ) $display = 'null';
			elseif ( is_scalar( $value ) ) $display = (string) $value;
			else $display = wp_json_encode( $value, JSON_UNESCAPED_SLASHES );
			echo '<tr><th style="width:240px"><code>' . esc_html( (string) $key ) . '</code></th><td><code>' . esc_html( (string) $display ) . '</code></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}

// Routes are declared without booting menus or provider lifecycle on frontend requests.
if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry', false ) ) MAD4B_SCP_Admin_Route_Registry::register( MAD4B_SCP_Runtime_Components_Admin_UI::PAGE_SLUG, 'manage_options' );
