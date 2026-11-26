<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-jetengine-settings-intelligence.php';
/** Persist configuration in a disposable fixture; loaded runtime is separately qualified. */
final class MAD4B_SCP_JetEngine_Settings_Executor {
	public static function execute_fixture( array $i ) {
		global $wpdb;
		if ( PHP_SAPI !== 'cli' || ! defined( 'MAD4B_JE_ISOLATED_FIXTURE' ) || ! MAD4B_JE_ISOLATED_FIXTURE || ABSPATH !== '/fixture-wp/' || $wpdb->get_var( 'SELECT DATABASE()' ) !== 'resource_fixture' || $wpdb->prefix !== 'fixture_' || wp_using_ext_object_cache() || ! current_user_can( 'manage_options' ) ) return new WP_Error( 'settings_writer_not_admitted', 'Isolated fixture only.' );
		$family = $i['family'] ?? '';
		if ( ! in_array( $family, array( 'settings', 'modules' ), true ) ) return new WP_Error( 'settings_identity_invalid', 'Exact family required.' );
		$option = 'settings' === $family ? 'jet-engine-misc-settings' : jet_engine()->modules->option_name;
		$table = $wpdb->options;
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) || 'InnoDB' !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) ) || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'settings_transaction_unavailable', 'Independent InnoDB transaction required.' );
		$committed = false;
		try {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE option_name=%s FOR UPDATE", $option ), ARRAY_A );
			if ( ! is_array( $row ) || $wpdb->last_error ) throw new RuntimeException( 'settings_option_missing' );
			foreach ( array( $option, 'alloptions', 'notoptions' ) as $k ) wp_cache_delete( $k, 'options' );
			$x = MAD4B_SCP_JetEngine_Settings_Intelligence::plan( $i, true );
			if ( is_wp_error( $x ) ) return $x;
			if ( $x['before'] !== maybe_unserialize( $row['option_value'] ) || ! is_string( $i['plan_sha256'] ?? null ) || ! hash_equals( $x['plan']['plan_sha256'], $i['plan_sha256'] ) ) throw new RuntimeException( 'settings_plan_stale' );
			if ( ! $x['plan']['changed'] ) return array( 'changed' => false, 'verified' => true, 'runtime_verified' => false );
			if ( 'settings' === $family ) {
				$native = clone jet_engine()->misc_settings;
				$native->update_option( $x['after'] );
			} elseif ( $i['value'] ) jet_engine()->modules->activate_module( $i['key'] );
			else jet_engine()->modules->deactivate_module( $i['key'] );
			if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) throw new RuntimeException( 'settings_transaction_lost' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE option_name=%s", $option ), ARRAY_A );
			if ( ! is_array( $after ) || maybe_unserialize( $after['option_value'] ) !== $x['after'] ) throw new RuntimeException( 'settings_readback_mismatch' );
			unset( $row['option_value'], $after['option_value'] );
			if ( $row !== $after ) throw new RuntimeException( 'settings_option_metadata_changed' );
			do_action( 'mad4b_scp_fixture_settings_after_readback', $option );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'settings_commit_failed' );
			$committed = true;
			return array( 'changed' => true, 'verified' => true, 'runtime_verified' => false );
		} catch ( Throwable $e ) { return new WP_Error( 'settings_fixture_failed', $e->getMessage() ); }
		finally { if ( ! $committed ) $wpdb->query( 'ROLLBACK' ); foreach ( array( $option, 'alloptions', 'notoptions' ) as $k ) wp_cache_delete( $k, 'options' ); }
	}
}
