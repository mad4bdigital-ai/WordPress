<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-mad4b-scp-listing-intelligence.php';

/** Isolated native save acceptance; not a production capability. */
final class MAD4B_SCP_Listing_Executor {
	public static function execute_fixture( array $input ) {
		global $wpdb;
		if ( PHP_SAPI !== 'cli' || ! defined( 'MAD4B_JE_ISOLATED_FIXTURE' ) || ! MAD4B_JE_ISOLATED_FIXTURE || ABSPATH !== '/fixture-wp/' || $wpdb->get_var( 'SELECT DATABASE()' ) !== 'resource_fixture' || $wpdb->prefix !== 'fixture_' || wp_using_ext_object_cache() || ! current_user_can( 'manage_options' ) ) return new WP_Error( 'listing_writer_not_admitted', 'Isolated fixture only.' );
		$id = $input['post_id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! current_user_can( 'edit_post', $id ) ) return new WP_Error( 'listing_identity_invalid', 'Exact editable resource required.' );
		foreach ( array( $wpdb->posts, $wpdb->postmeta ) as $table ) {
			if ( ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) || 'InnoDB' !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) ) ) return new WP_Error( 'listing_storage_invalid', 'InnoDB required.' );
		}
		if ( '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'listing_transaction_unavailable', 'Independent transaction required.' );
		$committed = false;
		try {
			$post = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $id ), ARRAY_A );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id FOR UPDATE", $id ), ARRAY_A );
			if ( ! is_array( $post ) || $wpdb->last_error || $post['post_type'] !== jet_engine()->listings->post_type->slug() ) throw new RuntimeException( 'listing_locked_identity_missing' );
			clean_post_cache( $id ); wp_cache_delete( $id, 'post_meta' );
			$r = MAD4B_SCP_Listing_Intelligence::read( array( 'post_id' => $id ) );
			if ( is_wp_error( $r ) ) return $r;
			if ( ! is_string( $input['expected_sha256'] ?? null ) || ! hash_equals( $r['definition_sha256'], $input['expected_sha256'] ) ) throw new RuntimeException( 'listing_definition_stale' );
			$old = array();
			foreach ( $rows as $row ) $old[$row['meta_key']][] = $row['meta_value'];
			$expected = $old;
			$mode = $input['mode'] ?? '';
			if ( 'source' === $mode && 'listing' === $r['entry_type'] ) {
				$source = $input['source'] ?? '';
				if ( ! is_string( $source ) || ! array_key_exists( $source, jet_engine()->listings->post_type->get_listing_item_sources() ) ) throw new RuntimeException( 'listing_source_unregistered' );
				foreach ( array( '_listing_data' => 'source', '_elementor_page_settings' => 'listing_source' ) as $key => $field ) {
					if ( count( $old[$key] ?? array() ) !== 1 ) throw new RuntimeException( 'listing_meta_identity_ambiguous' );
					$a = maybe_unserialize( $old[$key][0] );
					if ( ! is_array( $a ) ) throw new RuntimeException( 'listing_settings_invalid' );
					$a[$field] = $source;
					$expected[$key] = array( maybe_serialize( $a ) );
					$meta[$key] = $a;
				}
			} elseif ( in_array( $mode, array( 'props', 'styles' ), true ) && 'component' === $r['entry_type'] ) {
				$key = 'props' === $mode ? '_component_props' : '_component_styles';
				if ( count( $old[$key] ?? array() ) !== 1 ) throw new RuntimeException( 'component_meta_identity_ambiguous' );
				$a = maybe_unserialize( $old[$key][0] );
				$name = $input['control_name'] ?? '';
				$indices = array();
				foreach ( (array) $a as $i => $prop ) if ( is_array( $prop ) && ( $prop['control_name'] ?? null ) === $name ) $indices[] = $i;
				if ( ! is_string( $name ) || '' === $name || count( $indices ) !== 1 || ! is_string( $input['label'] ?? null ) ) throw new RuntimeException( 'component_control_identity_invalid' );
				$a[$indices[0]]['control_label'] = $input['label'];
				foreach ( $a as $prop ) {
					$type = $prop['control_type'] ?? '';
					if ( 'styles' === $mode ? $type !== 'color' : ! array_key_exists( $type, jet_engine()->listings->components->get_supported_control_types() ) ) throw new RuntimeException( 'component_control_type_unqualified' );
				}
				$expected[$key] = array( maybe_serialize( $a ) );
			} else throw new RuntimeException( 'listing_mode_unqualified' );
			if ( $expected === $old ) return array( 'changed' => false, 'verified' => true, 'fixture_only' => true );
			if ( 'source' === $mode ) {
				$result = jet_engine()->listings->post_type->admin_screen->update_template( array( 'ID' => $id, 'meta_input' => $meta ), $r['view'] );
				if ( (int) $result !== $id ) throw new RuntimeException( 'native_listing_save_failed' );
			} else {
				require_once jet_engine()->listings->components->path( 'component.php' );
				$component = new \Jet_Engine\Listings\Components\Component( get_post( $id ) );
				if ( 'props' === $mode ) $component->set_props( $a ); else $component->set_styles( $a );
				do_action( 'jet-engine/listings/components/update-settings', $component );
			}
			if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) throw new RuntimeException( 'listing_transaction_lost' );
			$after = array();
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id", $id ), ARRAY_A ) as $row ) $after[$row['meta_key']][] = $row['meta_value'];
			ksort( $expected ); ksort( $after );
			if ( $expected !== $after ) throw new RuntimeException( 'listing_meta_readback_mismatch' );
			$post_after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID=%d", $id ), ARRAY_A );
			foreach ( array( 'post_modified', 'post_modified_gmt' ) as $field ) { unset( $post[$field], $post_after[$field] ); }
			if ( $post !== $post_after ) throw new RuntimeException( 'listing_post_readback_mismatch' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'listing_commit_failed' );
			$committed = true;
			return array( 'changed' => true, 'verified' => true, 'fixture_only' => true );
		} catch ( Throwable $e ) { return new WP_Error( 'listing_fixture_save_failed', $e->getMessage() ); }
		finally {
			if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
			clean_post_cache( $id ); wp_cache_delete( $id, 'post_meta' );
		}
	}
}
