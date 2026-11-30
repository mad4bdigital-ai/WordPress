<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/** Inspect native settings and module declarations without activating providers. */
final class MAD4B_SCP_JetEngine_Settings_Intelligence {
	private static function hash_value( $v ) { return hash( 'sha256', serialize( $v ) ); }
	private static function allowed() { return current_user_can( 'manage_options' ) && function_exists( 'jet_engine' ); }
	public static function discover() {
		if ( ! self::allowed() ) return new WP_Error( 'settings_access_denied', 'Administrator required.' );
		$j = jet_engine(); $m = $j->modules; $s = $j->misc_settings;
		$level = ob_get_level(); ob_start();
		try { $s->print_template(); $html = ob_get_contents(); }
		finally { while ( ob_get_level() > $level ) ob_end_clean(); }
		$controls = array();
		preg_match_all( '/<cx-vui-(select|switcher)\b[^>]*>/s', $html, $tags );
		foreach ( $tags[0] as $tag ) {
			if ( ! preg_match( "/updateMiscSettings\\(\\s*\\\$event,\\s*'([a-zA-Z0-9_-]+)'\\s*\\)/", $tag, $match ) ) continue;
			$key = $match[1]; $d = array( 'boolean' => in_array( $key, $s->get_boolean_keys(), true ), 'reload' => in_array( $key, $s->get_reload_keys(), true ), 'protected' => in_array( $key, array( 'enable_mcp_server', 'enable_features_api' ), true ) );
			if ( preg_match( '/:options-list="([^"]*)"/s', $tag, $options ) ) {
				preg_match_all( "/value:\\s*'([^']*)'/", $options[1], $vals ); $d['options'] = $vals[1];
			}
			if ( preg_match( '/v-if="([^"]*)"/', $tag, $condition ) ) $d['condition'] = $condition[1];
			$controls[$key] = $d;
		}
		ksort( $controls ); $modules = array();
		$configured = $m->get_active_modules();
		foreach ( array( 'internal', 'external' ) as $kind ) foreach ( $m->get_all_modules_for_js( false, $kind ) as $row ) {
			$id = $row['value'];
			$modules[$id] = array( 'kind' => $kind, 'plugin_active' => 'external' === $kind ? (bool) $row['is_related_plugin_active'] : null, 'configured' => in_array( $id, $configured, true ), 'loaded' => $m->is_module_active( $id ), 'builders' => array( 'elementor' => (bool) $row['isElementor'], 'blocks' => (bool) $row['isBlocks'], 'bricks' => (bool) $row['isBricks'], 'divi' => (bool) $row['isDivi'] ) );
		}
		ksort( $modules ); $contract = $modules;
		foreach ( $contract as &$module ) { unset( $module['configured'], $module['loaded'] ); } unset( $module );
		$raw = get_option( 'jet-engine-misc-settings', array() ); $active = get_option( $m->option_name, array() );
		return array( 'controls' => $controls, 'stored_setting_keys' => is_array( $raw ) ? array_keys( $raw ) : array(), 'native_boolean_keys' => $s->get_boolean_keys(), 'modules' => $modules, 'unresolved_active_modules' => array_values( array_diff( $configured, array_keys( $modules ) ) ), 'schema_sha256' => self::hash_value( array( $controls, $contract ) ), 'settings_sha256' => self::hash_value( $raw ), 'modules_sha256' => self::hash_value( $active ), 'write_qualified' => false );
	}
	public static function plan( array $i, $internal = false ) {
		$s = self::discover(); if ( is_wp_error( $s ) ) return $s;
		$family = $i['family'] ?? ''; $key = $i['key'] ?? ''; $value = $i['value'] ?? null;
		if ( ! in_array( $family, array( 'settings', 'modules' ), true ) || ! is_string( $key ) ) return new WP_Error( 'settings_identity_invalid', 'Exact setting or module required.' );
		foreach ( array( 'schema_sha256' => $s['schema_sha256'], 'expected_sha256' => $s[$family . '_sha256'] ) as $k => $sha ) if ( ! is_string( $i[$k] ?? null ) || ! hash_equals( $sha, $i[$k] ) ) return new WP_Error( 'settings_stale', 'Refresh schema and current definition.' );
		$option = 'settings' === $family ? 'jet-engine-misc-settings' : jet_engine()->modules->option_name;
		$before = get_option( $option, array() ); if ( ! is_array( $before ) ) return new WP_Error( 'settings_storage_invalid', 'Native option must be an array.' );
		$after = $before;
		if ( 'settings' === $family ) {
			$d = $s['controls'][$key] ?? null;
			if ( ! is_array( $d ) || $d['protected'] || isset( $d['condition'] ) ) return new WP_Error( 'settings_control_unqualified', 'Protected or unknown setting requires separate qualification.' );
			if ( $d['boolean'] ? ! is_bool( $value ) : ! isset( $d['options'] ) || ! in_array( $value, $d['options'], true ) ) return new WP_Error( 'settings_value_invalid', 'Native option value required.' );
			$after[$key] = $value;
		} else {
			$d = $s['modules'][$key] ?? null;
			if ( ! is_array( $d ) || ! is_bool( $value ) || ( $value && 'external' === $d['kind'] && ! $d['plugin_active'] ) ) return new WP_Error( 'module_unqualified', 'Registered module and installed dependency required.' );
			if ( array_filter( array_keys( $before ), static fn($k) => ! is_int($k) || $k < 0 ) || array_filter( $before, static fn($v) => ! is_string($v) || in_array($v,array('true','false'),true) ) || count(array_unique($before)) !== count($before) ) return new WP_Error( 'module_legacy_storage', 'Legacy or ambiguous active list requires migration.' );
			$index = array_search( $key, $before, true );
			if ( $value && false === $index ) $after[] = $key;
			if ( ! $value && false !== $index ) unset( $after[$index] );
		}
		$p = array( 'family' => $family, 'key' => $key, 'schema_sha256' => $s['schema_sha256'], 'definition_sha256' => $s[$family . '_sha256'], 'candidate_sha256' => self::hash_value( $after ), 'changed' => $after !== $before, 'requires_fresh_runtime_verification' => true, 'write_qualified' => false );
		$p['plan_sha256'] = self::hash_value( $p );
		return $internal ? array( 'plan' => $p, 'option' => $option, 'before' => $before, 'after' => $after ) : $p;
	}
}
