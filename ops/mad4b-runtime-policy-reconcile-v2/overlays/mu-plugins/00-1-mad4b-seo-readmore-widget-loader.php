<?php
/**
 * Plugin Name: MAD4B SEO Read More Widget Loader (ETG Staging overlay)
 * Description: Loads only the existing seo_readmore Elementor module on ETG Staging; does not restore the full MAD4B runtime router.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CONTENT_DIR' ) || ! function_exists( 'add_action' ) ) {
	return;
}

$mad4b_seo_readmore_module = WP_CONTENT_DIR . '/plugins/mad4b-platform/modules/services/seo-readmore-widget.php';
if ( ! is_file( $mad4b_seo_readmore_module ) ) {
	return;
}

add_action(
	'plugins_loaded',
	static function () use ( $mad4b_seo_readmore_module ): void {
		$site_host = '';
		if ( function_exists( 'home_url' ) ) {
			$site_host = (string) parse_url( home_url( '/' ), PHP_URL_HOST );
		}

		if ( '' === $site_host && ! empty( $_SERVER['HTTP_HOST'] ) ) {
			$site_host = (string) parse_url( 'http://' . (string) $_SERVER['HTTP_HOST'], PHP_URL_HOST );
		}

		if ( 'staging.egypttourgates.com' !== strtolower( $site_host ) ) {
			return;
		}

		require_once $mad4b_seo_readmore_module;
	},
	100
);

unset( $mad4b_seo_readmore_module );
