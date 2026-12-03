<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/../class-mad4b-scp-elementor-control-discovery.php';

/** Read-only discovery of listing design definitions, never renders a listing or executes a query. */
final class MAD4B_SCP_Listing_Intelligence {
	private static function hash_value( $v ) { return hash( 'sha256', serialize( $v ) ); }
	private static function permitted() { return current_user_can( 'manage_options' ) && function_exists( 'jet_engine' ) && isset( jet_engine()->listings->post_type ); }
	public static function discover() {
		if ( ! self::permitted() ) return new WP_Error( 'listing_access_denied', 'Native listing administrator required.' );
		$l = jet_engine()->listings;
		$widgets = array(); $tags = array(); $elements = array();
		if ( class_exists( '\\Elementor\\Plugin', false ) ) {
			$e = \Elementor\Plugin::$instance;
			if ( isset( $e->widgets_manager ) ) $widgets = array_keys( $e->widgets_manager->get_widget_types() );
			if ( isset( $e->elements_manager ) ) $elements = array_keys( $e->elements_manager->get_element_types() );
			if ( isset( $e->dynamic_tags ) && is_callable( array( $e->dynamic_tags, 'get_tags' ) ) ) $tags = array_keys( $e->dynamic_tags->get_tags() );
		}
		sort( $widgets, SORT_STRING ); sort( $tags, SORT_STRING ); sort( $elements, SORT_STRING );
		$s = array( 'sources' => $l->post_type->get_listing_item_sources(), 'views' => $l->post_type->get_listing_views(), 'component_control_types' => isset( $l->components ) ? $l->components->get_supported_control_types() : array(), 'elementor_widgets' => $widgets, 'elementor_structural_elements' => $elements, 'elementor_dynamic_tags' => $tags, 'block_types' => array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) );
		$s['schema_sha256'] = self::hash_value( $s );
		$s['write_qualified'] = false;
		return $s;
	}
	/** Discover declared controls from the installed widget, never instantiate arbitrary class names. */
	public static function widget_schema( array $input ) {
		if ( ! self::permitted() ) return new WP_Error( 'listing_access_denied', 'Native listing administrator required.' );
		$type = $input['widget_type'] ?? '';
		if ( ! is_string( $type ) || ! class_exists( '\\Elementor\\Plugin', false ) ) return new WP_Error( 'listing_widget_unavailable', 'Native widget registry unavailable.' );
		$plugin = \Elementor\Plugin::$instance;
		$widget = null;
		$kind = 'widget';
		try {
			$manager = $plugin->widgets_manager ?? null;
			$widgets = is_callable( array( $manager, 'get_widget_types' ) ) ? $manager->get_widget_types() : null;
			if ( ! is_array( $widgets ) ) return new WP_Error( 'listing_widget_unavailable', 'Native widget registry unavailable.' );
			$widget = $widgets[$type] ?? null;
			if ( ! $widget ) {
				$manager = $plugin->elements_manager ?? null;
				$elements = is_callable( array( $manager, 'get_element_types' ) ) ? $manager->get_element_types() : null;
				if ( ! is_array( $elements ) ) return new WP_Error( 'listing_widget_unavailable', 'Native element registry unavailable.' );
				$widget = $elements[$type] ?? null;
				$kind = 'structural_element';
			}
		} catch ( Throwable $e ) {
			return new WP_Error( 'listing_widget_unavailable', 'Native widget or element registry could not be read.' );
		}
		if ( ! is_object( $widget ) || ! is_callable( array( $widget, 'get_controls' ) ) ) return new WP_Error( 'listing_widget_unavailable', 'Exact registered widget required.' );
		$items = array();
		try {
			$definitions = MAD4B_SCP_Elementor_Control_Discovery::definitions($widget);
		} catch ( Throwable $e ) {
			return new WP_Error( 'listing_widget_unavailable', 'Native control definitions could not be read.' );
		}
		foreach ( $definitions as $key => $control ) {
			if ( ! is_array( $control ) || ! in_array( $key, self::key_names( array( $key => true ) ), true ) ) continue;
			$items[$key] = array( 'type' => $control['type'] ?? '', 'conditional' => isset( $control['condition'] ) || isset( $control['conditions'] ), 'responsive' => MAD4B_SCP_Elementor_Control_Discovery::responsive($control), 'dynamic' => ! empty( $control['dynamic']['active'] ), 'has_default' => array_key_exists( 'default', $control ) );
		}
		ksort( $items, SORT_STRING );
		return array( 'widget_type' => $type, 'kind' => $kind, 'controls' => $items, 'schema_sha256' => self::hash_value( array( $type, $kind, $items ) ), 'write_qualified' => false );
	}
	private static function resolve( $id ) {
		if ( ! self::permitted() ) return new WP_Error( 'listing_access_denied', 'Native listing administrator required.' );
		if ( ! is_int( $id ) || $id < 1 ) return new WP_Error( 'listing_identity_invalid', 'Exact listing post ID required.' );
		$p = get_post( $id );
		if ( ! $p || $p->post_type !== jet_engine()->listings->post_type->slug() || ! current_user_can( 'read_post', $id ) ) return new WP_Error( 'listing_identity_unresolved', 'Listing post not found.' );
		$m = get_post_meta( $id );
		return array( 'post' => $p, 'meta' => $m );
	}
	private static function decoded( array $m, $k, $default = array() ) {
		if ( ! isset( $m[$k] ) ) return $default;
		$v = $m[$k][0];
		return is_serialized( $v ) ? unserialize( $v, array( 'allowed_classes' => false ) ) : $v;
	}
	private static function fingerprint( $p, $m ) {
		unset( $m['_edit_lock'], $m['_edit_last'] );
		ksort( $m, SORT_STRING );
		return self::hash_value( array( $p->post_title, $p->post_name, $p->post_status, $p->post_content, $m ) );
	}
	private static function key_names( $v ) {
		if ( ! is_array( $v ) ) return array();
		return array_values( array_filter( array_keys( $v ), static function( $k ) { return is_string( $k ) && ! preg_match( '/password|secret|token|credential|api.key|private.key|nonce|authorization/i', $k ); } ) );
	}
	private static function walk( array $nodes, array &$state ) {
		foreach ( $nodes as $n ) {
			if ( ! is_array( $n ) ) continue;
			$id = $n['id'] ?? ''; $type = $n['widgetType'] ?? $n['elType'] ?? '';
			if ( ! is_string( $type ) ) $type = '';
			++$state['node_count'];
			if ( is_string( $id ) && '' !== $id ) {
				if ( isset( $state['ids'][$id] ) ) ++$state['duplicate_ids'];
				$state['ids'][$id] = true;
			}
			if ( is_string( $type ) && '' !== $type ) $state['types'][$type] = ( $state['types'][$type] ?? 0 ) + 1;
			$s = $n['settings'] ?? array();
			foreach ( self::key_names( $s ) as $k ) $state['controls'][$type][$k] = true;
			if ( is_array( $s ) ) {
				$state['dynamic_tag_bindings'] += count( (array) ( $s['__dynamic__'] ?? array() ) );
				$state['global_style_bindings'] += count( (array) ( $s['__globals__'] ?? array() ) );
				foreach ( $s as $k => $v ) {
					if ( ! is_string( $k ) || ! preg_match( '/^(listing_id|lisitng_id|custom_query_id|query_id|filter_id|template_id|component_id)$/D', $k ) || ! is_scalar( $v ) || ! ctype_digit( (string) $v ) || (int) $v < 1 ) continue;
					$state['reference_candidates'][] = array( 'element_id' => $id, 'control' => $k, 'local_id' => (string) $v, 'evidence' => 'stored_control_candidate_not_resolved' );
				}
			}
			if ( is_array( $n['elements'] ?? null ) ) self::walk( $n['elements'], $state );
		}
	}
	public static function read( array $input ) {
		$r = self::resolve( $input['post_id'] ?? null ); if ( is_wp_error( $r ) ) return $r;
		$p = $r['post']; $m = $r['meta'];
		$entry = self::decoded( $m, '_entry_type', 'listing' );
		$view = jet_engine()->listings->data->get_listing_type( $p->ID );
		$data = self::decoded( $m, '_listing_data' ); $page = self::decoded( $m, '_elementor_page_settings' );
		$data = is_array( $data ) ? $data : array(); $page = is_array( $page ) ? $page : array();
		$raw = self::decoded( $m, '_elementor_data', '' );
		$nodes = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : $raw;
		$state = array( 'node_count' => 0, 'duplicate_ids' => 0, 'ids' => array(), 'types' => array(), 'controls' => array(), 'dynamic_tag_bindings' => 0, 'global_style_bindings' => 0, 'reference_candidates' => array() );
		if ( is_array( $nodes ) ) self::walk( $nodes, $state );
		unset( $state['ids'] );
		foreach ( $state['controls'] as &$keys ) $keys = array_keys( $keys ); unset( $keys );
		$props = self::decoded( $m, '_component_props' ); $styles = self::decoded( $m, '_component_styles' );
		$source = $page['listing_source'] ?? $data['source'] ?? null;
		$conflict = isset( $page['listing_source'], $data['source'] ) && $page['listing_source'] !== $data['source'];
		$state['post_id'] = $p->ID; $state['entry_type'] = $entry; $state['view'] = $view;
		$state['explicit_view'] = isset( $m['_listing_type'] );
		$state['source_candidate'] = is_string( $source ) ? $source : null; $state['source_conflict'] = $conflict;
		$state['listing_setting_keys'] = self::key_names( $data ); $state['page_setting_keys'] = self::key_names( $page );
		$state['component_prop_count'] = is_array( $props ) ? count( $props ) : null;
		$state['component_style_count'] = is_array( $styles ) ? count( $styles ) : null;
		$state['component_prop_types'] = is_array( $props ) ? array_values( array_unique( array_column( $props, 'control_type' ) ) ) : array();
		$state['elementor_tree_present'] = is_array( $nodes );
		$state['elementor_tree_invalid'] = is_string( $raw ) && '' !== $raw && ! is_array( $nodes );
		$state['definition_sha256'] = self::fingerprint( $p, $m );
		$state['write_qualified'] = false;
		return $state;
	}
	/** Only an existing exact scalar control is previewed; no save or rendering. */
	public static function plan( array $input ) {
		$r = self::resolve( $input['post_id'] ?? null ); if ( is_wp_error( $r ) ) return $r;
		$p = $r['post']; $m = $r['meta']; $sha = self::fingerprint( $p, $m );
		if ( ! is_string( $input['expected_sha256'] ?? null ) || ! hash_equals( $sha, $input['expected_sha256'] ) ) return new WP_Error( 'listing_stale', 'Refresh definition.' );
		$scope = $input['scope'] ?? ''; $key = $input['key'] ?? '';
		$scopes = array( 'listing' => '_listing_data', 'page' => '_elementor_page_settings' );
		if ( ! is_string( $scope ) || ! isset( $scopes[$scope] ) || ! is_string( $key ) || ! array_key_exists( 'value', $input ) || ! is_scalar( $input['value'] ) ) return new WP_Error( 'listing_patch_invalid', 'Existing scalar setting required.' );
		$before = self::decoded( $m, $scopes[$scope] );
		if ( ! in_array( $key, self::key_names( $before ), true ) || ! is_scalar( $before[$key] ) ) return new WP_Error( 'listing_control_unresolved', 'Existing non-sensitive scalar control required.' );
		$after = $before; $after[$key] = $input['value'];
		return array( 'post_id' => $p->ID, 'scope' => $scope, 'key' => $key, 'definition_sha256' => $sha, 'candidate_sha256' => self::hash_value( $after ), 'changed' => $after !== $before, 'dependency_review_required' => true, 'write_qualified' => false );
	}
}
