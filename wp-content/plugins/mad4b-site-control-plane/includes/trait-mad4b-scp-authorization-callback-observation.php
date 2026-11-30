<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Request-local execution observation and receipt handoff; no admission policy. */
trait MAD4B_SCP_Authorization_Callback_Observation_Trait {
	private static $execution_callback_started = array();
	private static $execution_callback_evidence = array();
	private static $remote_permission_denial_codes = array();

	public static function begin_execution_callback_observation( $ability_name ) {
		$ability_name = (string) $ability_name;
		if ( '' !== $ability_name ) {
			self::$execution_callback_started[ $ability_name ] = false;
			unset(self::$execution_callback_evidence[$ability_name]);
			unset( self::$remote_permission_denial_codes[ $ability_name ] );
		}
	}

	public static function mark_execution_callback_started( $ability_name ) {
		$ability_name = (string) $ability_name;
		if ( '' !== $ability_name ) self::$execution_callback_started[ $ability_name ] = true;
	}

	public static function execution_callback_started( $ability_name ) {
		$ability_name = (string) $ability_name;
		return '' !== $ability_name && ! empty( self::$execution_callback_started[ $ability_name ] );
	}

	/** Request-local evidence only. Never used for authority or replay admission. */
	private static function capture_execution_callback_evidence(string $name,$result,array $evidence):void {
		if(!self::execution_callback_started($name)||!is_callable(['MAD4B_SCP_Transport_Context','bounded_write_dispatch_active_for'])||
			!MAD4B_SCP_Transport_Context::bounded_write_dispatch_active_for($name))return;
		if(array_key_exists($name,self::$execution_callback_evidence)){self::$execution_callback_evidence[$name]=null;return;}
		self::$execution_callback_evidence[$name]=null;
		$r=$evidence['execution_receipt']??null;
		if(!is_array($r)||($r['ability']??null)!==$name||!is_string($evidence['execution_attempt_sha256']??null)||
			!preg_match('/^[a-f0-9]{64}$/D',$evidence['execution_attempt_sha256']))return;
		$json=wp_json_encode($result,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
		if(!is_string($json)||strlen($json)>262144)return;
		self::$execution_callback_evidence[$name]=['result_sha256'=>hash('sha256',$json),'evidence'=>$evidence];
	}

	/** Single consumption in the same active dispatch scope; leave a tombstone. */
	public static function take_execution_callback_evidence(string $name,$result):?array {
		if(!self::execution_callback_started($name)||!is_callable(['MAD4B_SCP_Transport_Context','bounded_write_dispatch_active_for'])||
			!MAD4B_SCP_Transport_Context::bounded_write_dispatch_active_for($name))return null;
		$stored=self::$execution_callback_evidence[$name]??null;
		self::$execution_callback_evidence[$name]=null;
		if(!is_array($stored)||is_wp_error($result))return null;
		$json=wp_json_encode($result,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
		return is_string($json)&&strlen($json)<=262144&&hash_equals($stored['result_sha256'],hash('sha256',$json))?$stored['evidence']:null;
	}

	public static function remote_permission_denial_code( $ability_name ) {
		$ability_name = (string) $ability_name;
		// Request-local, ability-scoped diagnostic only. No ticket or OAuth evidence is exposed.
		return array_key_exists( $ability_name, self::$execution_callback_started )
			? ( isset( self::$remote_permission_denial_codes[ $ability_name ] ) ? (string) self::$remote_permission_denial_codes[ $ability_name ] : '' ) : '';
	}

	public static function clear_execution_callback_observation( $ability_name ) {
		$ability_name = (string) $ability_name;
		if ( '' !== $ability_name ) {
			unset( self::$execution_callback_started[ $ability_name ] );
			unset(self::$execution_callback_evidence[$ability_name]);
			unset( self::$remote_permission_denial_codes[ $ability_name ] );
		}
	}

	public static function request_scope_state() {
		$active = array();
		foreach ( self::$execution_callback_started as $ability_name => $started ) {
			if ( $started ) $active[] = (string) $ability_name;
		}
		return array(
			'active_execution_observations' => $active,
			'observation_count' => count( self::$execution_callback_started ),
		);
	}

	public static function reset_request_cache() {
		foreach ( self::$execution_callback_started as $started ) {
			if ( $started ) return new WP_Error( 'mad4b_request_scope_execution_active', 'An execution callback observation is still active at the request boundary.' );
		}
		self::$execution_callback_started = array();
		self::$execution_callback_evidence = array();
		self::$remote_permission_denial_codes = array();
        self::$operation_claim_in_callback = array();
		return true;
	}

}
