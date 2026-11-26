<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/** Definition-only resource intelligence; no file imports or user store contents. */
final class MAD4B_SCP_Glossary_Store_Intelligence {
	private static function sha( $v ) { return hash( 'sha256', serialize( $v ) ); }
	private static function allowed() { return current_user_can( 'manage_options' ) && function_exists( 'jet_engine' ); }
	public static function provider( $family ) {
		if ( ! self::allowed() ) return null;
		if ( 'glossary' === $family ) return jet_engine()->glossaries->data ?? null;
		if ( 'data_store' !== $family ) return null;
		$c = 'Jet_Engine\\Modules\\Data_Stores\\Module';
		return class_exists( $c, false ) ? ( $c::instance()->data ?? null ) : null;
	}
	private static function decode( $v ) { return is_string( $v ) && is_serialized( $v ) ? unserialize( $v, array( 'allowed_classes' => false ) ) : $v; }
	public static function discover() {
		if ( ! self::allowed() ) return new WP_Error( 'definition_access_denied', 'Administrator required.' );
		$types = array(); $c = 'Jet_Engine\\Modules\\Data_Stores\\Module';
		if ( class_exists( $c, false ) && isset( $c::instance()->stores ) ) foreach ( $c::instance()->stores->get_store_types() as $t ) {
			$types[$t->type_id()] = array( 'front_store' => (bool) $t->is_front_store(), 'supports_clearing' => (bool) $t->supports_clearing() );
		}
		$schema = array( 'store_types' => $types, 'families' => array(), 'write_qualified' => false );
		foreach ( array( 'glossary', 'data_store' ) as $family ) {
			$d = self::provider( $family ); if ( ! $d ) continue;
			$keys = array(); $option_keys = array(); $sources = array();
			foreach ( $d->get_raw() as $r ) {
				$args = self::decode( $r['args'] ); $fields = self::decode( $r['meta_fields'] );
				if ( is_array( $args ) ) foreach ( array_keys( $args ) as $k ) $keys[$k] = true;
				if ( is_array( $fields ) ) foreach ( $fields as $f ) if ( is_array( $f ) ) foreach ( array_keys( $f ) as $k ) $option_keys[$k] = true;
				$source = $args['source'] ?? $args['type'] ?? 'unset'; if ( is_string( $source ) ) $sources[$source] = ( $sources[$source] ?? 0 ) + 1;
			}
			$schema['families'][$family] = array( 'observed_settings' => array_keys( $keys ), 'observed_option_keys' => array_keys( $option_keys ), 'stored_sources' => $sources, 'definition_count' => count( $d->get_raw() ), 'native_provider' => get_class( $d ) );
		}
		return $schema;
	}
	private static function resolve( array $i ) {
		$d = self::provider( $i['family'] ?? '' ); $id = $i['id'] ?? '';
		if ( ! $d || ! is_string( $id ) || ! ctype_digit( $id ) ) return new WP_Error( 'definition_identity_invalid', 'Exact native definition required.' );
		$d->reset_raw_cache(); jet_engine()->db->query_cache = array();
		$rows = array_values( array_filter( $d->get_raw(), static function( $r ) use ( $id ) { return (string) $r['id'] === $id; } ) );
		return count( $rows ) === 1 ? $rows[0] : new WP_Error( 'definition_identity_unresolved', 'Expected one native definition.' );
	}
	public static function read( array $i ) {
		$r = self::resolve( $i ); if ( is_wp_error( $r ) ) return $r;
		$args = self::decode( $r['args'] ); $fields = self::decode( $r['meta_fields'] );
		return array( 'family' => $i['family'], 'id' => (string) $r['id'], 'slug' => $r['slug'], 'definition_sha256' => self::sha( $r ), 'source' => $args['source'] ?? $args['type'] ?? null, 'settings_keys' => is_array( $args ) ? array_keys( $args ) : array(), 'option_count' => is_array( $fields ) ? count( $fields ) : 0, 'write_qualified' => false );
	}
	public static function plan( array $i, $internal = false ) {
		$r = self::resolve( $i ); if ( is_wp_error( $r ) ) return $r;
		$sha = self::sha( $r );
		if ( ! is_string( $i['expected_sha256'] ?? null ) || ! hash_equals( $sha, $i['expected_sha256'] ) ) return new WP_Error( 'definition_stale', 'Refresh native definition.' );
		$mode = $i['mode'] ?? ''; $candidate = $r;
		$value = $i['value'] ?? null;
		if ( 'name' === $mode ) {
			if ( ! is_string( $value ) || '' === trim( $value ) || sanitize_text_field( $value ) !== $value || esc_html( $value ) !== $value || str_contains( $value, '\\' ) ) return new WP_Error( 'definition_name_invalid', 'Plain canonical label required.' );
			$l = self::decode( $r['labels'] ); if ( ! is_array( $l ) || ! isset( $l['name'] ) ) return new WP_Error( 'definition_label_invalid', 'Existing name required.' );
			$l['name'] = $value; $candidate['labels'] = maybe_serialize( $l );
		} elseif ( 'glossary' === $i['family'] && in_array( $mode, array( 'option_label', 'option_checked' ), true ) ) {
			$a = self::decode( $r['args'] ); $f = self::decode( $r['meta_fields'] ); $identity = $i['option_value'] ?? null;
			if ( ! is_array( $a ) || ( $a['source'] ?? 'manual' ) !== 'manual' || ! is_array( $f ) || ! is_string( $identity ) ) return new WP_Error( 'glossary_source_unqualified', 'Exact manual option required.' );
			$matches = array(); foreach ( $f as $k => $row ) if ( is_array( $row ) && isset( $row['value'] ) && (string) $row['value'] === $identity ) $matches[] = $k;
			if ( count( $matches ) !== 1 ) return new WP_Error( 'glossary_option_identity_conflict', 'Option value must resolve exactly once.' );
			if ( 'option_label' === $mode && ( ! is_string( $value ) || sanitize_text_field( $value ) !== $value ) || 'option_checked' === $mode && ! is_bool( $value ) ) return new WP_Error( 'glossary_option_invalid', 'Invalid option property.' );
			$f[$matches[0]]['option_label' === $mode ? 'label' : 'is_checked'] = $value;
			$d = self::provider( 'glossary' );
			if ( $d->sanitize_meta_fields( $f ) !== $f ) return new WP_Error( 'glossary_native_normalization', 'Native normalization would alter candidate.' );
			$candidate['meta_fields'] = maybe_serialize( $f );
		} else return new WP_Error( 'definition_migration_required', 'Storage or identity change requires separate qualification.' );
		$p = array( 'family' => $i['family'], 'id' => $i['id'], 'mode' => $mode, 'definition_sha256' => $sha, 'candidate_sha256' => self::sha( $candidate ), 'changed' => $candidate !== $r, 'write_qualified' => false );
		$p['plan_sha256'] = self::sha( $p );
		return $internal ? array( 'plan' => $p, 'before' => $r, 'candidate' => $candidate ) : $p;
	}
}
