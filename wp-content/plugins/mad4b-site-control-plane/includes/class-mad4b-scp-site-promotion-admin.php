<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read-only wp-admin screen for Staging -> Production promotion preflight & pairs. */
final class MAD4B_SCP_Site_Promotion_Admin {
	const PAGE_SLUG = 'mad4b-site-promotion';
	public static function boot() { add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 45 ); }
	public static function register_menu() {
		if ( ! function_exists( 'add_submenu_page' ) ) { return; }
		add_submenu_page( 'mad4b-control-plane', __( 'Site Promotion (Preflight)', 'mad4b-site-control-plane' ), __( 'Site Promotion', 'mad4b-site-control-plane' ), 'manage_options', self::PAGE_SLUG, array( __CLASS__, 'render' ) );
	}
	public static function render() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) { return; }
		$plan  = MAD4B_SCP_Site_Promotion_Controller::build_plan();
		$pairs = class_exists( 'MAD4B_SCP_Site_Promotion_Registry' ) ? MAD4B_SCP_Site_Promotion_Registry::list_pairs() : array();
		echo '<div class="wrap"><h1>' . esc_html__( 'MAD4B Site Promotion Preflight (Staging → Production)', 'mad4b-site-control-plane' ) . '</h1>';
		echo '<p><strong>Read-only planner:</strong> production_policy remains deny; Staging authority never carries to Production.</p>';
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		echo '<tr><th>Environment</th><td><code>' . esc_html( $plan['environment'] ) . '</code></td></tr>';
		echo '<tr><th>Eligible</th><td><code>' . ( $plan['eligible'] ? 'true' : 'false' ) . '</code></td></tr>';
		echo '<tr><th>Plan Digest (SHA-256)</th><td><code>' . esc_html( $plan['plan_digest'] ) . '</code></td></tr>';
		echo '<tr><th>Configured Pairs</th><td><code>' . esc_html( (string) count( $pairs ) ) . '</code></td></tr>';
		echo '</tbody></table>';
		if ( ! empty( $plan['blockers'] ) ) {
			echo '<h2>Blockers</h2><ul>';
			foreach ( $plan['blockers'] as $b ) { echo '<li><code>' . esc_html( $b['code'] ?? 'blocker' ) . '</code> — ' . esc_html( $b['message'] ?? '' ) . '</li>'; }
			echo '</ul>';
		}
		echo '<h2>Operator Checklist</h2><ol>';
		foreach ( $plan['operator_checklist'] as $step ) { echo '<li><code>' . esc_html( $step ) . '</code></li>'; }
		echo '</ol></div>';
	}
}
