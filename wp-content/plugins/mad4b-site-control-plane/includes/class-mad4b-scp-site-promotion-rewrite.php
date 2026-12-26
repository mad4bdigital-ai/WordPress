<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Serialized-safe URL, filesystem path, and Elementor JSON-escaped rewrite planner. */
final class MAD4B_SCP_Site_Promotion_Rewrite {
	const CONTRACT = 'mad4b.site-promotion-rewrite.v1';
	public static function build_plan( array $input ) {
		$src_url  = rtrim( trim( (string) ( $input['source_url'] ?? '' ) ), '/' );
		$tgt_url  = rtrim( trim( (string) ( $input['target_url'] ?? '' ) ), '/' );
		$src_path = rtrim( trim( (string) ( $input['source_path'] ?? '' ) ), '/' );
		$tgt_path = rtrim( trim( (string) ( $input['target_path'] ?? '' ) ), '/' );
		$wp_path  = '' !== $tgt_path ? $tgt_path : '<TARGET_WP_PATH>';
		$pairs = array();
		if ( '' !== $src_url && '' !== $tgt_url && $src_url !== $tgt_url ) {
			$pairs[] = array( 'kind' => 'url', 'from' => $src_url, 'to' => $tgt_url );
			$pairs[] = array( 'kind' => 'url_json_escaped', 'from' => str_replace( '/', '\\/', $src_url ), 'to' => str_replace( '/', '\\/', $tgt_url ) );
		}
		if ( '' !== $src_path && '' !== $tgt_path && $src_path !== $tgt_path ) {
			$pairs[] = array( 'kind' => 'path', 'from' => $src_path, 'to' => $tgt_path );
			$pairs[] = array( 'kind' => 'path_json_escaped', 'from' => str_replace( '/', '\\/', $src_path ), 'to' => str_replace( '/', '\\/', $tgt_path ) );
		}
		$dry_run = array(); $apply = array();
		foreach ( $pairs as $pair ) {
			$base = sprintf( 'wp --path=%s search-replace %s %s --all-tables-with-prefix --precise --skip-columns=guid', escapeshellarg( $wp_path ), escapeshellarg( $pair['from'] ), escapeshellarg( $pair['to'] ) );
			$dry_run[] = $base . ' --dry-run';
			$apply[]   = $base;
		}
		$post = array( 'elementor_css_flush' => sprintf( 'wp --path=%s elementor flush-css', escapeshellarg( $wp_path ) ) );
		if ( '' !== $src_url ) { $post['residual_leak_check'] = sprintf( 'wp --path=%s db search %s --all-tables-with-prefix --stats', escapeshellarg( $wp_path ), escapeshellarg( $src_url ) ); }
		return array(
			'contract' => self::CONTRACT, 'authorizing' => false, 'requires_owner_approval' => true,
			'rewrite_pairs' => $pairs, 'dry_run_commands' => $dry_run,
			'gated_apply_commands' => $apply, 'post_rewrite_commands' => $post,
		);
	}
}
