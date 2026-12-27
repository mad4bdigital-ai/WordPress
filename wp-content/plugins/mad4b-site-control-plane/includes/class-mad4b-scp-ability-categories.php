<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Native owner for core MAD4B WordPress 6.9+ Ability Categories.
 * Replaces standalone mu-plugins/001-mad4b-ability-categories-compat.php.
 */
final class MAD4B_SCP_Ability_Categories {
	const CONTRACT = 'mad4b.ability-categories.v1';

	public static function boot() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ), 5 );
	}

	public static function definitions() {
		return array(
			'mad4b-read' => array( 'label' => 'MAD4B Read', 'description' => 'Read-only inspection and diagnostic abilities.' ),
			'mad4b-write' => array( 'label' => 'MAD4B Write', 'description' => 'Guarded write abilities subject to authority checks.' ),
			'mad4b-admin' => array( 'label' => 'MAD4B Admin', 'description' => 'Administrator governance and configuration abilities.' ),
			'mad4b-site-control-plane' => array( 'label' => 'MAD4B Site Control Plane', 'description' => 'Control plane preflight, certification, and promotion planning.' ),
		);
	}

	public static function register_categories() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return 0;
		}
		$registered = 0;
		foreach ( self::definitions() as $slug => $args ) {
			if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( $slug ) ) {
				continue;
			}
			wp_register_ability_category( $slug, $args );
			$registered++;
		}
		return $registered;
	}
}
