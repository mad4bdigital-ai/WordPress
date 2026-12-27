<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Deterministic pre-promotion Snapshot & Rollback Pack planner. */
final class MAD4B_SCP_Site_Promotion_Snapshot {
	const CONTRACT = 'mad4b.site-promotion-snapshot.v1';
	public static function build_commands( $target_path, $snapshot_dir ) {
		$wp  = rtrim( trim( (string) $target_path ), '/' ) ?: '<TARGET_WP_PATH>';
		$out = rtrim( trim( (string) $snapshot_dir ), '/' ) ?: '<SNAPSHOT_DIR>';
		return array(
			'contract' => self::CONTRACT, 'authorizing' => false, 'mutation_performed' => false, 'wp_config_excluded' => true,
			'commands' => array(
				'db_export'    => sprintf( 'wp --path=%s db export %s/db-backup.sql --single-transaction', escapeshellarg( $wp ), escapeshellarg( $out ) ),
				'files_backup' => sprintf( "tar --exclude='wp-config.php' --exclude='cache' --exclude='litespeed' -czf %s/wp-content-backup.tar.gz -C %s wp-content", escapeshellarg( $out ), escapeshellarg( $wp ) ),
				'checksum'     => sprintf( 'sha256sum %s/db-backup.sql %s/wp-content-backup.tar.gz > %s/SHA256SUMS', escapeshellarg( $out ), escapeshellarg( $out ), escapeshellarg( $out ) ),
				'verify'       => sprintf( 'cd %s && sha256sum -c SHA256SUMS', escapeshellarg( $out ) ),
			),
			'rollback_commands' => array(
				'db_restore'    => sprintf( 'wp --path=%s db import %s/db-backup.sql', escapeshellarg( $wp ), escapeshellarg( $out ) ),
				'files_restore' => sprintf( 'tar -xzf %s/wp-content-backup.tar.gz -C %s', escapeshellarg( $out ), escapeshellarg( $wp ) ),
			),
		);
	}
	public static function validate_manifest( array $m ) {
		$b = array();
		if ( ! preg_match( '/^[a-f0-9]{64}$/', strtolower( trim( (string) ( $m['db_sha256'] ?? '' ) ) ) ) ) { $b[] = array( 'code' => 'invalid_db_snapshot_sha256' ); }
		if ( ! preg_match( '/^[a-f0-9]{64}$/', strtolower( trim( (string) ( $m['files_sha256'] ?? '' ) ) ) ) ) { $b[] = array( 'code' => 'invalid_files_snapshot_sha256' ); }
		if ( true !== ( $m['wp_config_excluded'] ?? false ) ) { $b[] = array( 'code' => 'wp_config_not_excluded' ); }
		return array( 'contract' => self::CONTRACT, 'ok' => empty( $b ), 'blockers' => $b );
	}
}
