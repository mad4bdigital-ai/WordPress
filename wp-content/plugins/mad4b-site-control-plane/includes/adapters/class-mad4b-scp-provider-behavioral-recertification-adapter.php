<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Internal write-only projection for the recertification wrapper. */
final class MAD4B_SCP_Provider_Behavioral_Recertification_Adapter extends MAD4B_SCP_Adapter_Base {
	private static $booted = false;

	public static function boot() {
		if ( self::$booted || ! function_exists( 'add_action' ) ) return;
		self::$booted = true;
		add_action( 'mad4b_scp_register_adapters', array( __CLASS__, 'register_with_registry' ), 6 );
	}
	public static function register_with_registry( $registry ) { if ( is_object( $registry ) && method_exists( $registry, 'register' ) ) $registry->register( new self() ); }
	public function id() { return 'provider-behavioral-recertification'; }
	public function label() { return 'Provider Behavioral Recertification'; }
	public function is_available() { return true; }
	public function ability_names() { return array( 'read' => array(), 'content' => array(), 'admin' => array(), 'write' => array( MAD4B_SCP_Provider_Behavioral_Recertification::ABILITY ) ); }
	public function register_abilities() { MAD4B_SCP_Provider_Behavioral_Recertification::register_ability(); }
	/**
	 * Registration is discovery, not a new exact Grant source review. The
	 * generic Write projection must not turn a retirement-only historical
	 * pair into a current mandatory grant. Reuse the original source policy;
	 * the wrapper's own per-call checks remain unchanged.
	 */
	public function mutation_ability_runtime_eligibility( $ability_name ) {
		if ( $ability_name !== MAD4B_SCP_Provider_Behavioral_Recertification::ABILITY
			|| ! is_callable( array( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation', 'allowed_ability_providers' ) ) ) return false;
		$policy = MAD4B_SCP_Staging_Write_Grant_Reconciliation::allowed_ability_providers();
		if ( ! is_array( $policy ) || ( $policy[$ability_name] ?? null ) !== 'core' )
			return new WP_Error( 'mad4b_recertification_source_grant_policy_not_reviewed',
				'The recertification wrapper is discoverable but not admitted to current exact grant creation policy.' );
		return true;
	}
	protected function certified_provider_key() { return 'core'; }
	protected function provider_certification( $available ) { return null; }
	protected function mutation_requires_certification() { return false; }
}
