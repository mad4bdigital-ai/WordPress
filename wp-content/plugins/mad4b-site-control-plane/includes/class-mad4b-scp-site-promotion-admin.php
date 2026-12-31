<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** wp-admin UI with nonce-protected, manage_options-gated promotion planner actions. */
final class MAD4B_SCP_Site_Promotion_Admin {
	const PAGE_SLUG          = 'mad4b-site-promotion';
	const ACTION_SAVE_PAIR   = 'mad4b_site_promotion_save_pair';
	const ACTION_PROVENANCE  = 'mad4b_site_promotion_validate_provenance';
	const ACTION_PREFLIGHT   = 'mad4b_site_promotion_run_preflight';
	const ACTION_SMOKE       = 'mad4b_site_promotion_eval_smoke';
	const NOTICE_TRANSIENT   = 'mad4b_scp_site_promotion_last_result';

	public static function boot() {
		if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry' ) ) { MAD4B_SCP_Admin_Route_Registry::register( self::PAGE_SLUG, 'manage_options' ); MAD4B_SCP_Admin_Route_Registry::schedule_submenu( array( __CLASS__, 'register_menu' ), 30 ); }
		add_action( 'admin_post_' . self::ACTION_SAVE_PAIR, array( __CLASS__, 'handle_save_pair' ) );
		add_action( 'admin_post_' . self::ACTION_PROVENANCE, array( __CLASS__, 'handle_validate_provenance' ) );
		add_action( 'admin_post_' . self::ACTION_PREFLIGHT, array( __CLASS__, 'handle_run_preflight' ) );
		add_action( 'admin_post_' . self::ACTION_SMOKE, array( __CLASS__, 'handle_eval_smoke' ) );
	}

	public static function actions() {
		return array( self::ACTION_SAVE_PAIR, self::ACTION_PROVENANCE, self::ACTION_PREFLIGHT, self::ACTION_SMOKE );
	}

	public static function register_menu() {
		if ( ! function_exists( 'add_submenu_page' ) ) { return; }
		add_submenu_page( 'mad4b-control-plane', __( 'Site Promotion (Preflight)', 'mad4b-site-control-plane' ), __( 'Site Promotion', 'mad4b-site-control-plane' ), 'manage_options', self::PAGE_SLUG, array( __CLASS__, 'render' ) );
	}

	private static function guard_post( $action ) {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) { wp_die( 'Forbidden', 403 ); }
		check_admin_referer( $action );
	}

	private static function redirect_with_result( $kind, array $result ) {
		if ( function_exists( 'set_transient' ) ) { set_transient( self::NOTICE_TRANSIENT, array( 'kind' => $kind, 'result' => $result ), 300 ); }
		if ( function_exists( 'wp_safe_redirect' ) ) { wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); exit; }
	}

	public static function handle_save_pair() {
		self::guard_post( self::ACTION_SAVE_PAIR );
		$raw = array(
			'pair_id' => wp_unslash( $_POST['pair_id'] ?? '' ), 'label' => wp_unslash( $_POST['label'] ?? '' ),
			'hosting_type' => wp_unslash( $_POST['hosting_type'] ?? 'hostinger' ),
			'source_url' => wp_unslash( $_POST['source_url'] ?? '' ), 'target_url' => wp_unslash( $_POST['target_url'] ?? '' ),
			'source_path' => wp_unslash( $_POST['source_path'] ?? '' ), 'target_path' => wp_unslash( $_POST['target_path'] ?? '' ),
			'wp_config_policy' => 'exclude',
		);
		$res = MAD4B_SCP_Site_Promotion_Registry::validate_pair( $raw );
		if ( $res['ok'] ) {
			$pairs = MAD4B_SCP_Site_Promotion_Registry::list_pairs();
			$pairs[ $res['pair']['pair_id'] ] = $res['pair'];
			update_option( MAD4B_SCP_Site_Promotion_Registry::OPTION, $pairs, false );
			$res['saved'] = true;
		}
		self::redirect_with_result( 'save_pair', $res );
	}

	public static function handle_validate_provenance() {
		self::guard_post( self::ACTION_PROVENANCE );
		$res = MAD4B_SCP_Site_Promotion_Provenance::validate( array(
			'candidate' => wp_unslash( $_POST['candidate'] ?? '' ), 'build' => wp_unslash( $_POST['build'] ?? '' ),
			'source_commit_sha' => wp_unslash( $_POST['source_commit_sha'] ?? '' ), 'archive_sha256' => wp_unslash( $_POST['archive_sha256'] ?? '' ),
		) );
		self::redirect_with_result( 'provenance', $res );
	}

	public static function handle_run_preflight() {
		self::guard_post( self::ACTION_PREFLIGHT );
		$pair_id = sanitize_key( wp_unslash( $_POST['pair_id'] ?? '' ) );
		$pairs   = MAD4B_SCP_Site_Promotion_Registry::list_pairs();
		$pair    = $pairs[ $pair_id ] ?? array();
		$plan    = MAD4B_SCP_Site_Promotion_Controller::build_plan( array(
			'candidate' => wp_unslash( $_POST['candidate'] ?? '' ), 'build' => wp_unslash( $_POST['build'] ?? '' ),
			'source_url' => $pair['source_url'] ?? '', 'target_url' => $pair['target_url'] ?? '',
			'source_path' => $pair['source_path'] ?? '', 'target_path' => $pair['target_path'] ?? '',
		) );
		$plan['snapshot'] = MAD4B_SCP_Site_Promotion_Snapshot::build_commands( $pair['target_path'] ?? '', wp_unslash( $_POST['snapshot_dir'] ?? '' ) );
		$plan['rewrite']  = MAD4B_SCP_Site_Promotion_Rewrite::build_plan( $pair );
		self::redirect_with_result( 'preflight', $plan );
	}

	public static function handle_eval_smoke() {
		self::guard_post( self::ACTION_SMOKE );
		$res = MAD4B_SCP_Site_Promotion_Smoke::evaluate( array(
			'http_status' => (int) ( $_POST['http_status'] ?? 0 ),
			'title_present' => ! empty( $_POST['title_present'] ),
			'fatal_error_count' => (int) ( $_POST['fatal_error_count'] ?? 0 ),
			'staging_url_leaks' => (int) ( $_POST['staging_url_leaks'] ?? 0 ),
			'wpml_ok' => ! empty( $_POST['wpml_ok'] ),
			'opcache_reloaded' => ! empty( $_POST['opcache_reloaded'] ),
		) );
		self::redirect_with_result( 'smoke', $res );
	}

	public static function render() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) { return; }
		$last  = function_exists( 'get_transient' ) ? get_transient( self::NOTICE_TRANSIENT ) : false;
		$pairs = MAD4B_SCP_Site_Promotion_Registry::list_pairs();
		$post  = admin_url( 'admin-post.php' );
		echo '<div class="wrap"><h1>' . esc_html__( 'MAD4B Site Promotion (Staging → Production)', 'mad4b-site-control-plane' ) . '</h1>';
		if ( class_exists( 'MAD4B_SCP_Admin_Experience' ) ) { MAD4B_SCP_Admin_Experience::render_infra_nav( self::PAGE_SLUG ); }
		echo '<p><strong>Read-only governance:</strong> production_policy remains <code>deny</code>; Staging authority never carries to Production.</p>';
		if ( is_array( $last ) ) { echo '<div class="notice notice-info"><pre style="white-space:pre-wrap;max-height:260px;overflow:auto">' . esc_html( wp_json_encode( $last, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre></div>'; }
		echo '<h2>1. Register Staging ↔ Production Pair</h2><form method="post" action="' . esc_url( $post ) . '">';
		wp_nonce_field( self::ACTION_SAVE_PAIR );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SAVE_PAIR ) . '" />';
		echo '<p><input name="pair_id" placeholder="pair_id" required /> <input name="label" placeholder="label" /> <select name="hosting_type"><option value="hostinger">hostinger</option><option value="vps">vps</option></select></p>';
		echo '<p><input name="source_url" placeholder="Source URL" size="35" required /> → <input name="target_url" placeholder="Target URL" size="35" required /></p>';
		echo '<p><input name="source_path" placeholder="/home/.../public_html/staging" size="42" required /> → <input name="target_path" placeholder="/home/.../public_html" size="42" required /></p>';
		echo '<p><button class="button button-primary" type="submit">Save Pair (wp-config excluded)</button></p></form>';
		echo '<h2>2. Run Preflight / Snapshot / Rewrite Plan</h2><form method="post" action="' . esc_url( $post ) . '">';
		wp_nonce_field( self::ACTION_PREFLIGHT );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_PREFLIGHT ) . '" /><select name="pair_id">';
		foreach ( $pairs as $id => $p ) { echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $id ) . '</option>'; }
		echo '</select> <input name="candidate" placeholder="candidate" /> <input name="build" placeholder="build" /> <input name="snapshot_dir" placeholder="/path/to/snapshot" /> ';
		echo '<button class="button" type="submit">Generate Read-Only Plan</button></form>';
		echo '<h2>3. Validate MAD4B-RUNTIME-BUILD Provenance</h2><form method="post" action="' . esc_url( $post ) . '">';
		wp_nonce_field( self::ACTION_PROVENANCE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_PROVENANCE ) . '" />';
		echo '<input name="candidate" placeholder="candidate" required /> <input name="build" placeholder="build" required /> <input name="source_commit_sha" placeholder="40-char commit SHA" size="42" /> <input name="archive_sha256" placeholder="64-char zip sha256" size="42" /> ';
		echo '<button class="button" type="submit">Validate Provenance</button></form>';
		echo '<h2>4. Evaluate Post-Promotion Smoke Gate</h2><form method="post" action="' . esc_url( $post ) . '">';
		wp_nonce_field( self::ACTION_SMOKE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SMOKE ) . '" />';
		echo 'HTTP: <input name="http_status" type="number" value="200" style="width:70px" /> Fatals: <input name="fatal_error_count" type="number" value="0" style="width:60px" /> Staging Leaks: <input name="staging_url_leaks" type="number" value="0" style="width:60px" /> ';
		echo '<label><input type="checkbox" name="title_present" value="1" checked /> Title OK</label> <label><input type="checkbox" name="wpml_ok" value="1" checked /> WPML OK</label> <label><input type="checkbox" name="opcache_reloaded" value="1" checked /> OPcache OK</label> ';
		echo '<button class="button" type="submit">Evaluate Smoke Gate</button></form></div>';
	}
}
