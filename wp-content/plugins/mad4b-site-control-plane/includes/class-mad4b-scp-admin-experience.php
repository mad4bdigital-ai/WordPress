<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Shared, read-only presentation helpers for MAD4B administrator pages. */
final class MAD4B_SCP_Admin_Experience {
	private static $styles_rendered = false;
	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'admin_notices', array( __CLASS__, 'environment_context_notice' ), 1 );
		MAD4B_SCP_Admin_Workspace::boot();
	}

	public static function environment_context() {
		$effective = class_exists( 'MAD4B_SCP_Site_Profile' ) && method_exists( 'MAD4B_SCP_Site_Profile', 'current_environment' )
			? sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() )
			: 'unknown';
		$raw = function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown';
		return array(
			'effective_environment' => '' !== $effective ? $effective : 'unknown',
			'raw_wordpress_environment' => '' !== $raw ? $raw : 'unknown',
			'authority_source' => 'mad4b_site_profile',
			'raw_source' => 'wordpress_environment_type',
			'match' => '' !== $effective && '' !== $raw && hash_equals( $effective, $raw ),
			'authorizing' => false,
		);
	}

	public static function environment_context_notice() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) return;
		$page = sanitize_key( self::query_string( 'page', '', 128 ) );
		if ( 0 !== strpos( $page, 'mad4b-' ) ) return;
		$context = self::environment_context();
		$profile = class_exists( 'MAD4B_SCP_Site_Profile', false ) ? MAD4B_SCP_Site_Profile::status() : array();
		// An explicitly confirmed implicit-Production override is not an
		// unverified environment mismatch. It remains an acceptance advisory.
		$confirmed_default = is_array( $profile )
			&& ! empty( $profile['authority_ready'] )
			&& ! empty( $profile['implicit_nonproduction_override_confirmed'] )
			&& empty( $profile['wordpress_environment_explicit'] )
			&& 'production' === $context['raw_wordpress_environment']
			&& 'staging' === $context['effective_environment'];
		$host_sync_pending = is_array( $profile )
			&& 'host_managed' === ( $profile['environment_sync_mode'] ?? '' )
			&& 'host_aligned' !== ( $profile['environment_sync_state'] ?? '' );
		$warning = $host_sync_pending || ( ! $context['match'] && ! $confirmed_default );
		echo '<div class="notice ' . ( $warning ? 'notice-warning' : 'notice-info' ) . ' mad4b-environment-context"><p><strong>' . esc_html__( 'Environment:', 'mad4b-site-control-plane' ) . '</strong> <code>' . esc_html( $context['effective_environment'] ) . '</code> &middot; ' . esc_html__( 'WordPress setting:', 'mad4b-site-control-plane' ) . ' <code>' . esc_html( $context['raw_wordpress_environment'] ) . '</code>';
		if ( $host_sync_pending ) echo ' &middot; ' . esc_html__( 'Host-Managed Sync is pending or blocked. Apply WordPress environment settings at the trusted Host, then verify a fresh bootstrap before release.', 'mad4b-site-control-plane' );
		elseif ( $confirmed_default ) echo ' &middot; ' . esc_html__( 'Confirmed staging profile; WordPress is using its implicit Production default. Host alignment is advisory, not a new grant.', 'mad4b-site-control-plane' );
		elseif ( $warning ) echo ' &middot; ' . esc_html__( 'The environment differs: verify the exact host and Site Profile before accepting a release.', 'mad4b-site-control-plane' );
		echo '</p></div>';
	}

	/** Query values are strings, never nested arrays or unbounded route input. */
	public static function request_string( array $input, $key, $default = '', $max_length = 4096 ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) || strlen( $input[ $key ] ) > $max_length ) return $default;
		return wp_unslash( $input[ $key ] );
	}

	public static function query_string( $key, $default = '', $max_length = 4096 ) {
		return self::request_string( $_GET, $key, $default, $max_length );
	}

	/** Short-lived action feedback, bound to the current persisted view and actor. */
	public static function notice_receipt( $page, $notice, $binding = '' ) {
		$issued = (string) time();
		return $issued . '.' . self::notice_signature( $issued, $page, $notice, $binding );
	}

	public static function notice_verified( $page, $notice, $binding = '' ) {
		$receipt = self::query_string( 'mad4b_notice_receipt', '', 80 );
		if ( ! preg_match( '/^([0-9]{10})\.([a-f0-9]{64})$/D', $receipt, $parts ) || time() - (int) $parts[1] > 300 || (int) $parts[1] > time() + 5 ) return false;
		return hash_equals( self::notice_signature( $parts[1], $page, $notice, $binding ), $parts[2] );
	}

	private static function notice_signature( $issued, $page, $notice, $binding ) {
		$values = array( 'mad4b.admin-action-notice.v1', $issued, $page, $notice, $binding, get_current_user_id(), wp_get_session_token(), home_url( '/' ) );
		return hash_hmac( 'sha256', wp_json_encode( $values ), wp_salt( 'nonce' ) );
	}

	public static function styles() {
		if ( self::$styles_rendered ) return;
		self::$styles_rendered = true;
		echo '<style>
		.mad4b-scp-admin-page{max-width:1440px}.mad4b-scp-admin-page>p.description{max-width:980px;font-size:14px;line-height:1.6}
		.mad4b-scp-admin-page .nav-tab-wrapper{margin:18px 0 22px;display:flex;flex-wrap:wrap;gap:2px}
		.mad4b-scp-stage-rail{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:18px 0 22px}
		.mad4b-scp-stage{background:#fff;border:1px solid #dcdcde;border-inline-start:4px solid #8c8f94;border-radius:4px;padding:14px 16px;min-height:86px;box-sizing:border-box}
		.mad4b-scp-stage.is-complete{border-inline-start-color:#00a32a}.mad4b-scp-stage.is-attention{border-inline-start-color:#dba617}.mad4b-scp-stage.is-blocked{border-inline-start-color:#d63638}.mad4b-scp-stage.is-pending{border-inline-start-color:#72aee6}
		.mad4b-scp-stage-number{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#646970;font-weight:600}.mad4b-scp-stage-title{display:block;margin-top:4px;font-size:15px;font-weight:600;color:#1d2327}.mad4b-scp-stage-detail{display:block;margin-top:5px;color:#646970;line-height:1.4}.mad4b-scp-stage a{text-decoration:none}
		.mad4b-scp-card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin:18px 0 22px}
		.mad4b-scp-card{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:16px;box-sizing:border-box}.mad4b-scp-card.is-complete{border-top:3px solid #00a32a}.mad4b-scp-card.is-attention{border-top:3px solid #dba617}.mad4b-scp-card.is-blocked{border-top:3px solid #d63638}.mad4b-scp-card.is-pending{border-top:3px solid #72aee6}
		.mad4b-scp-card-label{display:block;color:#646970;font-size:12px;text-transform:uppercase;letter-spacing:.04em}.mad4b-scp-card-value{display:block;margin-top:6px;font-size:20px;line-height:1.2;font-weight:600;color:#1d2327}.mad4b-scp-card-help{display:block;margin-top:7px;color:#646970;line-height:1.45}
		.mad4b-scp-panel{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:18px 20px;margin:18px 0}.mad4b-scp-panel>h2:first-child,.mad4b-scp-panel>h3:first-child{margin-top:0}.mad4b-scp-panel>p:last-child{margin-bottom:0}
		.mad4b-scp-next-step{border-inline-start:4px solid #72aee6}.mad4b-scp-next-step.is-complete{border-inline-start-color:#00a32a}.mad4b-scp-next-step.is-attention{border-inline-start-color:#dba617}.mad4b-scp-next-step.is-blocked{border-inline-start-color:#d63638}
		.mad4b-scp-table-wrap{overflow-x:auto;margin:12px 0 22px}.mad4b-scp-table-wrap table{min-width:760px}.mad4b-scp-admin-page code{overflow-wrap:anywhere}.mad4b-scp-admin-page .widefat th{vertical-align:top}
		.mad4b-scp-muted{color:#646970}.mad4b-scp-section-lead{max-width:980px;color:#50575e;line-height:1.6}
		@media (max-width:782px){.mad4b-scp-admin-page .nav-tab{margin-bottom:4px}.mad4b-scp-stage-rail,.mad4b-scp-card-grid{grid-template-columns:1fr}.mad4b-scp-panel{padding:14px}}
		</style>';
	}

	public static function tabs( $page_slug, array $tabs, $active ) {
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'MAD4B page sections', 'mad4b-site-control-plane' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			$url = add_query_arg( array( 'page' => $page_slug, 'tab' => $slug ), admin_url( 'admin.php' ) );
			echo '<a class="nav-tab ' . ( $active === $slug ? 'nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '" aria-current="' . ( $active === $slug ? 'page' : 'false' ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	public static function stages( array $stages ) {
		echo '<div class="mad4b-scp-stage-rail" aria-label="' . esc_attr__( 'MAD4B staged readiness', 'mad4b-site-control-plane' ) . '">';
		foreach ( $stages as $index => $stage ) {
			$state = isset( $stage['state'] ) && in_array( $stage['state'], array( 'complete', 'attention', 'blocked', 'pending' ), true ) ? $stage['state'] : 'pending';
			$label = isset( $stage['label'] ) ? (string) $stage['label'] : '';
			$detail = isset( $stage['detail'] ) ? (string) $stage['detail'] : '';
			$url = isset( $stage['url'] ) ? (string) $stage['url'] : '';
			echo '<div class="mad4b-scp-stage is-' . esc_attr( $state ) . '">';
			echo '<span class="mad4b-scp-stage-number">' . esc_html( sprintf( __( 'Stage %d', 'mad4b-site-control-plane' ), $index + 1 ) ) . '</span>';
			if ( '' !== $url ) echo '<a href="' . esc_url( $url ) . '">';
			echo '<span class="mad4b-scp-stage-title">' . esc_html( $label ) . '</span>';
			if ( '' !== $url ) echo '</a>';
			if ( '' !== $detail ) echo '<span class="mad4b-scp-stage-detail">' . esc_html( $detail ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
	}

	public static function cards( array $cards ) {
		echo '<div class="mad4b-scp-card-grid">';
		foreach ( $cards as $card ) {
			$state = isset( $card['state'] ) && in_array( $card['state'], array( 'complete', 'attention', 'blocked', 'pending' ), true ) ? $card['state'] : 'pending';
			$label = isset( $card['label'] ) ? (string) $card['label'] : '';
			$value = isset( $card['value'] ) ? (string) $card['value'] : '';
			$help = isset( $card['help'] ) ? (string) $card['help'] : '';
			echo '<div class="mad4b-scp-card is-' . esc_attr( $state ) . '">';
			echo '<span class="mad4b-scp-card-label">' . esc_html( $label ) . '</span>';
			echo '<span class="mad4b-scp-card-value">' . esc_html( $value ) . '</span>';
			if ( '' !== $help ) echo '<span class="mad4b-scp-card-help">' . esc_html( $help ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
	}

	public static function next_step( $title, $message, $state = 'pending', $url = '', $link_label = '' ) {
		$state = in_array( $state, array( 'complete', 'attention', 'blocked', 'pending' ), true ) ? $state : 'pending';
		echo '<div class="mad4b-scp-panel mad4b-scp-next-step is-' . esc_attr( $state ) . '"><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $message ) . '</p>';
		if ( '' !== $url && '' !== $link_label ) echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html( $link_label ) . '</a></p>';
		echo '</div>';
	}

	public static function tab_url( $page_slug, $tab ) {
		return add_query_arg( array( 'page' => $page_slug, 'tab' => $tab ), admin_url( 'admin.php' ) );
	}

	public static function state_from_bool( $ready, $blocked = false ) {
		if ( $ready ) return 'complete';
		return $blocked ? 'blocked' : 'pending';
	}

	/** Missing observations stay distinct from a failed check. */
	public static function observed_state( $value ) {
		if ( true === $value ) return __( 'Ready', 'mad4b-site-control-plane' );
		if ( false === $value ) return __( 'Needs attention', 'mad4b-site-control-plane' );
		return __( 'Not checked', 'mad4b-site-control-plane' );
	}

	public static function infra_nav_groups() {
		return array(
			'site_runtime' => array(
				'label' => __( 'Site & Runtime', 'mad4b-site-control-plane' ),
				'items' => array(
					'mad4b-control-plane-site-profile' => array( 'label' => __( 'Site Profile', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-control-plane-site-profile' ) ),
					'mad4b-runtime-components'         => array( 'label' => __( 'Runtime Components', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-runtime-components' ) ),
					'mad4b-site-promotion'             => array( 'label' => __( 'Site Promotion', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-site-promotion' ) ),
					'mad4b-operational-remediation'    => array( 'label' => __( 'Operational Remediation', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-operational-remediation' ) ),
					'mad4b-adaptive-assets'            => array( 'label' => __( 'Adaptive Assets', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-adaptive-assets' ) ),
				),
			),
			'access' => array(
				'label' => __( 'Access & Connections', 'mad4b-site-control-plane' ),
				'items' => array(
					'mad4b-control-plane-connection' => array( 'label' => __( 'Connection', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-control-plane-connection' ) ),
					'mad4b-provider-connections'     => array( 'label' => __( 'Provider Connections', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-provider-connections' ) ),
					'mad4b-direct-access-profile'    => array( 'label' => __( 'MCP Access Profile', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-direct-access-profile' ) ),
					'mad4b-mcp-principal-mode'       => array( 'label' => __( 'MCP Principal Mode', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-mcp-principal-mode' ) ),
				),
			),
			'security' => array(
				'label' => __( 'Security & Oversight', 'mad4b-site-control-plane' ),
				'items' => array(
					'mad4b-control-plane-security' => array( 'label' => __( 'Security & Forensics', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-control-plane-security' ) ),
					'mad4b-assistant-workspace'    => array( 'label' => __( 'Assistant Review', 'mad4b-site-control-plane' ), 'url' => admin_url( 'admin.php?page=mad4b-assistant-workspace' ) ),
				),
			),
		);
	}

	public static function render_infra_nav( $active = '' ) {
		$groups = self::infra_nav_groups();
		echo '<div class="mad4b-infra-nav" role="navigation" aria-label="' . esc_attr__( 'Infrastructure and Governance sections', 'mad4b-site-control-plane' ) . '" style="margin:12px 0 16px;padding:8px 10px;background:#f0f6fc;border:1px solid #9ec5e6;border-radius:4px;display:flex;flex-direction:column;gap:6px;">';
		foreach ( $groups as $group_key => $group ) {
			$group_active = isset( $group['items'][ $active ] );
			echo '<div class="mad4b-infra-nav-group" data-group="' . esc_attr( $group_key ) . '" style="display:flex;flex-wrap:wrap;align-items:center;gap:4px;">';
			echo '<span style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:' . ( $group_active ? '#0a4b78' : '#50575e' ) . ';min-width:154px;">' . esc_html( $group['label'] ) . '</span>';
			foreach ( $group['items'] as $key => $item ) {
				$is_active = ( $active === $key );
				$style     = $is_active
					? 'padding:3px 8px;border-radius:3px;font-size:12px;font-weight:600;text-decoration:none;background:#0a4b78;color:#fff;'
					: 'padding:3px 8px;border-radius:3px;font-size:12px;text-decoration:none;background:#fff;color:#1d2327;border:1px solid #c3c4c7;';
				$current   = $is_active ? ' aria-current="page"' : '';
				echo '<a class="mad4b-infra-link' . ( $is_active ? ' nav-tab-active' : '' ) . '"' . $current . ' style="' . esc_attr( $style ) . '" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';
	}
}
