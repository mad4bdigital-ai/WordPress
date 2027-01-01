<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Stable IDs/order and generic primitives; provider names never select UI code. */
final class MAD4B_SCP_Search_Experience {
	const PAGE_SLUG = 'mad4b-search-intelligence';
	const MENU_PRIORITY = 20;
	public static function model( $profile, array $providers, array $jobs, array $views, $inventory_ready = true ) {
		$state = $profile ? ( ! empty( $profile['enabled'] ) ? 'READY' : 'PROFILE_DRAFTED' ) : 'UNCONFIGURED';
		$blockers = array(); $healthy = 0; $budgeted = 0; $fresh = 0;
		foreach ( $providers as $d ) {
			$allowed = ! isset( $d['profile_allowed'] ) || $d['profile_allowed'];
			if ( $allowed && ! empty( $d['certified'] ) && ! empty( $d['active'] ) && ( ! isset( $d['health']['breaker_state'] ) || 'closed' === $d['health']['breaker_state'] ) ) ++$healthy;
			if ( $allowed && ! empty( $d['usage']['remaining'] ) && isset( $d['usage']['reset_at'] ) && $d['usage']['reset_at'] > time() && ( ! isset( $d['budget_admissible'] ) || $d['budget_admissible'] ) ) ++$budgeted;
		}
		foreach ( $views as $view ) if ( ! empty( $view['captured_at'] ) && $view['captured_at'] > time() - ( $profile ? $profile['refresh_policy']['max_seconds'] : 86400 ) ) ++$fresh;
		if ( $profile && $profile['enabled'] ) {
			$state = $views ? ( $fresh ? 'ACTIVE' : 'EVIDENCE_STALE' ) : ( $jobs ? 'BASELINING' : 'READY' );
			if ( ! $inventory_ready && ! $jobs && ! $views ) $state = 'DISCOVERING';
			if ( ! $healthy ) { $state = 'DEGRADED_PROVIDER'; $blockers[] = 'No currently certified active provider; existing evidence remains available within its retention policy.'; }
			elseif ( ! $budgeted || ! empty( $profile['provider_policy']['freeze_spend'] ) ) { $state = 'DEGRADED_BUDGET'; $blockers[] = 'Provider allowance is exhausted, unknown or spend is frozen.'; }
			foreach ( $jobs as $job ) {
				if ( ! empty( $job['plan']['profile_id'] ) && $job['plan']['profile_id'] !== $profile['profile_id'] ) continue;
				if ( isset( $job['plan']['profile_revision'] ) && $job['plan']['profile_revision'] !== $profile['revision'] && 'COMPLETE' !== $job['state'] ) { $state = 'PROFILE_DRIFT'; $blockers[] = 'An outstanding job references a previous profile revision.'; }
				if ( in_array( $job['state'], array( 'RECONCILIATION_REQUIRED', 'PROVIDER_ENTERED' ), true ) ) { $state = 'RECONCILIATION_REQUIRED'; $blockers[] = 'An external effect needs reconciliation before another request.'; }
			}
		}
		$p = MAD4B_SCP_Search_Context::policy(); $sections = array();
		$available = array( 'overview' => true, 'diagnostics' => true, 'markets' => $profile && $profile['markets'], 'languages' => $profile && $profile['language_policy']['desired'], 'surfaces' => (bool) $profile, 'targets' => (bool) $profile, 'serp' => (bool) $views, 'competitors' => (bool) $views, 'archives' => $profile && ! empty( $profile['surface_policy'] ), 'experiments' => $profile && ! empty( $profile['experiment_policy'] ), 'budgets' => (bool) $profile, 'providers' => (bool) $providers );
		foreach ( $p['section_order'] as $order => $id ) if ( ! empty( $available[ $id ] ) ) $sections[] = array( 'id' => $id, 'order' => $order, 'label' => ucfirst( $id ), 'primitive' => in_array( $id, array( 'overview', 'diagnostics' ), true ) ? 'STATUS_CARD' : 'TABLE', 'url' => admin_url( 'admin.php?page=mad4b-search-intelligence&section=' . rawurlencode( $id ) ) );
		return array( 'contract' => 'mad4b.search-experience-model.v1', 'state' => $state, 'headline' => str_replace( '_', ' ', $state ), 'metrics' => array( array( 'id' => 'fresh_observations', 'value' => $fresh, 'scope' => 'bounded_current_page' ), array( 'id' => 'provider_count', 'value' => count( $providers ) ), array( 'id' => 'pending_jobs', 'value' => count( $jobs ), 'scope' => 'bounded_current_page' ) ), 'blockers' => array_values( array_unique( $blockers ) ), 'opportunities' => array(), 'recommended_actions' => array( $profile ? 'Review the observation cohort and its exact plan before capture.' : 'Create a search profile; markets and desired languages are independent of Site Profile.' ), 'sections' => $sections, 'reason_chain' => array( 'profile state', 'certified capabilities', 'known allowance', 'evidence freshness', 'outstanding job reconciliation' ), 'historical_intelligence_usable' => (bool) $views, 'authorizing' => false );
	}
	public static function boot() {
		// Register after the MAD4B parent menu (default priority 10). Registering
		// this submenu first can make WordPress derive a different plugin-page hook
		// before the parent exists, causing admin.php?page=... to fail with the
		// generic core "not allowed" screen even for an authorized administrator.
		MAD4B_SCP_Admin_Route_Registry::schedule_submenu( array( __CLASS__, 'menu' ), self::MENU_PRIORITY );
		add_action( 'admin_post_mad4b_search_control', array( __CLASS__, 'control_post' ) );
	}
	public static function menu() { add_submenu_page( 'mad4b-control-plane', 'Search Intelligence', 'Search Intelligence', 'manage_options', self::PAGE_SLUG, array( __CLASS__, 'render' ) ); }
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) || ! MAD4B_SCP_Policy::can_read() ) return;
		$id = MAD4B_SCP_Search_Profile_Admin::selected_id();
		$model = MAD4B_SCP_Search_Runtime::status( array( 'profile_id' => $id ) );
		MAD4B_SCP_Admin_Experience::styles();
		echo '<div class="wrap mad4b-scp-admin-page"><h1>' . esc_html__( 'Search Intelligence', 'mad4b-site-control-plane' ) . '</h1>';
		if ( class_exists( 'MAD4B_SCP_Dynamic_Enrichment_Rules' ) ) { MAD4B_SCP_Dynamic_Enrichment_Rules::render_suite_nav( self::PAGE_SLUG ); }
		echo '<p class="description">' . esc_html__( 'Configure a paused profile, connect a provider and review the budget before capturing search observations.', 'mad4b-site-control-plane' ) . '</p>';
		echo '<p><a class="button button-secondary" href="' . esc_url( MAD4B_SCP_Admin_Workspace::link( self::PAGE_SLUG, array( 'section' => 'providers', 'profile_id' => $id ), 'search-providers' ) ) . '">' . esc_html__( 'Add or manage search API credentials', 'mad4b-site-control-plane' ) . '</a></p>';
		MAD4B_SCP_Search_Profile_Admin::render( $id );
		if ( is_wp_error( $model ) ) { echo '<p>' . esc_html( $model->get_error_message() ) . '</p></div>'; return; }
		$section = sanitize_key( MAD4B_SCP_Admin_Experience::query_string( 'section', 'overview', 96 ) );
		if ( ! in_array( $section, MAD4B_SCP_Search_Context::policy()['section_order'], true ) ) $section = 'overview';
		echo '<h2>' . esc_html( $model['headline'] ) . '</h2><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Search Intelligence sections', 'mad4b-site-control-plane' ) . '">';
		foreach ( $model['sections'] as $s ) echo '<a class="nav-tab' . ( $section === $s['id'] ? ' nav-tab-active' : '' ) . '"' . ( $section === $s['id'] ? ' aria-current="page"' : '' ) . ' href="' . esc_url( add_query_arg( 'profile_id', $id, $s['url'] ) ) . '">' . esc_html( $s['label'] ) . '</a>';
		echo '</nav>';
		foreach ( $model['blockers'] as $blocker ) echo '<div class="notice notice-warning"><p>' . esc_html( $blocker ) . '</p></div>';
		echo '<table class="widefat"><caption>Current search state</caption><thead><tr><th scope="col">Metric</th><th scope="col">Value</th></tr></thead><tbody>';
		foreach ( $model['metrics'] as $m ) echo '<tr><th scope="row">' . esc_html( str_replace( '_', ' ', $m['id'] ) ) . '</th><td>' . esc_html( (string) $m['value'] ) . '</td></tr>';
		echo '</tbody></table>';
		foreach ( $model['recommended_actions'] as $a ) echo '<p>' . esc_html( $a ) . '</p>';
		// Connection setup is useful before the first profile exists.
		if ( 'providers' === $section || ! $id ) MAD4B_SCP_Search_Provider_Connections::render( $id );
		if ( $id ) {
			$rows = self::section_rows( $id, $section );
			echo '<h2 id="search-' . esc_attr( $section ) . '">' . esc_html( ucfirst( $section ) ) . '</h2><table class="widefat striped"><thead><tr><th scope="col">Item</th><th scope="col">State or evidence</th></tr></thead><tbody>';
			foreach ( $rows as $row ) echo '<tr><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['value'] ) . '</td></tr>';
			echo '</tbody></table>';
		}
		$control_profile = $id ? MAD4B_SCP_Search_Context::profile( $id ) : null;
		if ( $id && MAD4B_SCP_Search_Runtime::can_configure() && is_array( $control_profile ) && isset( $control_profile['revision'] ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_search_control"><input type="hidden" name="profile_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="expected_revision" value="' . esc_attr( (string) $control_profile['revision'] ) . '">';
			wp_nonce_field( 'mad4b_search_control' );
			echo '<label for="mad4b-search-control">Operator control</label> <select id="mad4b-search-control" name="control">';
			foreach ( array( 'disable_provider' => 'Disable provider', 'enable_provider' => 'Enable provider', 'pin' => 'Pin target', 'unpin' => 'Unpin target', 'mute' => 'Mute target', 'unmute' => 'Unmute target', 'refresh' => 'Request refresh' ) as $value => $label ) echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
			echo '</select> <label for="mad4b-search-control-provider">Search provider</label> <select id="mad4b-search-control-provider" name="provider_id"><option value="">Select provider when applicable</option>';
			foreach ( MAD4B_SCP_Search_Providers::adapters() as $provider_id => $adapter ) {
				echo '<option value="' . esc_attr( $provider_id ) . '">' . esc_html( $provider_id ) . '</option>';
			}
			echo '</select> <details><summary>Advanced target control</summary><p>Only target pin, mute, unmute and refresh operations require an exact target ID. No target is selected automatically.</p><label>Target ID <input name="target_id" maxlength="64"></label></details> ';
			submit_button( 'Apply control', 'secondary', 'submit', false ); echo '</form>';
		}
		echo '</div>';
	}
	public static function control( array $input ) {
		if ( ! MAD4B_SCP_Search_Runtime::can_configure() ) return MAD4B_SCP_Search_Contracts::error( 'configuration_unauthorized' );
		$id = isset( $input['profile_id'] ) ? $input['profile_id'] : ''; $control = isset( $input['control'] ) ? $input['control'] : '';
		$p = MAD4B_SCP_Search_Context::profile( $id ); if ( is_wp_error( $p ) ) return $p;
		if ( in_array( $control, array( 'pause', 'resume', 'freeze_spend', 'unfreeze_spend', 'disable_provider', 'enable_provider' ), true ) ) {
			// State changes are built by the typed domain lane, never via the
			// generic profile_apply API. The domain validates the revision,
			// reconstructs persisted fields and fences reentrant control.
			$result = MAD4B_SCP_Search_Context::control_transition( $input );
			if ( is_wp_error( $result ) ) return $result;
			$verify = MAD4B_SCP_Search_Context::verify( array( 'profile_id' => $id ) );
			$quarantined_safe = ! empty( $result['safe_control_identity_quarantined'] ) && in_array( $control, array( 'pause', 'freeze_spend', 'disable_provider' ), true );
			if ( is_wp_error( $verify ) || ( empty( $verify['valid'] ) && ! $quarantined_safe ) || ! isset( $verify['profile_sha256'], $result['profile']['profile_sha256'] ) || ! hash_equals( (string) $result['profile']['profile_sha256'], (string) $verify['profile_sha256'] ) ) return MAD4B_SCP_Search_Contracts::error( 'search_control_readback_failed' );
			if ( 'pause' === $control && ! empty( $result['profile']['enabled'] ) ) return MAD4B_SCP_Search_Contracts::error( 'search_control_readback_failed' );
			if ( 'resume' === $control && empty( $result['profile']['enabled'] ) ) return MAD4B_SCP_Search_Contracts::error( 'search_control_readback_failed' );
			if ( 'freeze_spend' === $control && empty( $result['profile']['provider_policy']['freeze_spend'] ) ) return MAD4B_SCP_Search_Contracts::error( 'search_control_readback_failed' );
			if ( 'unfreeze_spend' === $control && ! empty( $result['profile']['provider_policy']['freeze_spend'] ) ) return MAD4B_SCP_Search_Contracts::error( 'search_control_readback_failed' );
			$result['control_readback_verified'] = true;
			$result['control'] = $control;
			return $result;
		}
		if ( in_array( $control, array( 'pin', 'unpin', 'mute', 'unmute', 'refresh' ), true ) && ! empty( $input['target_id'] ) ) {
			$row = MAD4B_SCP_Search_Store::read( 'target', $input['target_id'] );
			if ( ! is_array( $row ) || $row['target']['profile_id'] !== $id ) return MAD4B_SCP_Search_Contracts::error( 'target_profile_mismatch' );
			$next = $row; if ( 'pin' === $control || 'unpin' === $control ) $next['pinned'] = 'pin' === $control; if ( 'mute' === $control || 'unmute' === $control ) $next['muted'] = 'mute' === $control; if ( 'refresh' === $control ) $next['refresh_requested_at'] = time();
			return MAD4B_SCP_Search_Store::cas( 'target', $input['target_id'], $row, $next, 'OPERATOR_' . strtoupper( $control ) );
		}
		return MAD4B_SCP_Search_Contracts::error( 'control_invalid' );
	}
	public static function section_rows( $profile_id, $section ) {
		$p = MAD4B_SCP_Search_Context::profile( $profile_id ); if ( is_wp_error( $p ) ) return array();
		$out = array();
		if ( 'markets' === $section ) foreach ( $p['markets'] as $m ) $out[] = array( 'label' => $m['id'], 'value' => $m['country'] );
		elseif ( 'languages' === $section ) foreach ( MAD4B_SCP_Search_Surfaces::languages() as $id => $l ) $out[] = array( 'label' => $id, 'value' => $l['conflicting'] ? 'Requires reconciliation' : ( $l['active'] ? 'Live; owned surfaces: ' . $l['owned_count'] : 'Inactive' ) );
		elseif ( 'providers' === $section || 'budgets' === $section ) foreach ( MAD4B_SCP_Search_Providers::adapters() as $id => $a ) {
			$d = $a->descriptor(); $b = MAD4B_SCP_Search_Budgets::status( isset( $d['account_id'] ) ? $d['account_id'] : '' );
			$out[] = array( 'label' => $id, 'value' => 'budgets' === $section ? ( is_array( $b ) ? $b['authority_scope'] . '; remaining: ' . $b['remaining'] : 'Allowance requires observed usage evidence' ) : ( empty( $d['certified'] ) ? 'Certification required' : ( empty( $d['active'] ) ? 'Inactive' : 'Certified generation: ' . $d['certification_generation'] ) ) );
		} elseif ( 'targets' === $section ) {
			$cohort = MAD4B_SCP_Search_Runtime::cohort( array( 'profile_id' => $profile_id, 'limit' => 20 ) );
			if ( ! is_wp_error( $cohort ) ) { foreach ( $cohort['selected'] as $r ) $out[] = array( 'label' => $r['target']['normalized_query'], 'value' => 'Priority: ' . $r['decision']['effective_priority'] . '; refresh: ' . $r['decision']['refresh_seconds'] . 's; market: ' . $r['target']['market'] . '; language: ' . $r['target']['language'] ); foreach ( $cohort['excluded'] as $r ) $out[] = array( 'label' => $r['target_id'], 'value' => $r['reason'] ); }
		} else {
			$kinds = array( 'surfaces' => 'surface', 'archives' => 'surface', 'serp' => 'current', 'competitors' => 'signal', 'experiments' => 'experiment', 'diagnostics' => 'job', 'overview' => 'current' );
			$rows = MAD4B_SCP_Search_Store::list_rows( isset( $kinds[ $section ] ) ? $kinds[ $section ] : 'current', '', 50 );
			if ( is_array( $rows ) ) foreach ( $rows['items'] as $r ) {
				if ( isset( $r['surface'] ) ) { if ( 'archives' === $section && false === strpos( $r['surface']['surface_type'], 'ARCHIVE' ) ) continue; $out[] = array( 'label' => $r['surface']['public_url'], 'value' => $r['surface']['surface_type'] . '; ' . $r['surface']['language'] . '; ' . $r['surface']['eligibility']['effective'] ); }
				elseif ( isset( $r['state'], $r['plan']['profile_id'] ) && $r['plan']['profile_id'] === $profile_id ) $out[] = array( 'label' => $r['job_id'], 'value' => $r['state'] );
				elseif ( isset( $r['snapshot_id'], $r['profile_id'] ) && $r['profile_id'] === $profile_id && ! is_wp_error( MAD4B_SCP_Search_Store::evidence( 'snapshot', $r['snapshot_id'] ) ) ) $out[] = array( 'label' => $r['snapshot_id'], 'value' => gmdate( 'c', $r['captured_at'] ) );
				elseif ( isset( $r['payload'] ) && ( ! isset( $r['payload']['valid_until'] ) || $r['payload']['valid_until'] > time() ) ) { $v = $r['payload']; if ( 'signal' === ( isset( $kinds[ $section ] ) ? $kinds[ $section ] : '' ) && false === strpos( $v['family'], 'competitor' ) ) continue; $out[] = array( 'label' => isset( $v['family'] ) ? $v['family'] : $v['experiment_id'], 'value' => isset( $v['confidence'] ) ? 'Confidence: ' . $v['confidence'] : 'Observation windows bound to verified content/SEO change' ); }
			}
		}
		return $out ? $out : array( array( 'label' => 'Observation state', 'value' => 'No matching evidence on this bounded page.' ) );
	}
	public static function control_post() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) wp_die( 'POST required.', '', array( 'response' => 405 ) );
		check_admin_referer( 'mad4b_search_control' );
		$args = array();
		foreach ( array( 'profile_id', 'control', 'provider_id', 'target_id', 'confirmation', 'expected_revision' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && ( ! is_string( $_POST[ $key ] ) || strlen( $_POST[ $key ] ) > 96 ) ) wp_die( 'Invalid control input.', '', array( 'response' => 422 ) );
			$args[ $key ] = MAD4B_SCP_Admin_Experience::request_string( $_POST, $key, '', 96 );
		}
		if ( '' !== $args['expected_revision'] && ! preg_match( '/^(0|[1-9][0-9]{0,8})$/D', $args['expected_revision'] ) ) wp_die( 'Invalid control revision.', '', array( 'response' => 422 ) );
		if ( '' !== $args['expected_revision'] ) $args['expected_revision'] = (int) $args['expected_revision'];
		$confirmations = array( 'resume' => 'RESUME SEARCH OBSERVATIONS', 'unfreeze_spend' => 'UNFREEZE SEARCH SPEND' );
		if ( isset( $confirmations[ $args['control'] ] ) && ! hash_equals( $confirmations[ $args['control'] ], $args['confirmation'] ) ) wp_die( 'Explicit confirmation is required for this Search control.', '', array( 'response' => 422 ) );
		$result = self::control( $args );
		if ( is_wp_error( $result ) ) wp_die( esc_html( $result->get_error_message() ) );
		wp_safe_redirect( admin_url( 'admin.php?page=mad4b-search-intelligence&profile_id=' . rawurlencode( $args['profile_id'] ) ) ); exit;
	}
}

// Routes are declared without booting menus or provider lifecycle on frontend requests.
if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry', false ) ) MAD4B_SCP_Admin_Route_Registry::register( MAD4B_SCP_Search_Experience::PAGE_SLUG, 'manage_options' );
