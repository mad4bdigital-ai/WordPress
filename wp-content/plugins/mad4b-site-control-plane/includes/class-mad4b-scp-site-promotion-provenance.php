<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Fail-closed validator for MAD4B-RUNTIME-BUILD provenance manifests. */
final class MAD4B_SCP_Site_Promotion_Provenance {
	const CONTRACT = 'mad4b.site-promotion-provenance.v1';
	const MANIFEST_TYPE = 'MAD4B-RUNTIME-BUILD';
	public static function validate( array $manifest ) {
		$blockers = array();
		$type      = trim( (string) ( $manifest['manifest_type'] ?? self::MANIFEST_TYPE ) );
		$candidate = trim( (string) ( $manifest['candidate'] ?? '' ) );
		$build     = trim( (string) ( $manifest['build'] ?? '' ) );
		$commit    = strtolower( trim( (string) ( $manifest['source_commit_sha'] ?? '' ) ) );
		$archive   = strtolower( trim( (string) ( $manifest['archive_sha256'] ?? '' ) ) );
		$sig       = trim( (string) ( $manifest['signature'] ?? '' ) );
		if ( self::MANIFEST_TYPE !== $type ) { $blockers[] = array( 'code' => 'invalid_manifest_type', 'message' => 'Expected MAD4B-RUNTIME-BUILD.' ); }
		if ( '' === $candidate || '' === $build ) { $blockers[] = array( 'code' => 'missing_build_provenance', 'message' => 'candidate and build required.' ); }
		if ( '' !== $commit && ! preg_match( '/^[a-f0-9]{40}$/', $commit ) ) { $blockers[] = array( 'code' => 'invalid_source_commit_sha', 'message' => 'Expected 40-char SHA.' ); }
		if ( '' !== $archive && ! preg_match( '/^[a-f0-9]{64}$/', $archive ) ) { $blockers[] = array( 'code' => 'invalid_archive_sha256', 'message' => 'Expected 64-char SHA-256.' ); }
		$canonical = array( 'archive_sha256' => $archive, 'build' => $build, 'candidate' => $candidate, 'manifest_type' => $type, 'source_commit_sha' => $commit );
		return array(
			'contract' => self::CONTRACT, 'ok' => empty( $blockers ), 'authorizing' => false,
			'signature_present' => ( '' !== $sig ), 'signature_verified' => false,
			'manifest' => $canonical, 'blockers' => $blockers,
			'provenance_digest' => hash( 'sha256', json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ),
		);
	}
}
