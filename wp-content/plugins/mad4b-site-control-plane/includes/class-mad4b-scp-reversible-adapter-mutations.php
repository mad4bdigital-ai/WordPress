<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-mad4b-scp-mutation-principal.php';

/**
 * Provider-agnostic durable envelope for explicitly certified reversible adapter writes.
 *
 * Adapters contribute named contracts plus bounded target/state capture and provider-safe
 * restore methods. No executable callback, class name or arbitrary code is persisted in DB.
 */
final class MAD4B_SCP_Reversible_Adapter_Mutations {
	const ROLLBACK_CONTRACT = 'mad4b.rollback.adapter.v1';
	const FAILURE_EVIDENCE_CONTRACT = 'mad4b.mutation-failure-evidence.v1';
	const DEFAULT_UNDO_TTL = 259200;
	const MAX_UNDO_TTL = 604800;
	const MAX_ROLLBACK_BYTES = 262144;
	private static $execution_context_stack = array();

	public static function current_mutation_context() {
		if ( empty( self::$execution_context_stack ) ) return array();
		$current = end( self::$execution_context_stack );
		return is_array( $current ) ? $current : array();
	}

    public static function native_effect_checkpoints():array {
        return ['native_source_persisted','native_cache_confirmed','native_hooks_entered','native_hooks_returned','native_hooks_not_required'];
    }

    /** Internal checkpoint for the existing executing journal only. No dispatch,
     * recovery authority, successful terminal status or after-state is minted. */
    public static function checkpoint_native_effect(int $id,string $field,array $preimage,string $stage,?array $lease=null):bool {
        return self::persist_native_effect_checkpoint(self::current_mutation_context(),$id,$field,$preimage,$stage,$lease);
    }
    private static function persist_native_effect_checkpoint(array $context,int $id,string $field,array $preimage,string $stage,?array $lease):bool {
        global $wpdb;
        $previous=['native_source_persisted'=>'','native_cache_confirmed'=>'native_source_persisted',
            'native_hooks_entered'=>'native_cache_confirmed','native_hooks_returned'=>'native_hooks_entered',
            'native_hooks_not_required'=>'native_cache_confirmed'];
        if(!isset($previous[$stage])||!current_user_can('manage_options')||!current_user_can('edit_post',$id)||
            ($context['contract']??null)!=='mad4b.reversible-execution-context.v1'||($context['ability']??null)!=='jetengine/update-post-meta'||
            ($context['target_type']??null)!=='jetengine-post-meta'||($context['target_id']??null)!==$id.':'.$field||
            ($context['storage_preimage']??null)!==$preimage||($preimage['storage']??null)!=='jetengine_custom_post_meta'||
            ($preimage['post_id']??null)!==$id||($preimage['field']??null)!==$field)return false;
        $mid=$context['mutation_id']??null;$payloadSha=$context['rollback_payload_sha256']??null;$beforeSha=$context['before_sha256']??null;
        if(!is_string($mid)||!preg_match('/^[a-f0-9-]{36}$/D',$mid)||!is_string($payloadSha)||!preg_match('/^[a-f0-9]{64}$/D',$payloadSha)||
            !is_string($beforeSha)||!preg_match('/^[a-f0-9]{64}$/D',$beforeSha))return false;
        $g='MAD4B_SCP_Database_Transaction_Guard';
        if(!is_callable([$g,'observe_owned_transaction']))return false;
        $inside=$stage==='native_source_persisted';
        if($inside){
            if(!is_array($lease)||($lease['scope']??null)!=='jetengine_native_scalar'||is_wp_error($g::observe_owned_transaction($lease)))return false;
        }elseif($lease!==null||is_wp_error($g::preflight(['mutations'],true)))return false;
        $table=MAD4B_SCP_Schema::tables()['mutations'];
        $row=$wpdb->get_row($wpdb->prepare("SELECT mutation_id,ability_name,provider,target_type,target_id,status,verification_code,before_sha256,after_sha256,rollback_payload,rollback_payload_sha256 FROM `{$table}` WHERE mutation_id=%s".($inside?' FOR UPDATE':''),$mid),ARRAY_A);
        if($wpdb->last_error||!is_array($row)||($row['mutation_id']??null)!==$mid||$row['ability_name']!==$context['ability']||
            $row['provider']!==($context['provider']??null)||$row['target_type']!==$context['target_type']||$row['target_id']!==$context['target_id']||
            $row['status']!=='executing'||$row['verification_code']!==$previous[$stage]||$row['before_sha256']!==$beforeSha||$row['after_sha256']!==''||
            $row['rollback_payload_sha256']!==$payloadSha||!is_string($row['rollback_payload'])||strlen($row['rollback_payload'])>self::MAX_ROLLBACK_BYTES||
            !hash_equals(hash('sha256',$row['rollback_payload']),$payloadSha))return false;
        $payload=json_decode($row['rollback_payload'],true);
        if(!is_array($payload)||($payload['contract']??null)!==self::ROLLBACK_CONTRACT||($payload['adapter_id']??null)!==($context['adapter_id']??null)||
            ($payload['ability']??null)!==$context['ability']||($payload['target']??null)!==['post_id'=>$id,'field'=>$field]||
            ($payload['storage_preimage']??null)!==$preimage||!is_array($payload['state']??null)||self::state_hash($payload['state'])!==$beforeSha)return false;
        $where=['mutation_id'=>$mid,'status'=>'executing','verification_code'=>$previous[$stage],'before_sha256'=>$beforeSha,
            'after_sha256'=>'','rollback_payload_sha256'=>$payloadSha];
        if($inside&&is_wp_error($g::observe_owned_transaction($lease)))return false;
        if(1!==$wpdb->update($table,['verification_code'=>$stage,'updated_at'=>gmdate('Y-m-d H:i:s')],$where))return false;
        $observed=$wpdb->get_var($wpdb->prepare("SELECT verification_code FROM `{$table}` WHERE mutation_id=%s AND status='executing' AND rollback_payload_sha256=%s",$mid,$payloadSha));
        return !$wpdb->last_error&&$observed===$stage&&($inside?!is_wp_error($g::observe_owned_transaction($lease)):$g::assert_no_external_transaction()===true);
    }

	public static function execute( $adapter, $ability_name, $method, $input ) {
		global $wpdb;
		if ( ! $adapter instanceof MAD4B_SCP_Adapter_Base ) return new WP_Error( 'mad4b_reversible_adapter_invalid', 'Reversible adapter execution requires a registered MAD4B adapter.' );
		if ( ! is_array( $input ) ) return new WP_Error( 'mad4b_reversible_input_invalid', 'Reversible adapter mutation input must be an object.' );
		$ability_name = (string) $ability_name;
		$contract = $adapter->reversible_contract_for( $ability_name );
		if ( '' === $contract ) return new WP_Error( 'mad4b_reversible_contract_missing', 'Adapter write has no certified reversible contract.' );
		$callable = is_string( $method ) ? array( $adapter, $method ) : $method;
		if ( ! is_callable( $callable ) ) return new WP_Error( 'mad4b_reversible_execute_missing', 'Adapter mutation implementation is unavailable.' );


		$scope = null;
		$journal_scope_uncertain = false;
		if ( method_exists( $adapter, 'acquire_reversible_scope' ) && method_exists( $adapter, 'release_reversible_scope' ) ) {
			$scope = $adapter->acquire_reversible_scope( $ability_name, $input );
			if ( is_wp_error( $scope ) ) return $scope;
		}
		try {
		$before = $adapter->capture_reversible_state( $ability_name, $input );
		if ( is_wp_error( $before ) ) return $before;
		$validated = self::validate_snapshot( $before );
		if ( is_wp_error( $validated ) ) return $validated;
		$before = $validated;

		$identity = MAD4B_SCP_Identity_Context::current();
		if ( is_wp_error( $identity ) ) return $identity;
        $principal = MAD4B_SCP_Mutation_Principal::resolve( $identity, $ability_name, $input );
        if ( is_wp_error( $principal ) ) return $principal;
        $agent = $principal['actor'];

		$server_id = class_exists( 'MAD4B_SCP_Transport_Context' ) ? MAD4B_SCP_Transport_Context::current_server_id() : '';
		if ( '' === $server_id ) $server_id = $adapter->declared_server_for_ability( $ability_name );
		if ( '' === $server_id ) return new WP_Error( 'mad4b_reversible_server_unknown', 'Unable to resolve the governed server for reversible mutation evidence.' );
		$provider = $adapter->provider_key();
		$provider = '' !== $provider ? $provider : $adapter->id();
		$status = $adapter->status();
		$provider_version = isset( $status['version'] ) ? (string) $status['version'] : '';
		$rollback_json = self::encode_rollback_envelope( $adapter, $ability_name, $before );
		if ( is_wp_error( $rollback_json ) ) return $rollback_json;

		$mutation_id = wp_generate_uuid4();
		$request_id = isset( $identity['request_id'] ) ? (string) $identity['request_id'] : MAD4B_SCP_Identity_Context::request_id();
		$before_hash = self::state_hash( $before['state'] );
		$ttl = (int) apply_filters( 'mad4b_scp_adapter_undo_ttl', self::DEFAULT_UNDO_TTL, $adapter->id(), $ability_name, $before['target'], $agent, $input );
		$ttl = max( 60, min( self::MAX_UNDO_TTL, $ttl ) );
		$impact = MAD4B_SCP_Impact_Policy::impact_for( $ability_name, $provider, $input );
		$approval_ticket_id = isset( $identity['approval_ticket_id'] ) && '' !== $identity['approval_ticket_id'] ? $identity['approval_ticket_id'] : null;
		$now = gmdate( 'Y-m-d H:i:s' );
		$t = MAD4B_SCP_Schema::tables();
		$inserted = $wpdb->insert( $t['mutations'], array(
			'mutation_id' => $mutation_id,
			'request_id' => $request_id,
			'parent_mutation_id' => null,
            'principal_type' => $principal['principal_type'],
            'agent_id' => $principal['agent_id'],
            'subject_type' => $principal['subject_type'],
            'subject_fingerprint' => $principal['subject_fingerprint'],
            'wp_user_id' => $principal['wp_user_id'],
			'server_id' => $server_id,
			'ability_name' => $ability_name,
			'provider' => $provider,
			'provider_version' => $provider_version,
			'target_type' => (string) $before['target_type'],
			'target_id' => (string) $before['target_id'],
			'approval_ticket_id' => $approval_ticket_id,
			'impact' => $impact,
			'status' => 'planned',
			'reversible' => 1,
			'before_sha256' => $before_hash,
			'after_sha256' => '',
			'rollback_payload' => $rollback_json,
			'rollback_payload_sha256' => hash( 'sha256', $rollback_json ),
			'undo_expires_at' => gmdate( 'Y-m-d H:i:s', time() + $ttl ),
			'verification_code' => '',
			'error_code' => '',
			'created_at' => $now,
			'updated_at' => $now,
		) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $inserted ) return new WP_Error( 'mad4b_mutation_record_failed', 'Unable to persist reversible adapter mutation evidence before provider execution.', array( 'db_error' => $wpdb->last_error ) );
        // Revalidate the exact field preimage already persisted by the original
        // journal. A changed target before dispatch is not an undoable effect.
        $envelope = json_decode( $rollback_json, true );
        $storage_preimage = $envelope['storage_preimage'] ?? null;
        if ( $storage_preimage !== null && ! self::scalar_preimage_continuity( $ability_name, $before, $storage_preimage ) ) {
            $code = 'mad4b_mutation_prewrite_storage_changed';
            if ( 1 !== self::update_record( $mutation_id, array( 'status' => 'failed', 'verification_code' => 'prewrite_storage_preimage_changed', 'error_code' => $code ) ) ) {
                $journal_scope_uncertain = true;
                return self::journal_recovery_error( $mutation_id, 'Pre-dispatch conflict could not be recorded.' );
            }
            $error = new WP_Error( $code, 'Recorded native field preimage changed before provider dispatch; review required.', array( 'mutation_id' => $mutation_id, 'reconciliation_required' => true, 'blind_retry_allowed' => false ) );
            return self::attach_failure_evidence( $error, self::failure_evidence( $mutation_id, $ability_name, $provider, $before, $before_hash, '', 'failed', false ) );
        }
		if ( 1 !== self::update_record( $mutation_id, array( 'status' => 'executing' ) ) ) {
			return new WP_Error( 'mad4b_mutation_execution_journal_failed', 'Journal failed before provider execution; do not retry before reconciliation.', array( 'mutation_id' => $mutation_id, 'recovery_required' => true, 'blind_retry_allowed' => false ) );
		}

		self::$execution_context_stack[] = array(
			'contract' => 'mad4b.reversible-execution-context.v1',
			'mutation_id' => $mutation_id,
			'ability' => $ability_name,
			'adapter_id' => $adapter->id(),
			'provider' => $provider,
			'target_type' => (string) $before['target_type'],
			'target_id' => (string) $before['target_id'],
			'before_sha256' => $before_hash,
			'rollback_payload_sha256' => hash( 'sha256', $rollback_json ),
			'undo_expires_at' => gmdate( 'c', time() + $ttl ),
		) + ( $storage_preimage !== null ? array( 'storage_preimage' => $storage_preimage ) : array() );
		try {
			$result = call_user_func( $callable, $input );
		} catch ( Throwable $e ) {
			array_pop( self::$execution_context_stack );
			$error = new WP_Error( 'mad4b_reversible_provider_exception', 'Adapter mutation threw before successful verification.' );
			$failure = self::finalize_provider_failure( $adapter, $ability_name, $provider, $mutation_id, $before, $before_hash, $error, 'provider_exception' );
			MAD4B_SCP_Audit::record( 'mad4b/reversible-adapter-failed', array( 'mutation_id' => $mutation_id, 'ability' => $ability_name, 'adapter' => $adapter->id(), 'error_type' => get_class( $e ), 'mutation_status' => self::failure_status_from_error( $failure ) ), 'failure' );
			if ( is_wp_error( $failure ) && 'mad4b_mutation_journal_recovery_required' === $failure->get_error_code() ) $journal_scope_uncertain = true;
			return $failure;
		}
		array_pop( self::$execution_context_stack );
		if ( is_wp_error( $result ) ) {
			$failure = self::finalize_provider_failure( $adapter, $ability_name, $provider, $mutation_id, $before, $before_hash, $result, $result->get_error_code() );
			if ( is_wp_error( $failure ) && 'mad4b_mutation_journal_recovery_required' === $failure->get_error_code() ) $journal_scope_uncertain = true;
			return $failure;
		}

		$readback_call = static function() use ( $adapter, $ability_name, $before ) {
			return $adapter->read_reversible_state( $ability_name, $before['target'] );
		};
		$after_state = class_exists( 'MAD4B_SCP_Observability' )
			? MAD4B_SCP_Observability::run_stage( 'readback', $readback_call, '', array(
				'ability'=>(string)$ability_name,
				'provider_id'=>sanitize_key((string)$provider),
				'target_sha256'=>hash('sha256',(string)$before['target_id']),
			) )
			: $readback_call();
        $nativeCustom=$adapter instanceof MAD4B_SCP_JetEngine_Adapter&&$ability_name==='jetengine/update-post-meta'&&is_array($storage_preimage)&&($storage_preimage['storage']??null)==='jetengine_custom_post_meta';
        if($nativeCustom){
            $code=self::native_completion_error($mutation_id,$before,$before_hash,$rollback_json,$storage_preimage,$input,$after_state);
            if($code!==null){
                $error=new WP_Error($code,'Native scalar completion requires reconciliation.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
                $failure=self::finalize_provider_failure($adapter,$ability_name,$provider,$mutation_id,$before,$before_hash,$error,$code);
                if(is_wp_error($failure)&&$failure->get_error_code()==='mad4b_mutation_journal_recovery_required')$journal_scope_uncertain=true;
                return $failure;
            }
        }
		if ( is_wp_error( $after_state ) ) {
			if ( 1 !== self::update_record( $mutation_id, array( 'status' => 'verification_failed', 'error_code' => $after_state->get_error_code(), 'verification_code' => 'readback_failed' ) ) ) { $journal_scope_uncertain = true; return self::journal_recovery_error( $mutation_id, 'Provider readback could not be finalized.' ); }
			$error = new WP_Error( 'mad4b_reversible_readback_failed', 'Provider write completed but reversible readback failed.', array( 'provider_error' => $after_state->get_error_code() ) );
			return self::attach_failure_evidence( $error, self::failure_evidence( $mutation_id, $ability_name, $provider, $before, $before_hash, '', 'verification_failed', false ) );
		}
		if ( ! is_array( $after_state ) ) {
			if ( 1 !== self::update_record( $mutation_id, array( 'status' => 'verification_failed', 'error_code' => 'invalid_readback_state', 'verification_code' => 'readback_failed' ) ) ) { $journal_scope_uncertain = true; return self::journal_recovery_error( $mutation_id, 'Provider readback could not be finalized.' ); }
			$error = new WP_Error( 'mad4b_reversible_readback_invalid', 'Provider reversible readback did not return a bounded state object.' );
			return self::attach_failure_evidence( $error, self::failure_evidence( $mutation_id, $ability_name, $provider, $before, $before_hash, '', 'verification_failed', false ) );
		}
		$after_hash = self::state_hash( $after_state );
		$query_journal = 'jetengine/update-existing-query' === $ability_name && 'jetengine' === $provider;
		if ( $query_journal ) {
			$expected = is_array( $result ) ? ( $result['journal_expected_after_sha256'] ?? null ) : null;
			if ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ||
				! hash_equals( $expected, $after_hash ) ) {
				$error = new WP_Error( 'query_journal_expected_readback_mismatch', 'Query result changed before journal verification.',
					array( 'reconciliation_required' => true, 'blind_retry_allowed' => false ) );
				return self::finalize_provider_failure( $adapter, $ability_name, $provider, $mutation_id, $before, $before_hash, $error, $error->get_error_code() );
			}
			$result['before_args_sha256'] = $result['before_sha256'];
			$result['after_args_sha256'] = $result['after_sha256'];
			unset( $result['journal_expected_after_sha256'] );
		}
        $finalChanges=['status'=>'verified','after_sha256'=>$after_hash,'verification_code'=>'provider_readback_recorded','error_code'=>''];
        if($nativeCustom){
            $finalChanges['updated_at']=gmdate('Y-m-d H:i:s');
            $stage=$before['state']['value']===$input['value']?'native_hooks_not_required':'native_hooks_returned';
            $finalized=$wpdb->update($t['mutations'],$finalChanges,['mutation_id'=>$mutation_id,'status'=>'executing','verification_code'=>$stage,'before_sha256'=>$before_hash,'after_sha256'=>'','rollback_payload_sha256'=>hash('sha256',$rollback_json),'error_code'=>'']);
        } elseif ( $query_journal ) {
            $finalChanges['updated_at'] = gmdate( 'Y-m-d H:i:s' );
            $finalized = $wpdb->update( $t['mutations'], $finalChanges,
                array( 'mutation_id' => $mutation_id, 'status' => 'executing', 'before_sha256' => $before_hash,
                    'after_sha256' => '', 'rollback_payload_sha256' => hash( 'sha256', $rollback_json ) ) );
        } else $finalized=self::update_record($mutation_id,$finalChanges);
        if(1!==$finalized){
			$journal_scope_uncertain = true;
			MAD4B_SCP_Audit::record( 'mad4b/reversible-adapter-journal-recovery', array( 'mutation_id' => $mutation_id, 'ability' => $ability_name, 'adapter' => $adapter->id(), 'after_sha256' => $after_hash ), 'failure' );
			return new WP_Error( 'mad4b_mutation_journal_recovery_required', 'Provider write was observed, but its verification journal could not be persisted. Manual reconciliation required; blind retry denied.', array( 'mutation_id' => $mutation_id, 'observed_after_sha256' => $after_hash, 'recovery_required' => true, 'blind_retry_allowed' => false ) );
		}
		MAD4B_SCP_Audit::record( 'mad4b/reversible-adapter-verified', array( 'mutation_id' => $mutation_id, 'ability' => $ability_name, 'adapter' => $adapter->id(), 'provider' => $provider, 'target_type' => $before['target_type'], 'target_id' => $before['target_id'], 'before_sha256' => $before_hash, 'after_sha256' => $after_hash, 'journal_envelope_sha256' => hash( 'sha256', $rollback_json ) ) );
		$record = MAD4B_SCP_Mutation_Manager::get( $mutation_id );
		$evidence = array(
			'mutation_id' => $mutation_id,
			'before_sha256' => $before_hash,
			'after_sha256' => $after_hash,
			'verified' => true,
			'reversible' => true,
			'restore_contract' => $contract,
			'undo_expires_at' => $record ? $record['undo_expires_at'] : '',
		);
		if ( $query_journal ) $evidence['rollback_receipt_retained_on_server'] = true;
		if ( is_array( $result ) ) return array_merge( $result, $evidence );
		return array_merge( array( 'result' => $result ), $evidence );
		} finally {
			// Provider side effects with an uncommitted journal must remain fenced.
			if ( $journal_scope_uncertain && null !== $scope && method_exists( $adapter, 'retain_reversible_scope' ) ) {
				$adapter->retain_reversible_scope( $scope );
			}
			if ( null !== $scope ) $adapter->release_reversible_scope( $scope );
		}
	}

    /** Validation within the original executing path only; never resumes or closes a historical journal. */
    private static function native_completion_error(string $mutation,array $before,string $beforeHash,string $rollback,array $preimage,array $input,$after):?string {
        $value=$input['value']??null;$id=$before['target']['post_id']??null;$field=$before['target']['field']??null;
        $row=MAD4B_SCP_Mutation_Manager::get($mutation);
        $stage=($before['state']['value']??null)===$value?'native_hooks_not_required':'native_hooks_returned';
        if(!is_string($value)||!is_int($id)||!is_string($field)||!is_array($row)||($row['status']??null)!=='executing'||
            ($row['verification_code']??null)!==$stage||($row['after_sha256']??null)!==''||($row['error_code']??null)!==''||
            ($row['before_sha256']??null)!==$beforeHash||($row['rollback_payload_sha256']??null)!==hash('sha256',$rollback)||
            ($row['target_id']??null)!==($before['target_id']??null)||($row['ability_name']??null)!=='jetengine/update-post-meta')
            return 'mad4b_jetengine_native_effect_checkpoint_uncertain';
        if(!is_array($after))return 'mad4b_jetengine_native_postcommit_uncertain';
        if($after!==['exists'=>true,'value'=>$value])return 'mad4b_jetengine_native_postcommit_changed';
        $read=MAD4B_SCP_Resource_Registry::observe_native_field_parity($id,$field);
        if(($read['state']??null)!=='SCALAR_VALUE_MATCH'||($read['storage']??null)!=='jetengine_custom_post_meta'||
            ($read['resource_identity_sha256']??null)!==($preimage['resource_identity_sha256']??null)||
            ($read['storage_row_identity_sha256']??null)!==($preimage['storage_row_identity_sha256']??null)||
            ($read['native_state_sha256']??null)!==self::state_hash($after))return 'mad4b_jetengine_native_postcommit_uncertain';
        return null;
    }

	/** Compare a recorded verified result against the original native reader.
	 * This never invokes restore, grants or changes mutation state. */
	public static function observe_verified_readback(MAD4B_SCP_Adapter_Base $adapter,string $ability,string $mutation,string $targetType,string $targetId,array $target,array $beforeState,array $afterState,string $beforeSha,string $afterSha){
		$hold=static fn()=>new WP_Error('mad4b_mutation_readback_unavailable','Exact mutation journal evidence is unavailable or mismatched.');
		if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$mutation)||
			!preg_match('/^[a-f0-9]{64}$/D',$beforeSha)||!preg_match('/^[a-f0-9]{64}$/D',$afterSha)||
			!hash_equals($beforeSha,self::state_hash($beforeState))||!hash_equals($afterSha,self::state_hash($afterState)))return $hold();
		$contract=$adapter->reversible_contract_for($ability);
		if($contract===''||!$adapter->is_available()||!class_exists('MAD4B_SCP_Database_Transaction_Guard')||
			MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return $hold();
		$read=static fn()=>MAD4B_SCP_Mutation_Manager::get($mutation);
		$r=$read();
		if(!is_array($r)||($r['mutation_id']??null)!==$mutation||($r['status']??null)!=='verified'||
			($r['verification_code']??null)!=='provider_readback_recorded'||($r['error_code']??null)!==''||
			(int)($r['reversible']??0)!==1||($r['ability_name']??null)!==$ability||
			($r['provider']??null)!==($adapter->provider_key()?:$adapter->id())||
			($r['target_type']??null)!==$targetType||($r['target_id']??null)!==$targetId||
			($r['before_sha256']??null)!==$beforeSha||($r['after_sha256']??null)!==$afterSha||
			!is_string($r['rollback_payload']??null)||strlen($r['rollback_payload'])>self::MAX_ROLLBACK_BYTES)return $hold();
		$payload=self::decode_payload($r);
		if(is_wp_error($payload)||$payload['adapter_id']!==$adapter->id()||$payload['restore_contract']!==$contract||
			$payload['target']!==$target||$payload['state']!==$beforeState)return $hold();
		$current=$adapter->read_reversible_state($ability,$target);
		if(!is_array($current)||$current!==$adapter->read_reversible_state($ability,$target)||
			$r!==$read()||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return $hold();
		$sha=self::state_hash($current);
		return ['contract'=>'mad4b.mutation-native-readback-observation.v1','mutation_id'=>$mutation,
			'journal_payload_sha256'=>$r['rollback_payload_sha256'],'recorded_after_sha256'=>$afterSha,'observed_sha256'=>$sha,
			'state'=>hash_equals($afterSha,$sha)?'NATIVE_RECORDED_POSTIMAGE_MATCH':'NATIVE_RECORDED_POSTIMAGE_DRIFT',
			'journal_target_matched'=>true,'native_state_matches'=>hash_equals($afterSha,$sha),
			'physical_postimage_verified'=>false,'snapshot_certified'=>false,'authorizing'=>false,'execution_ready'=>false];
	}



	/** Original rollback envelope with optional, non-authorizing evidence.
	 * Evidence must never change the rollback size limit or legacy eligibility. */
	public static function encode_rollback_envelope(MAD4B_SCP_Adapter_Base $adapter,string $ability,array $snapshot) {
		$before=self::validate_snapshot($snapshot);if(is_wp_error($before))return $before;
		$contract=$adapter->reversible_contract_for($ability);
		if($contract==='')return new WP_Error('mad4b_reversible_contract_missing','Adapter write has no certified reversible contract.');
		$rollback=['contract'=>self::ROLLBACK_CONTRACT,'adapter_id'=>$adapter->id(),'ability'=>$ability,
			'restore_contract'=>$contract,'target'=>$before['target'],'state'=>$before['state']];
		$json=wp_json_encode($rollback,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
		if(!is_string($json))return new WP_Error('mad4b_reversible_rollback_encode_failed','Adapter rollback state could not be encoded.');
		if(strlen($json)>self::MAX_ROLLBACK_BYTES)return new WP_Error('mad4b_reversible_rollback_too_large','Adapter rollback state exceeds the certified in-database limit.');
		try{$evidence=self::observe_scalar_storage_preimage($ability,$before);}catch(Throwable $e){$evidence=null;}
		if($evidence!==null){
			$with=wp_json_encode($rollback+['storage_preimage'=>$evidence],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
			if(is_string($with)&&strlen($with)<=self::MAX_ROLLBACK_BYTES)$json=$with;
		}
		return $json;
	}

	/** Capture a prospective storage-bound scalar preimage for the original
	 * rollback envelope. Exact registered selectors only; no new writer. */
	public static function observe_scalar_storage_preimage(string $ability,array $snapshot):?array {
		if(!current_user_can('manage_options')||!is_array($target=$snapshot['target']??null)||!is_array($state=$snapshot['state']??null)||
			count($state)!==2||($state['exists']??null)!==true||!is_string($state['value']??null)||strlen($state['value'])>262144||is_serialized($state['value']))return null;
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		require_once __DIR__.'/class-mad4b-scp-resource-registry.php';
		$d='MAD4B_SCP_Progressive_Operation_Discovery';$r='MAD4B_SCP_Resource_Registry';
		$b=$d::observe_registered_impact($ability);
		if(!$b||($b['selector_kind']??null)!=='post_meta'||isset($b['field_map'])||count($target)!==2||
			!is_int($id=$target[$b['id_parameter']]??null)||!is_string($key=$target[$b['key_parameter']]??null)||!current_user_can('read_post',$id))return null;
		$parity=$r::observe_native_field_parity($id,$key);
		if(($parity['state']??null)!=='SCALAR_VALUE_MATCH'||($parity['native_state_sha256']??null)!==self::state_hash($state)||
			$b!==$d::observe_registered_impact($ability)||$parity!==$r::observe_native_field_parity($id,$key))return null;
		$out=['contract'=>'mad4b.scalar-storage-preimage.v1','ability'=>$ability,'registration_sha256'=>$b['registration_sha256'],
			'post_id'=>$id,'field'=>$key,'storage'=>$parity['storage'],'resource_identity_sha256'=>$parity['resource_identity_sha256'],
			'storage_row_identity_sha256'=>$parity['storage_row_identity_sha256'],'field_state_sha256'=>$parity['field_state_sha256'],
			'inventory_observation_sha256'=>$parity['inventory_observation_sha256'],'native_state_sha256'=>$parity['native_state_sha256'],
			'authorizing'=>false,'snapshot_certified'=>false];
		$out['evidence_sha256']=hash('sha256',serialize($out));return $out;
	}

    /** Compare recorded exact field identity and state, not unrelated inventory.
     * Evidence only; successful comparison cannot authorize a mutation. */
    /** Recompare the original scalar preimage inside an already owned custom
     * storage range lock. No nested transaction, mutation or new authorization. */
    public static function observe_locked_custom_preimage( string $ability, array $snapshot, array $recorded, array $lease, ?array &$internalTarget = null ): array {
        $internalTarget=null;
        $out = ['contract'=>'mad4b.locked-custom-preimage-review.v1','state'=>'LOCKED_PREIMAGE_UNQUALIFIED','authorizing'=>false,'execution_ready'=>false,'mutation_qualified'=>false];
        if (!current_user_can('manage_options') || ($recorded['contract']??null)!=='mad4b.scalar-storage-preimage.v1' ||
            ($recorded['ability']??null)!==$ability || ($recorded['storage']??null)!=='jetengine_custom_post_meta' ||
            ($recorded['authorizing']??null)!==false || ($recorded['snapshot_certified']??null)!==false) return $out;
        $material=$recorded; $digest=$material['evidence_sha256']??null; unset($material['evidence_sha256']);
        if(!is_string($digest)||!hash_equals(hash('sha256',serialize($material)),$digest))return $out;
        if(!is_array($target=$snapshot['target']??null)||!is_array($state=$snapshot['state']??null)||count($target)!==2||
            count($state)!==2||($state['exists']??null)!==true||!is_string($state['value']??null)||strlen($state['value'])>262144||is_serialized($state['value'])||
            ($recorded['native_state_sha256']??null)!==self::state_hash($state))return $out;
        require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
        require_once __DIR__.'/class-mad4b-scp-resource-registry.php';
        $d='MAD4B_SCP_Progressive_Operation_Discovery';$r='MAD4B_SCP_Resource_Registry';$g='MAD4B_SCP_Database_Transaction_Guard';
        try {
            if(!is_callable([$g,'observe_owned_transaction'])||is_wp_error($g::observe_owned_transaction($lease)))return $out;
            $b=$d::observe_registered_impact($ability);
            if(!$b||($b['selector_kind']??null)!=='post_meta'||isset($b['field_map'])||($recorded['registration_sha256']??null)!==$b['registration_sha256']||
                !is_int($id=$target[$b['id_parameter']]??null)||!is_string($field=$target[$b['key_parameter']]??null)||
                ($recorded['post_id']??null)!==$id||($recorded['field']??null)!==$field||!current_user_can('read_post',$id))return $out;
            $type=get_post_type($id);$def=is_string($type)?get_post_type_object($type):null;
            if(!$def||!$def->public||in_array($type,['shop_order','shop_order_refund','shop_coupon','fluentform','fluentform_submissions','attachment'],true))return $out;
            $read=$r::inspect_owned_custom_post_meta($type.':'.$id,$lease,$field,true,['key'=>$field,'value'=>$state['value']],true,$locator);
            $lock=$read['range_lock_observation']??[];
            if(($lock['state']??null)!=='INDEXED_LOCKING_READ_COMPLETED'||($lock['core_shadow_absent_under_lock']??null)!==true||
                ($lock['post_identity_locking_read']??null)!==true||($read['scalar_parity']??null)!==true||
                ($lock['resource_identity_sha256']??null)!==($recorded['resource_identity_sha256']??null)||
                ($lock['storage_row_identity_sha256']??null)!==($recorded['storage_row_identity_sha256']??null)||
                ($read['field_inventory']['fields'][$field]['state_sha256']??null)!==($recorded['field_state_sha256']??null)||
                $b!==$d::observe_registered_impact($ability)||is_wp_error($g::observe_owned_transaction($lease)))return $out;
            $internalTarget=$locator;
            $out['state']='LOCKED_CUSTOM_PREIMAGE_MATCH';$out['preimage_sha256']=$digest;
            $out['storage_row_identity_sha256']=$lock['storage_row_identity_sha256'];$out['resource_identity_sha256']=$lock['resource_identity_sha256'];
            $out['review_sha256']=hash('sha256',serialize($out));return $out;
        }catch(Throwable $e){return $out;}
    }

    public static function scalar_preimage_continuity( string $ability, array $snapshot, $recorded ): bool {
        if ( ! is_array( $recorded ) || ( $recorded['contract'] ?? null ) !== 'mad4b.scalar-storage-preimage.v1' ||
            ( $recorded['ability'] ?? null ) !== $ability || ( $recorded['authorizing'] ?? null ) !== false || ( $recorded['snapshot_certified'] ?? null ) !== false ) return false;
        $digest = $recorded['evidence_sha256'] ?? null;
        $material = $recorded; unset( $material['evidence_sha256'] );
        if ( ! is_string( $digest ) || ! hash_equals( hash( 'sha256', serialize( $material ) ), $digest ) ) return false;
        try { $current = self::observe_scalar_storage_preimage( $ability, $snapshot ); }
        catch ( Throwable $e ) { return false; }
        if ( ! is_array( $current ) ) return false;
        foreach ( array( 'contract', 'ability', 'registration_sha256', 'post_id', 'field', 'storage', 'resource_identity_sha256', 'storage_row_identity_sha256', 'field_state_sha256', 'native_state_sha256' ) as $key ) {
            if ( ! isset( $recorded[$key], $current[$key] ) || $recorded[$key] !== $current[$key] ) return false;
        }
        return true;
    }

	/** Observe a bounded existing scalar preimage from the original mutation
	 * record, without returning its value or treating its digest as authority. */
	public static function observe_recorded_scalar_preimage(MAD4B_SCP_Adapter_Base $adapter,string $ability,string $mutation,string $targetType,string $targetId,array $target):array {
		$out=['contract'=>'mad4b.recorded-scalar-preimage-review.v1','state'=>'JOURNAL_PREIMAGE_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'desired_value_verified'=>false,'historical_storage_identity_verified'=>false];
		if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$mutation)||
			!class_exists('MAD4B_SCP_Database_Transaction_Guard')||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return $out;
		$r=MAD4B_SCP_Mutation_Manager::get($mutation);
		if(!is_array($r)||!is_string($r['rollback_payload']??null)||strlen($r['rollback_payload'])>self::MAX_ROLLBACK_BYTES||
			($r['target_type']??null)!==$targetType||($r['target_id']??null)!==$targetId||($r['ability_name']??null)!==$ability)return $out;
		$p=self::decode_payload($r);
		if(is_wp_error($p)||$p['target']!==$target||$p['adapter_id']!==$adapter->id())return $out;
		$scalar=static fn($v)=>is_array($v)&&count($v)===2&&($v['exists']??null)===true&&is_string($v['value']??null)&&strlen($v['value'])<=262144&&!is_serialized($v['value']);
		if(!$scalar($p['state']))return $out;
		$current=$adapter->read_reversible_state($ability,$target);
		if(!$scalar($current))return $out;
		if(self::state_hash($current)!==($r['after_sha256']??null)){$out['state']='RECORDED_POSTIMAGE_NOT_CURRENT';return $out;}
		$observed=self::observe_verified_readback($adapter,$ability,$mutation,$targetType,$targetId,$target,$p['state'],$current,(string)($r['before_sha256']??''),(string)$r['after_sha256']);
		if(is_wp_error($observed)||!$observed['native_state_matches']||$r!==MAD4B_SCP_Mutation_Manager::get($mutation))return $out;
		if(array_key_exists('storage_preimage',$p)){
			$out['state']='RECORDED_STORAGE_EVIDENCE_MISMATCH';
			$old=$p['storage_preimage'];if(!is_array($old))return $out;
			$copy=$old;unset($copy['evidence_sha256']);
			if(($old['evidence_sha256']??null)!==hash('sha256',serialize($copy)))return $out;
			try{$now=self::observe_scalar_storage_preimage($ability,['target'=>$target,'state'=>$current]);}catch(Throwable $e){$now=null;}
			if($now===null||array_keys($old)!==array_keys($now)||$old['native_state_sha256']!==$r['before_sha256']||
				$now['native_state_sha256']!==$r['after_sha256'])return $out;
			foreach(['field_state_sha256','inventory_observation_sha256','native_state_sha256','evidence_sha256'] as $k){
				if(!is_string($old[$k])||!preg_match('/^[a-f0-9]{64}$/D',$old[$k]))return $out;
				unset($copy[$k],$now[$k]);
			}
			if($copy!==$now||$r!==MAD4B_SCP_Mutation_Manager::get($mutation))return $out;
			$out['recorded_storage_identity_matches']=true;
			$out['recorded_storage_evidence_sha256']=$old['evidence_sha256'];
			$out['recorded_field_state_sha256']=$old['field_state_sha256'];
			$out['recorded_inventory_sha256']=$old['inventory_observation_sha256'];
			$out['resource_identity_sha256']=$old['resource_identity_sha256'];
			$out['storage_row_identity_sha256']=$old['storage_row_identity_sha256'];
			$out['registration_sha256']=$old['registration_sha256'];
		}
		$out['state']='RECORDED_SCALAR_PREIMAGE_MATCHED';$out['mutation_id']=$mutation;
		$out['journal_payload_sha256']=$observed['journal_payload_sha256'];$out['recorded_before_sha256']=$r['before_sha256'];$out['recorded_after_sha256']=$r['after_sha256'];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}
	/** Join the original verified mutation to its exact local audit receipt.
	 * A consistent local chain is not an external signature or repair approval. */
	public static function observe_scalar_journal_audit(MAD4B_SCP_Adapter_Base $adapter,string $ability,string $mutation,string $targetType,string $targetId,array $target):array {
		$out=['contract'=>'mad4b.scalar-journal-audit-review.v1','state'=>'JOURNAL_AUDIT_UNAVAILABLE','authorizing'=>false,'execution_ready'=>false,'desired_value_verified'=>false,'external_anchor_verified'=>false];
		$read=static fn()=>self::observe_recorded_scalar_preimage($adapter,$ability,$mutation,$targetType,$targetId,$target);
		$pre=$read();if(($pre['recorded_storage_identity_matches']??false)!==true){$out['state']='STORAGE_BOUND_JOURNAL_REQUIRED';return $out;}
		if(!class_exists('MAD4B_SCP_Audit'))return $out;
		$audit=MAD4B_SCP_Audit::observe_reversible_mutation_receipt($mutation,$ability,$adapter->id(),$adapter->provider_key()?:$adapter->id(),$targetType,$targetId,$pre['recorded_before_sha256'],$pre['recorded_after_sha256'],$pre['journal_payload_sha256']);
		if(($audit['state']??null)!=='LOCAL_AUDIT_RECEIPT_MATCH'){$out['state']=$audit['state'];return $out;}
		if($pre!==$read()){$out['state']='JOURNAL_REVIEW_CHANGED';return $out;}
		$out['state']='LOCAL_JOURNAL_AND_AUDIT_MATCH';$out['mutation_id']=$mutation;$out['preimage_review_sha256']=$pre['review_sha256'];
		$out['audit_receipt_sha256']=$audit['receipt_sha256'];$out['audit_head_sha256']=$audit['audit_head_sha256'];
		foreach(['receipt_sequence','audit_head_sequence','later_audit_event_count','later_audit_review_required','later_mutation_conflicts_excluded','suffix_review'] as $k)$out[$k]=$audit[$k];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}
	/** Recover the declared historical target from a matched local receipt.
	 * The supplied summary is a lookup hint, not authenticated evidence on its own. */
	public static function observe_journal_target_scope(array $summary):?array {
		if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9-]{36}$/D',(string)($summary['mutation_id']??''))||
			!class_exists('MAD4B_SCP_Database_Transaction_Guard')||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return null;
		$mutation=$summary['mutation_id'];$r=MAD4B_SCP_Mutation_Manager::get($mutation);
		if(!is_array($r)||($r['status']??null)!=='verified'||($r['verification_code']??null)!=='provider_readback_recorded'||
			($r['error_code']??null)!==''||!is_string($r['rollback_payload']??null)||strlen($r['rollback_payload'])>self::MAX_ROLLBACK_BYTES)return null;
		foreach(['ability'=>'ability_name','provider'=>'provider','target_type'=>'target_type','target_id'=>'target_id','before_sha256'=>'before_sha256','after_sha256'=>'after_sha256','journal_envelope_sha256'=>'rollback_payload_sha256'] as $k=>$column)
			if(!is_string($summary[$k]??null)||$summary[$k]!==($r[$column]??null))return null;
		$p=self::decode_payload($r);if(is_wp_error($p)||$p['adapter_id']!==($summary['adapter']??null)||self::state_hash($p['state'])!==$r['before_sha256'])return null;
		$d='MAD4B_SCP_Progressive_Operation_Discovery';if(!is_callable([$d,'observe_registered_impact']))return null;
		$b=$d::observe_registered_impact($p['ability']);$target=$p['target'];
		if(!$b||$b['selector_kind']!=='post_meta'||isset($b['field_map'])||count($target)!==2||
			!is_int($id=$target[$b['id_parameter']]??null)||$id<1||!is_string($key=$target[$b['key_parameter']]??null)||
			!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,190}$/D',$key)||!current_user_can('read_post',$id)||
			MAD4B_SCP_Policy::is_sensitive_database_column($key)||$r['target_id']!==$id.':'.$key)return null;
		$old=$p['storage_preimage']??null;if(!is_array($old))return null;
		$copy=$old;unset($copy['evidence_sha256']);
		if(($old['evidence_sha256']??null)!==hash('sha256',serialize($copy))||($old['contract']??null)!=='mad4b.scalar-storage-preimage.v1'||
			($old['registration_sha256']??null)!==$b['registration_sha256']||($old['post_id']??null)!==$id||($old['field']??null)!==$key||
			($old['native_state_sha256']??null)!==$r['before_sha256']||$r!==MAD4B_SCP_Mutation_Manager::get($mutation)||$b!==$d::observe_registered_impact($p['ability']))return null;
		return ['post_id'=>$id,'field'=>$key,'ability'=>$p['ability'],'identity_selectors'=>$target,'registration_sha256'=>$b['registration_sha256'],'declared_target_matched'=>true,'effect_scope_verified'=>false,'authorizing'=>false];
	}

	public static function can_undo_record( array $record ) {
		if ( empty( $record['reversible'] ) ) return false;
		$status = isset( $record['status'] ) ? (string) $record['status'] : '';
		$verified = 'verified' === $status;
		$recoverable_failure = 'verification_failed' === $status && ! empty( $record['after_sha256'] );
		if ( ! $verified && ! $recoverable_failure ) return false;
		$payload = self::decode_payload( $record );
		return ! is_wp_error( $payload );
	}

	public static function undo( $mutation_id ) {
		global $wpdb;
		$record = MAD4B_SCP_Mutation_Manager::get( $mutation_id );
		if ( ! $record ) return new WP_Error( 'mad4b_mutation_missing', 'Mutation record was not found.' );
		if ( ! self::can_undo_record( $record ) ) return new WP_Error( 'mad4b_undo_not_reversible', 'Mutation is not a verified or safely recoverable reversible operation.' );
		if ( empty( $record['undo_expires_at'] ) || strtotime( $record['undo_expires_at'] . ' UTC' ) < time() ) return new WP_Error( 'mad4b_undo_expired', 'Undo window has expired.' );
		$payload = self::decode_payload( $record );
		if ( is_wp_error( $payload ) ) return $payload;
		$adapter = MAD4B_SCP_Adapter_Registry::instance()->get( $payload['adapter_id'] );
		if ( ! $adapter instanceof MAD4B_SCP_Adapter_Base ) return new WP_Error( 'mad4b_undo_adapter_missing', 'The adapter required to restore this mutation is not registered.' );
		$expected_contract = $adapter->reversible_contract_for( $record['ability_name'] );
		if ( '' === $expected_contract || ! hash_equals( (string) $payload['restore_contract'], $expected_contract ) ) return new WP_Error( 'mad4b_undo_contract_drift', 'The registered adapter restore contract no longer matches the recorded mutation.' );
		$provider_guard = self::provider_restore_guard( $adapter, $record );
		if ( is_wp_error( $provider_guard ) ) return $provider_guard;

		if ( ! MAD4B_SCP_Policy::can_mutate() ) return new WP_Error( 'mad4b_mutation_disabled', 'Mutation/NHI authority is required for undo.' );
		$identity = MAD4B_SCP_Identity_Context::current();
		if ( is_wp_error( $identity ) ) return $identity;
        $principal = MAD4B_SCP_Mutation_Principal::owner_for_undo(
            $identity, $record, $adapter, $payload['target'] );
        if ( is_wp_error( $principal ) ) return $principal;
        $agent = $principal['actor'];

		$undo_scope = null;
		$undo_intent_incomplete = false;
		if ( method_exists( $adapter, 'acquire_reversible_undo_scope' ) && method_exists( $adapter, 'release_reversible_scope' ) ) {
			$undo_scope = $adapter->acquire_reversible_undo_scope( $record['ability_name'], $payload['target'] );
			if ( is_wp_error( $undo_scope ) ) return $undo_scope;
		}
		try {
		$fresh = MAD4B_SCP_Mutation_Manager::get( $mutation_id );
		if ( ! $fresh || ! self::can_undo_record( $fresh ) ) return new WP_Error( 'mad4b_undo_journal_changed', 'Undo journal changed before provider lock was acquired.' );
        $record = $fresh;
        $locked_principal = MAD4B_SCP_Mutation_Principal::owner_for_undo(
            $identity, $record, $adapter, $payload['target'] );
        if ( is_wp_error( $locked_principal ) ) return $locked_principal;
		$current = $adapter->read_reversible_state( $record['ability_name'], $payload['target'] );
		if ( is_wp_error( $current ) ) return $current;
		$current_hash = self::state_hash( $current );
		if ( empty( $record['after_sha256'] ) || ! hash_equals( (string) $record['after_sha256'], $current_hash ) ) return new WP_Error( 'mad4b_undo_state_drift', 'Provider state changed after the recorded mutation; automatic undo refuses to overwrite newer work.', array( 'current_sha256' => $current_hash ) );


		// Claim the original journal row BEFORE any provider side effect.
		// A CAS transition is the durable undo intent and prevents a second
		// Admin/MCP request from repeating restoration after interruption.
		$t = MAD4B_SCP_Schema::tables();
		$now = gmdate( 'Y-m-d H:i:s' );
		$recovery_id = wp_generate_uuid4();
		$undo_approval_ticket_id = isset( $identity['approval_ticket_id'] ) && '' !== $identity['approval_ticket_id'] ? $identity['approval_ticket_id'] : null;
		$claimed = $wpdb->update( $t['mutations'],
			array( 'status' => 'undo_pending', 'verification_code' => 'undo_intent_claimed', 'updated_at' => $now ),
			array( 'mutation_id' => (string) $mutation_id, 'status' => (string) $record['status'] ),
			array( '%s', '%s', '%s' ), array( '%s', '%s' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( 1 === $claimed ) $undo_intent_incomplete = true;
		if ( 1 !== $claimed ) return new WP_Error(
			'mad4b_undo_intent_claim_failed',
			'Undo intent could not be claimed atomically; no restore was attempted.',
			array( 'mutation_id' => $mutation_id, 'recovery_required' => true, 'blind_retry_allowed' => false )
		);

		// A separate child journal records the exact parent, actor and observed
		// after-state BEFORE restoration. If this insert fails, the parent stays
		// undo_pending: reconciliation, never an untracked retry.
		$undo_row = array(
			'mutation_id' => $recovery_id,
			'request_id' => isset( $identity['request_id'] ) ? $identity['request_id'] : MAD4B_SCP_Identity_Context::request_id(),
			'parent_mutation_id' => $mutation_id,
            'principal_type' => $principal['principal_type'],
            'agent_id' => $principal['agent_id'],
            'subject_type' => $principal['subject_type'],
            'subject_fingerprint' => $principal['subject_fingerprint'],
            'wp_user_id' => $principal['wp_user_id'],
			'server_id' => 'mad4b-admin',
			'ability_name' => 'mad4b/mutation-undo',
			'provider' => (string) $record['provider'],
			'provider_version' => (string) $record['provider_version'],
			'target_type' => (string) $record['target_type'],
			'target_id' => (string) $record['target_id'],
			'approval_ticket_id' => $undo_approval_ticket_id,
			'impact' => 'high',
			'status' => 'planned',
			'reversible' => 0,
			'before_sha256' => $current_hash,
			'after_sha256' => '',
			'rollback_payload' => null,
			'rollback_payload_sha256' => '',
			'undo_expires_at' => null,
			'verification_code' => 'undo_intent_reserved',
			'error_code' => '',
			'created_at' => $now,
			'updated_at' => $now,
		);
		// Preserve numeric principal and reversibility types in the durable child journal.
		$undo_formats = array();
		foreach ( array_keys( $undo_row ) as $column ) {
			$undo_formats[] = in_array( $column, array( 'agent_id', 'wp_user_id', 'reversible' ), true ) ? '%d' : '%s';
		}
		$inserted = $wpdb->insert( $t['mutations'], $undo_row, $undo_formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( 1 !== $inserted ) return self::undo_recovery_required( $mutation_id, $recovery_id, 'Undo child intent could not be persisted before restore.' );
		if ( 1 !== self::update_record( $recovery_id, array( 'status' => 'executing', 'verification_code' => 'undo_restore_started' ) ) ) {
			return self::undo_recovery_required( $mutation_id, $recovery_id, 'Undo child intent could not enter executing state.' );
		}

		try {
			$restored = $adapter->restore_reversible_state( $record['ability_name'], $payload['target'], $payload['state'], $record );
		} catch ( Throwable $e ) {
			return self::undo_recovery_required( $mutation_id, $recovery_id, 'Provider restore threw; state is uncertain and must be reconciled.' );
		}
		if ( is_wp_error( $restored ) ) {
			return self::undo_recovery_required( $mutation_id, $recovery_id, 'Provider restore reported failure; any side effect requires reconciliation.' );
		}
		$readback = $adapter->read_reversible_state( $record['ability_name'], $payload['target'] );
		if ( is_wp_error( $readback ) || ! is_array( $readback ) ) {
			return self::undo_recovery_required( $mutation_id, $recovery_id, 'Post-restore provider readback failed.' );
		}
		$restored_hash = self::state_hash( $readback );
		if ( empty( $record['before_sha256'] ) || ! hash_equals( (string) $record['before_sha256'], $restored_hash ) ) {
			return self::undo_recovery_required( $mutation_id, $recovery_id, 'Restore readback does not match the recorded before-state.', 'mad4b_undo_verification_failed' );
		}

		if ( 1 !== self::update_record( $recovery_id, array(
			'status' => 'undone', 'after_sha256' => $restored_hash,
			'verification_code' => 'adapter_restore_readback_match', 'error_code' => ''
		) ) ) return self::undo_recovery_required( $mutation_id, $recovery_id, 'Undo readback could not be committed to its child journal.' );
		$original_done = $wpdb->update( $t['mutations'],
			array( 'status' => 'undone', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'mutation_id' => (string) $mutation_id, 'status' => 'undo_pending' ),
			array( '%s', '%s' ), array( '%s', '%s' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( 1 !== $original_done ) return self::undo_recovery_required( $mutation_id, $recovery_id, 'Undo child was verified but the original mutation could not be finalized.' );
		$undo_intent_incomplete = false;
		MAD4B_SCP_Audit::record( 'mad4b/mutation-undo', array( 'mutation_id' => $mutation_id, 'recovery_mutation_id' => $recovery_id, 'provider' => $record['provider'], 'target_type' => $record['target_type'], 'target_id' => $record['target_id'], 'restored_sha256' => $restored_hash, 'approval_ticket_id' => $undo_approval_ticket_id ) );
		return array( 'status' => 'undone', 'original_mutation_id' => $mutation_id, 'recovery_mutation_id' => $recovery_id, 'restored_sha256' => $restored_hash, 'verified' => true, 'restore_contract' => $payload['restore_contract'] );
		} finally {
			if ( $undo_intent_incomplete && null !== $undo_scope && method_exists( $adapter, 'retain_reversible_scope' ) ) {
				$adapter->retain_reversible_scope( $undo_scope );
			}
			if ( null !== $undo_scope ) $adapter->release_reversible_scope( $undo_scope );
		}
	}

	private static function finalize_provider_failure( $adapter, $ability_name, $provider, $mutation_id, array $before, $before_hash, $error, $error_code ) {
        // A Query Builder error cannot certify an arbitrary observed row as
        // our own effect. Retain the original preimage, but require independent
        // reconciliation before any retry or undo of an uncertain mutation.
        if ( 'jetengine/update-existing-query' === $ability_name && 'jetengine' === $provider ) {
            $row = MAD4B_SCP_Mutation_Manager::get( $mutation_id );
            if ( ! is_array( $row ) || ( $row['status'] ?? null ) !== 'executing' ||
                ( $row['ability_name'] ?? null ) !== $ability_name || ( $row['provider'] ?? null ) !== $provider ||
                ( $row['target_type'] ?? null ) !== $before['target_type'] || ( $row['target_id'] ?? null ) !== $before['target_id'] ||
                ( $row['before_sha256'] ?? null ) !== $before_hash || ( $row['after_sha256'] ?? null ) !== '' ||
                ! is_string( $row['rollback_payload_sha256'] ?? null ) )
                return self::journal_recovery_error( $mutation_id, 'Query uncertainty journal identity changed.' );
            global $wpdb;
            $table = MAD4B_SCP_Schema::tables()['mutations'];
            if ( 1 !== $wpdb->update( $table, array( 'status' => 'verification_failed', 'verification_code' => 'query_reconciliation_required',
                'error_code' => $error_code, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ),
                array( 'mutation_id' => $mutation_id, 'status' => 'executing', 'before_sha256' => $before_hash,
                    'after_sha256' => '', 'rollback_payload_sha256' => $row['rollback_payload_sha256'] ) ) )
                return self::journal_recovery_error( $mutation_id, 'Query uncertainty could not be persisted.' );
            $evidence = self::failure_evidence( $mutation_id, $ability_name, $provider, $before, $before_hash, '', 'verification_failed', false );
            $evidence['postcondition_recovery']['retry_reclaim_eligible'] = false;
            $evidence['postcondition_recovery']['reconciliation_required'] = true;
            return self::attach_failure_evidence( $error, $evidence );
        }
        // Native commit, cache and hook uncertainty are not undo evidence.
        // A logical read may be stale or reflect only one of several effects.
        $nativeUncertain=[
            'mad4b_jetengine_native_cache_delivery_uncertain'=>'native_cache_delivery_unconfirmed',
            'mad4b_jetengine_native_hooks_uncertain'=>'native_hooks_delivery_unconfirmed',
            'mad4b_jetengine_native_postcommit_uncertain'=>'native_postcommit_readback_unconfirmed',
            'mad4b_jetengine_native_postcommit_changed'=>'native_postcommit_readback_changed',
            'mad4b_jetengine_native_commit_uncertain'=>'native_commit_unconfirmed',
            'mad4b_jetengine_native_rollback_uncertain'=>'native_rollback_unconfirmed',
            'mad4b_jetengine_native_effect_checkpoint_uncertain'=>'native_effect_checkpoint_unconfirmed',
        ];
        if ($adapter instanceof MAD4B_SCP_JetEngine_Adapter && $ability_name==='jetengine/update-post-meta' &&
            isset($nativeUncertain[$error_code]) && is_wp_error($error) && $error->get_error_code()===$error_code) {
            // Preserve a durable stage, if present, rather than overwrite it
            // with a transient error classification. The error code is separate.
            global $wpdb;
            $row=MAD4B_SCP_Mutation_Manager::get($mutation_id);
            if(!is_array($row)||($row['status']??null)!=='executing'||($row['ability_name']??null)!==$ability_name||
                ($row['provider']??null)!==$provider||($row['target_type']??null)!==($before['target_type']??null)||
                ($row['target_id']??null)!==($before['target_id']??null)||($row['before_sha256']??null)!==$before_hash||
                ($row['after_sha256']??null)!=='')return self::journal_recovery_error($mutation_id,'Native uncertainty journal identity changed.');
            $stage=$row['verification_code']??'';
            $checkpoint=in_array($stage,self::native_effect_checkpoints(),true)?$stage:null;
            if($stage!==''&&$checkpoint===null)return self::journal_recovery_error($mutation_id,'Native uncertainty journal stage is unrecognized.');
            $table=MAD4B_SCP_Schema::tables()['mutations'];
            if(1!==$wpdb->update($table,['status'=>'verification_failed','error_code'=>$error_code,
                'verification_code'=>$checkpoint??$nativeUncertain[$error_code],'updated_at'=>gmdate('Y-m-d H:i:s')],
                ['mutation_id'=>$mutation_id,'status'=>'executing','verification_code'=>$stage,'before_sha256'=>$before_hash,
                 'after_sha256'=>'','rollback_payload_sha256'=>$row['rollback_payload_sha256']]))
                return self::journal_recovery_error($mutation_id,'Native transaction or effect uncertainty could not be recorded.');
            $evidence=self::failure_evidence($mutation_id,$ability_name,$provider,$before,$before_hash,'','verification_failed',false);
            $evidence['native_effect_checkpoint']=$checkpoint;
            $evidence['native_failure_classification']=$nativeUncertain[$error_code];
            // Do not make an observed-after hash from a provider declaration.
            if($error_code==='mad4b_jetengine_native_cache_delivery_uncertain')$evidence['cache_delivery_state']='unconfirmed';
            if($error_code==='mad4b_jetengine_native_hooks_uncertain')$evidence['native_hooks_delivery_state']='entered_unconfirmed';
            $evidence['postcondition_recovery']['retry_reclaim_eligible']=false;
            $evidence['postcondition_recovery']['reconciliation_required']=true;
            return self::attach_failure_evidence($error,$evidence);
        }
		$declared_not_started = self::provider_declared_not_started( $error );
		$reconcile_call = static function() use ( $adapter, $ability_name, $before ) {
			return $adapter->read_reversible_state( $ability_name, $before['target'] );
		};
		$observed = class_exists( 'MAD4B_SCP_Observability' )
			? MAD4B_SCP_Observability::run_stage( 'reconciliation', $reconcile_call, '', array(
				'ability'=>(string)$ability_name,
				'provider_id'=>sanitize_key((string)$provider),
				'target_sha256'=>hash('sha256',(string)$before['target_id']),
				'failure_code'=>sanitize_key((string)$error_code),
			) )
			: $reconcile_call();
		$after_hash = is_array( $observed ) ? self::state_hash( $observed ) : '';
		$declared_not_started_verified = $declared_not_started
			&& is_array( $observed )
			&& hash_equals( (string) $before_hash, (string) $after_hash );
		if ( $declared_not_started_verified ) {
			if ( 1 !== self::update_record( $mutation_id, array(
				'status' => 'failed',
				'after_sha256' => $after_hash,
				'error_code' => (string) $error_code,
				'verification_code' => 'provider_declared_not_started_verified',
			) ) )  return self::journal_recovery_error( $mutation_id, 'Provider failure evidence could not be finalized.' );
			$evidence = self::failure_evidence( $mutation_id, $ability_name, $provider, $before, $before_hash, $after_hash, 'failed', false );
			return self::attach_failure_evidence( $error, $evidence );
		}
		$changed = false;
		if ( is_array( $observed ) ) {
			$changed = ! hash_equals( (string) $before_hash, (string) $after_hash );
		}

		if ( $changed ) {
			$mutation_status = 'verification_failed';
			if ( 1 !== self::update_record( $mutation_id, array(
				'status' => $mutation_status,
				'after_sha256' => $after_hash,
				'error_code' => (string) $error_code,
				'verification_code' => 'provider_error_after_side_effect',
			) ) )  return self::journal_recovery_error( $mutation_id, 'Provider failure evidence could not be finalized.' );
			$restore_available = true;
		} else {
			$mutation_status = is_wp_error( $observed ) ? 'verification_failed' : 'failed';
			$verification_code = is_wp_error( $observed )
				? ( $declared_not_started ? 'provider_declared_not_started_readback_unverified' : 'provider_error_readback_failed' )
				: 'provider_error_no_observed_side_effect';
			if ( 1 !== self::update_record( $mutation_id, array(
				'status' => $mutation_status,
				'after_sha256' => $after_hash,
				'error_code' => (string) $error_code,
				'verification_code' => $verification_code,
			) ) )  return self::journal_recovery_error( $mutation_id, 'Provider failure evidence could not be finalized.' );
			$restore_available = $declared_not_started && is_wp_error( $observed );
		}

		$evidence = self::failure_evidence( $mutation_id, $ability_name, $provider, $before, $before_hash, $after_hash, $mutation_status, $restore_available );
		return self::attach_failure_evidence( $error, $evidence );
	}

	private static function failure_evidence( $mutation_id, $ability_name, $provider, array $before, $before_hash, $after_hash, $mutation_status, $restore_available ) {
		$postcondition_profile = class_exists( 'MAD4B_SCP_Provider_Postcondition_Profile' ) ? MAD4B_SCP_Provider_Postcondition_Profile::profile( $ability_name ) : array();
		$postcondition_observation = is_array( $postcondition_profile )
			? MAD4B_SCP_Provider_Postcondition_Profile::decision_from_hashes( $postcondition_profile, $before_hash, '', $after_hash, time() )
			: array();
		$postcondition_recovery = is_array( $postcondition_observation ) && class_exists( 'MAD4B_SCP_Provider_Postcondition_Profile' )
			? MAD4B_SCP_Provider_Postcondition_Profile::recovery_decision( $postcondition_observation )
			: array( 'retry_reclaim_eligible' => false, 'blind_retry_allowed' => false, 'reconciliation_required' => true, 'authorizing' => false );
		return array(
			'contract' => self::FAILURE_EVIDENCE_CONTRACT,
			'mutation_id' => (string) $mutation_id,
			'ability' => (string) $ability_name,
			'provider' => sanitize_key( (string) $provider ),
			'target' => array(
				'type' => isset( $before['target_type'] ) ? (string) $before['target_type'] : '',
				'id' => isset( $before['target_id'] ) ? (string) $before['target_id'] : '',
			),
			'before_sha256' => (string) $before_hash,
			'observed_after_sha256' => (string) $after_hash,
			'mutation_status' => (string) $mutation_status,
			'restore_available' => (bool) $restore_available,
			'postcondition_profile' => $postcondition_profile,
			'postcondition_observation' => $postcondition_observation,
			'postcondition_recovery' => $postcondition_recovery,
			'blind_retry_allowed' => false,
		);
	}

	private static function attach_failure_evidence( $error, array $evidence ) {
		if ( ! is_wp_error( $error ) ) $error = new WP_Error( 'mad4b_reversible_provider_failed', 'Adapter mutation failed.' );
		$code = $error->get_error_code();
		$data = $error->get_error_data( $code );
		if ( ! is_array( $data ) ) $data = array();
		$data['mad4b_mutation_evidence'] = $evidence;
		$error->add_data( $data, $code );
		return $error;
	}

	private static function provider_declared_not_started( $error ) {
		if ( ! is_wp_error( $error ) ) return false;
		$code = $error->get_error_code();
		$data = $error->get_error_data( $code );
		if ( ! is_array( $data ) || ! isset( $data['mad4b_execution_state'] ) || ! is_array( $data['mad4b_execution_state'] ) ) return false;
		$state = $data['mad4b_execution_state'];
		return isset( $state['contract'], $state['started'] )
			&& 'mad4b.execution-state.v1' === (string) $state['contract']
			&& false === $state['started'];
	}

	private static function failure_status_from_error( $error ) {
		if ( ! is_wp_error( $error ) ) return 'failed';
		$data = $error->get_error_data( $error->get_error_code() );
		if ( is_array( $data ) && isset( $data['mad4b_mutation_evidence']['mutation_status'] ) ) return (string) $data['mad4b_mutation_evidence']['mutation_status'];
		return 'failed';
	}

	private static function provider_restore_guard( $adapter, array $record ) {
		$status = $adapter->status();
		if ( empty( $status['mutation_requires_certification'] ) ) return true;
		if ( ! class_exists( 'MAD4B_SCP_Provider_Contracts' ) ) return new WP_Error( 'mad4b_provider_contracts_unavailable', 'Adapter undo is denied because the provider certification authority is unavailable.' );
		$provider = $adapter->provider_key();
		if ( '' === $provider || ! hash_equals( (string) $record['provider'], $provider ) ) return new WP_Error( 'mad4b_undo_provider_mismatch', 'Recorded provider no longer matches the registered adapter provider contract.' );
        if ( 'jetengine' === $provider && 'jetengine/update-existing-query' === ( $record['ability_name'] ?? null ) ) {
            $probe = 'MAD4B_SCP_Provider_Behavioral_Recertification';
            if ( class_exists( $probe, false ) && $probe::probe_query_undo_allows( $record ) ) return true;
            $guard = MAD4B_SCP_Provider_Compatibility_Certification::mutation_guard( $provider, $record['ability_name'], (bool) $adapter->is_available(), $adapter );
            return true === $guard ? true : ( is_wp_error( $guard ) ? $guard : new WP_Error( 'mad4b_provider_mutation_not_certified', 'Query undo requires exact ability certification.' ) );
        }
		$guard = MAD4B_SCP_Provider_Contracts::mutation_guard( $provider, (bool) $adapter->is_available() );
		if ( is_wp_error( $guard ) || true !== $guard ) return is_wp_error( $guard ) ? $guard : new WP_Error( 'mad4b_provider_mutation_not_certified', 'Adapter undo is denied until the exact provider runtime contract is certified.' );
		return true;
	}

	private static function validate_snapshot( $snapshot ) {
		if ( ! is_array( $snapshot ) || empty( $snapshot['target_type'] ) || ! isset( $snapshot['target_id'], $snapshot['target'], $snapshot['state'] ) || ! is_array( $snapshot['target'] ) || ! is_array( $snapshot['state'] ) ) return new WP_Error( 'mad4b_reversible_snapshot_invalid', 'Adapter reversible snapshot must contain bounded target and state objects.' );
		$target_type = sanitize_key( (string) $snapshot['target_type'] );
		$target_id = sanitize_text_field( (string) $snapshot['target_id'] );
		if ( '' === $target_type || '' === $target_id || strlen( $target_id ) > 191 ) return new WP_Error( 'mad4b_reversible_target_invalid', 'Adapter reversible target identity is invalid.' );
		$encoded = wp_json_encode( array( 'target' => $snapshot['target'], 'state' => $snapshot['state'] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $encoded || strlen( $encoded ) > self::MAX_ROLLBACK_BYTES ) return new WP_Error( 'mad4b_reversible_snapshot_too_large', 'Adapter reversible snapshot exceeds the bounded rollback limit.' );
		return array( 'target_type' => $target_type, 'target_id' => $target_id, 'target' => $snapshot['target'], 'state' => $snapshot['state'] );
	}

	private static function decode_payload( array $record ) {
		$raw = isset( $record['rollback_payload'] ) ? (string) $record['rollback_payload'] : '';
		$expected = isset( $record['rollback_payload_sha256'] ) ? (string) $record['rollback_payload_sha256'] : '';
		if ( '' === $raw || '' === $expected || ! hash_equals( $expected, hash( 'sha256', $raw ) ) ) return new WP_Error( 'mad4b_undo_payload_integrity_failed', 'Stored rollback payload failed integrity verification.' );
		$payload = json_decode( $raw, true );
		if ( ! is_array( $payload ) || self::ROLLBACK_CONTRACT !== ( isset( $payload['contract'] ) ? $payload['contract'] : '' ) || empty( $payload['adapter_id'] ) || empty( $payload['ability'] ) || empty( $payload['restore_contract'] ) || ! isset( $payload['target'], $payload['state'] ) || ! is_array( $payload['target'] ) || ! is_array( $payload['state'] ) ) return new WP_Error( 'mad4b_undo_payload_invalid', 'Stored adapter rollback payload is invalid.' );
		if ( ! hash_equals( (string) $record['ability_name'], (string) $payload['ability'] ) ) return new WP_Error( 'mad4b_undo_payload_mismatch', 'Rollback payload ability does not match mutation evidence.' );
		return $payload;
	}

	private static function state_hash( array $state ) {
		return hash( 'sha256', wp_json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	private static function undo_recovery_required( $mutation_id, $recovery_id, $message, $error_code = 'mad4b_undo_recovery_required' ) {
		MAD4B_SCP_Audit::record( 'mad4b/undo-intent-reconciliation-required', array(
			'mutation_id' => (string) $mutation_id,
			'recovery_mutation_id' => (string) $recovery_id,
		), 'failure' );
		return new WP_Error( (string) $error_code, (string) $message,
			array( 'mutation_id' => (string) $mutation_id,
				'recovery_mutation_id' => (string) $recovery_id,
				'recovery_required' => true, 'blind_retry_allowed' => false )
		);
	}

	private static function journal_recovery_error( $mutation_id, $message ) {
		MAD4B_SCP_Audit::record( 'mad4b/reversible-adapter-journal-recovery', array(
			'mutation_id' => (string) $mutation_id,
			'error_code' => 'mutation_status_persistence_failed',
		), 'failure' );
		return new WP_Error(
			'mad4b_mutation_journal_recovery_required',
			(string) $message . ' Reconciliation is required; blind retry is prohibited.',
			array( 'mutation_id' => (string) $mutation_id, 'recovery_required' => true, 'blind_retry_allowed' => false )
		);
	}

	private static function update_record( $mutation_id, array $changes ) {
		global $wpdb;
		$t = MAD4B_SCP_Schema::tables();
		$allowed = array( 'status' => '%s', 'after_sha256' => '%s', 'verification_code' => '%s', 'error_code' => '%s' );
		$data = array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) );
		$formats = array( '%s' );
		foreach ( $changes as $key => $value ) if ( isset( $allowed[ $key ] ) ) { $data[ $key ] = $value; $formats[] = $allowed[ $key ]; }
		return $wpdb->update( $t['mutations'], $data, array( 'mutation_id' => (string) $mutation_id ), $formats, array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	}
}
