<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-mad4b-scp-adaptive-operations-context.php';

/** Three-way, field-exact preflight for existing typed mutation consumers. */
final class MAD4B_SCP_Ownership_Reconciliation {
	const CONTRACT = 'mad4b.ownership-reconciliation-plan.v1';
	const MAX_FIELDS = 64;
	const MAX_VALUE_DEPTH = 16;
	const MAX_VALUE_NODES = 2048;
	const MAX_VALUE_BYTES = 262144;
	const MAX_STRING_BYTES = 32768;
	const TTL = 300;
	const BASELINE_CONTRACT = 'mad4b.ownership-managed-baseline.v1';
	const READBACK_CONTRACT = 'mad4b.ownership-baseline-readback.v1';

	/**
	 * The native typed executor MUST read the actual persisted snapshot, then
	 * pass this exact payload in $result['readback'] to Execution_Receipt::build.
	 * This is a non-authorizing recipe; no caller-declared success is trusted.
	 */
	public static function baseline_readback_material( array $snapshot, array $binding ) {
		$v = self::snapshot_valid( $snapshot ); if ( is_wp_error( $v ) ) return $v;
		$v = MAD4B_SCP_Adaptive_Operations_Context::validate( $binding ); if ( is_wp_error( $v ) ) return $v;
		if ( array_key_exists( 'lineage_proof', $snapshot ) || array_key_exists( 'lineage_sha256', $snapshot ) ) return self::error( 'baseline_snapshot_already_managed' );
		if ( ! isset( $snapshot['target_fingerprint'] ) || ! is_string( $snapshot['target_fingerprint'] ) ||
			'' === $snapshot['target_fingerprint'] || strlen( $snapshot['target_fingerprint'] ) > 191 ) return self::error( 'baseline_target_missing' );
		$digest = self::snapshot_digest( $snapshot ); if ( is_wp_error( $digest ) ) return $digest;
		$binding_sha256 = MAD4B_SCP_Adaptive_Operations_Context::digest( 'mad4b.ownership-baseline-binding.v1', $binding );
		if ( is_wp_error( $binding_sha256 ) ) return $binding_sha256;
		// Match native Execution_Receipt::canon() key order so its signed
		// readback_reconciliation digest and our local verification are identical.
		return array(
			'binding_sha256' => $binding_sha256,
			'contract' => self::READBACK_CONTRACT,
			'resource_id' => $snapshot['resource_id'],
			'snapshot_sha256' => $digest,
			'target_fingerprint' => $snapshot['target_fingerprint'],
		);
	}


	/** Existing typed consumers may bind their single-field snapshot to a fresh
	 * native readback before using the original receipt path. This verifies
	 * observed identity/value only; it neither assigns ownership nor signs. */
	public static function native_scalar_baseline_readback_material(array $snapshot,array $binding,int $id,string $field) {
		$r='MAD4B_SCP_Resource_Registry';
		if(!current_user_can('manage_options')||!is_callable([$r,'observe_native_field_parity'])||
			!is_callable(['MAD4B_SCP_Policy','is_sensitive_database_column'])||MAD4B_SCP_Policy::is_sensitive_database_column($field))return self::error('native_baseline_readback_unavailable');
		$material=self::baseline_readback_material($snapshot,$binding);if(is_wp_error($material))return $material;
		$live=MAD4B_SCP_Adaptive_Operations_Context::current();
		if(is_wp_error($live)||is_wp_error(MAD4B_SCP_Adaptive_Operations_Context::assert_same($binding,$live)))return self::error('native_baseline_binding_changed');
		if($snapshot['resource_id']!=='wordpress.post:'.$id||array_keys($snapshot['fields'])!==[$field]||array_keys($snapshot['owners'])!==[$field]||
			!is_string($snapshot['fields'][$field]))return self::error('native_baseline_snapshot_scope');
		$encoded=wp_json_encode(['exists'=>true,'value'=>$snapshot['fields'][$field]],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
		$native=$r::observe_native_field_parity($id,$field);
		if(!is_string($encoded)||($native['state']??null)!=='SCALAR_VALUE_MATCH'||($native['native_target_fingerprint']??null)!==$snapshot['target_fingerprint']||
			($native['native_state_sha256']??null)!==hash('sha256',$encoded))return self::error('native_baseline_readback_mismatch');
		$again=MAD4B_SCP_Adaptive_Operations_Context::current();
		if($native!==$r::observe_native_field_parity($id,$field)||is_wp_error($again)||is_wp_error(MAD4B_SCP_Adaptive_Operations_Context::assert_same($live,$again)))return self::error('native_baseline_readback_changed');
		return $material;
	}

	/** Diagnose compatibility with the original receipt contract. A match is
	 * not evidence that a caller may assign ownership or create a baseline. */
	public static function inspect_native_scalar_receipt(array $snapshot,array $binding,int $id,string $field,array $receipt,array $expectedOperation=[]):array {
		$out=['contract'=>'mad4b.native-scalar-receipt-review.v1','state'=>'NATIVE_RECEIPT_REVIEW_UNAVAILABLE','authorizing'=>false,
			'execution_ready'=>false,'ownership_verified'=>false,'desired_value_verified'=>false,'baseline_created'=>false];
		if(!current_user_can('manage_options')||!is_callable(['MAD4B_SCP_Execution_Receipt','verify']))return $out;
		$v=MAD4B_SCP_Execution_Receipt::verify($receipt);
		if(is_wp_error($v)||($v['valid']??false)!==true||($v['cryptographic_signature_verified']??false)!==true||($v['receipt_sha256']??null)!==($receipt['receipt_sha256']??null)){$out['state']='RECEIPT_VERIFICATION_FAILED';return $out;}
		$material=self::native_scalar_baseline_readback_material($snapshot,$binding,$id,$field);
		if(is_wp_error($material)){$out['state']='NATIVE_READBACK_UNQUALIFIED';return $out;}
		$encoded=wp_json_encode(['readback'=>$material],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
		$stage=$receipt['stages']['readback_reconciliation']??[];
		$out['receipt_sha256']=$v['receipt_sha256'];
		$out['receipt_target_matches_native']=$receipt['target_fingerprint']===$material['target_fingerprint'];
		$out['receipt_readback_matches_native']=is_string($encoded)&&($stage['status']??null)==='PASS'&&($stage['evidence_type']??null)==='readback_or_reconciliation'&&($stage['evidence_sha256']??null)===hash('sha256',$encoded);
		if($material!==self::native_scalar_baseline_readback_material($snapshot,$binding,$id,$field)){$out['state']='NATIVE_RECEIPT_REVIEW_CHANGED';return $out;}
		$out['state']=!$out['receipt_target_matches_native']?'RECEIPT_TARGET_IDENTITY_MISMATCH':(!$out['receipt_readback_matches_native']?'RECEIPT_READBACK_MISMATCH':'RECEIPT_CONTRACT_MATCH_OBSERVED');
		// An expected operation identity is comparison material supplied by the
		// typed consumer, not independent evidence of authorization or ownership.
		if($expectedOperation){
			$out['expected_operation_matches']=is_string($expectedOperation['ability']??null)&&$expectedOperation['ability']===($receipt['ability']??null)&&
				is_string($expectedOperation['provider_id']??null)&&$expectedOperation['provider_id']===($receipt['provider_id']??null)&&
				MAD4B_SCP_Adaptive_Operations_Context::sha($expectedOperation['target_fingerprint']??null)&&$expectedOperation['target_fingerprint']===($receipt['target_fingerprint']??null);
			$out['distinct_signed_identity_pair_observed']=$out['expected_operation_matches']&&$out['receipt_readback_matches_native']&&!$out['receipt_target_matches_native'];
			$out['operation_provenance_independently_verified']=false;
			if($out['distinct_signed_identity_pair_observed']){
				$out['signed_operation_target_fingerprint']=$receipt['target_fingerprint'];
				$out['signed_native_target_fingerprint']=$material['target_fingerprint'];
				$out['signed_readback_sha256']=$stage['evidence_sha256'];
			}
		}
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Compare a supplied original signed receipt with the local durable projection.
	 * The attempt identifies a lookup, not an authorization or independent trust anchor. */
	public static function review_native_receipt_audit_match(array $snapshot,array $binding,int $id,string $field,string $attempt,array $receipt):array {
		$out=['contract'=>'mad4b.native-receipt-audit-match.v1','state'=>'CANONICAL_RECEIPT_UNAVAILABLE','authorizing'=>false,
			'execution_ready'=>false,'ownership_verified'=>false,'desired_value_verified'=>false,'baseline_created'=>false,
			'operation_provenance_independently_verified'=>false,'external_anchor_verified'=>false];
		if(!current_user_can('manage_options')||!$receipt||!MAD4B_SCP_Adaptive_Operations_Context::sha($attempt)||
			!is_callable(['MAD4B_SCP_Audit','observe_execution_receipt_projection']))return $out;
		$read=static fn()=>MAD4B_SCP_Audit::observe_execution_receipt_projection($attempt);
		$a=$read();if($a['state']!=='LOCAL_RECEIPT_PROJECTION_OBSERVED'){$out['state']=$a['state'];return $out;}
		if(($receipt['receipt_sha256']??null)!==$a['recorded_receipt_sha256']){$out['state']='RECEIPT_AUDIT_DIGEST_MISMATCH';return $out;}
		$operation=['ability'=>$a['recorded_ability'],'provider_id'=>$a['recorded_provider_id'],'target_fingerprint'=>$a['recorded_operation_target_fingerprint']];
		$compare=static fn()=>self::inspect_native_scalar_receipt($snapshot,$binding,$id,$field,$receipt,$operation);
		$r=$compare();
		if(($r['expected_operation_matches']??false)!==true||($r['receipt_readback_matches_native']??false)!==true){$out['state']='RECEIPT_AUDIT_OR_NATIVE_MISMATCH';$out['native_review_state']=$r['state'];return $out;}
		if($a!==$read()||$r!==$compare()){$out['state']='RECEIPT_AUDIT_MATCH_CHANGED';return $out;}
		$out['state']='LOCAL_SIGNED_RECEIPT_AUDIT_MATCH';$out['receipt_sha256']=$r['receipt_sha256'];
		$out['audit_review_sha256']=$a['review_sha256'];$out['native_review_sha256']=$r['review_sha256'];
		$out['distinct_signed_identity_pair_observed']=$r['distinct_signed_identity_pair_observed'];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Native typed consumer only; ownership cannot be assigned through an ability. */
	public static function managed_baseline( array $snapshot, array $binding, array $execution_receipt ) {
		$v = self::snapshot_valid( $snapshot ); if ( is_wp_error( $v ) ) return $v;
		$v = MAD4B_SCP_Adaptive_Operations_Context::validate( $binding ); if ( is_wp_error( $v ) ) return $v;
		$current_binding = MAD4B_SCP_Adaptive_Operations_Context::current();
		if ( is_wp_error( $current_binding ) ) return $current_binding;
		$v = MAD4B_SCP_Adaptive_Operations_Context::assert_same( $binding, $current_binding ); if ( is_wp_error( $v ) ) return $v;
		if ( ! class_exists( 'MAD4B_SCP_Execution_Receipt' ) ) return self::error( 'execution_receipt_unavailable' );
		$verified = MAD4B_SCP_Execution_Receipt::verify( $execution_receipt ); if ( is_wp_error( $verified ) ) return $verified;
		if ( ! is_array( $verified ) || true !== ( $verified['valid'] ?? null ) ||
			true !== ( $verified['cryptographic_signature_verified'] ?? null ) ||
			! MAD4B_SCP_Adaptive_Operations_Context::sha( $verified['receipt_sha256'] ?? null ) ||
			! MAD4B_SCP_Adaptive_Operations_Context::sha( $execution_receipt['receipt_sha256'] ?? null ) ||
			! hash_equals( $verified['receipt_sha256'], $execution_receipt['receipt_sha256'] ) ) {
			return self::error( 'baseline_execution_receipt_not_verified' );
		}
		$readback = self::baseline_readback_material( $snapshot, $binding ); if ( is_wp_error( $readback ) ) return $readback;
		$encoded = wp_json_encode( array( 'readback' => $readback ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $encoded ) ) return self::error( 'baseline_readback_encoding_failed' );
		$expected_readback = hash( 'sha256', $encoded );
		$stage = $execution_receipt['stages']['readback_reconciliation'] ?? array();
		if ( ! is_array( $stage ) || 'PASS' !== ( $stage['status'] ?? null ) ||
			'readback_or_reconciliation' !== ( $stage['evidence_type'] ?? null ) ||
			! MAD4B_SCP_Adaptive_Operations_Context::sha( $stage['evidence_sha256'] ?? null ) ||
			! hash_equals( $expected_readback, $stage['evidence_sha256'] ) ||
			! is_string( $execution_receipt['target_fingerprint'] ?? null ) ||
			! hash_equals( $readback['target_fingerprint'], $execution_receipt['target_fingerprint'] ) ) {
			return self::error( 'baseline_snapshot_readback_unbound' );
		}
		$snapshot['lineage_sha256'] = $verified['receipt_sha256'];
		$sealed = MAD4B_SCP_Adaptive_Operations_Context::seal( self::BASELINE_CONTRACT, array( 'snapshot' => $snapshot, 'binding' => $binding ) );
		if ( is_wp_error( $sealed ) ) return $sealed;
		$snapshot['lineage_proof'] = $sealed;
		return $snapshot;
	}

	/** Read the existing sealed Last Managed evidence, without granting ownership
	 * or adopting the baseline as the desired state. Target identity is supplied
	 * by the original typed consumer, not inferred from a metadata key. */
	public static function observe_managed_scalar_baseline(array $snapshot,array $binding,string $resource,string $target,string $field):array {
		$out=['contract'=>'mad4b.managed-scalar-baseline-review.v1','state'=>'MANAGED_BASELINE_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'desired_value_verified'=>false,'native_target_mapping_verified'=>false];
		if(!current_user_can('manage_options')||is_wp_error(self::snapshot_valid($snapshot))||
			!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,99}$/D',$field)||
			!is_callable(['MAD4B_SCP_Policy','is_sensitive_database_column'])||MAD4B_SCP_Policy::is_sensitive_database_column($field))return $out;
		if($snapshot['resource_id']!==$resource||$snapshot['target_fingerprint']!==$target){$out['state']='MANAGED_BASELINE_TARGET_MISMATCH';return $out;}
		$live=MAD4B_SCP_Adaptive_Operations_Context::current();
		if(is_wp_error($live)||is_wp_error(MAD4B_SCP_Adaptive_Operations_Context::assert_same($binding,$live)))return $out;
		if(!MAD4B_SCP_Adaptive_Operations_Context::sha($snapshot['lineage_sha256']??null)||!self::baseline_matches($snapshot,$binding))return $out;
		if(($snapshot['owners'][$field]??null)!=='managed'||!is_string($value=$snapshot['fields'][$field]??null)){$out['state']='MANAGED_SCALAR_FIELD_UNAVAILABLE';return $out;}
		$encoded=wp_json_encode(['exists'=>true,'value'=>$value],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
		if(!is_string($encoded)||!self::baseline_matches($snapshot,$binding))return $out;
		$again=MAD4B_SCP_Adaptive_Operations_Context::current();
		if(is_wp_error($again)||is_wp_error(MAD4B_SCP_Adaptive_Operations_Context::assert_same($live,$again)))return $out;
		$out['state']='SEALED_MANAGED_SCALAR_BASELINE_OBSERVED';$out['resource_id']=$resource;$out['target_fingerprint']=$target;$out['field']=$field;
		$out['baseline_state_sha256']=hash('sha256',$encoded);$out['lineage_sha256']=$snapshot['lineage_sha256'];
		$out['baseline_proof_sha256']=$snapshot['lineage_proof']['sha256'];$out['owner_revision']=$snapshot['owner_revision'];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}
	/** Compare a sealed baseline only with its exact observed physical target. */
	public static function review_native_managed_scalar(array $snapshot,array $binding,int $id,string $field):array {
		$out=['contract'=>'mad4b.native-managed-scalar-review.v1','state'=>'NATIVE_MANAGED_BASELINE_UNAVAILABLE','authorizing'=>false,
			'execution_ready'=>false,'desired_value_verified'=>false,'native_target_mapping_verified'=>false];
		$r='MAD4B_SCP_Resource_Registry';
		if(!current_user_can('manage_options')||!is_callable([$r,'observe_native_field_parity']))return $out;
		$native=$r::observe_native_field_parity($id,$field);
		if(($native['state']??null)!=='SCALAR_VALUE_MATCH'||!MAD4B_SCP_Adaptive_Operations_Context::sha($native['native_target_fingerprint']??null))return $out;
		$base=self::observe_managed_scalar_baseline($snapshot,$binding,'wordpress.post:'.$id,$native['native_target_fingerprint'],$field);
		if($base['state']!=='SEALED_MANAGED_SCALAR_BASELINE_OBSERVED'){$out['state']=$base['state'];return $out;}
		if($native!==$r::observe_native_field_parity($id,$field)||$base!==self::observe_managed_scalar_baseline($snapshot,$binding,'wordpress.post:'.$id,$native['native_target_fingerprint'],$field)){$out['state']='NATIVE_MANAGED_BASELINE_CHANGED';return $out;}
		$out['state']='NATIVE_MANAGED_BASELINE_COMPARED';$out['native_target_mapping_verified']=true;
		$out['baseline_matches_current']=$base['baseline_state_sha256']===$native['native_state_sha256'];
		$out['native_target_fingerprint']=$native['native_target_fingerprint'];$out['baseline_state_sha256']=$base['baseline_state_sha256'];
		$out['current_state_sha256']=$native['native_state_sha256'];$out['baseline_review_sha256']=$base['review_sha256'];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}
	/** Compare a historical digest supplied by the caller, never authorize its restoration. */
	public static function review_native_scalar_history(array $snapshot,array $binding,int $id,string $field,string $target,string $historical,string $current):array {
		$out=['contract'=>'mad4b.native-scalar-history-review.v1','state'=>'THREE_STATE_EVIDENCE_UNAVAILABLE','authorizing'=>false,
			'execution_ready'=>false,'desired_value_verified'=>false,'historical_digest_authenticated'=>false];
		foreach([$target,$historical,$current] as $sha)if(!MAD4B_SCP_Adaptive_Operations_Context::sha($sha))return $out;
		$base=self::review_native_managed_scalar($snapshot,$binding,$id,$field);
		if($base['state']!=='NATIVE_MANAGED_BASELINE_COMPARED'){$out['state']=$base['state'];return $out;}
		if($base['native_target_fingerprint']!==$target||$base['current_state_sha256']!==$current){$out['state']='THREE_STATE_TARGET_OR_CURRENT_CHANGED';return $out;}
		$managed=$base['baseline_state_sha256'];
		$out['state']='THREE_STATE_RELATION_OBSERVED';
		$out['managed_matches_history']=$managed===$historical;$out['managed_matches_current']=$managed===$current;$out['history_matches_current']=$historical===$current;
		$out['relation']=$managed===$current?($historical===$current?'ALL_EQUAL':'MANAGED_EQUALS_CURRENT'):($managed===$historical?'MANAGED_EQUALS_HISTORY':($historical===$current?'HISTORY_EQUALS_CURRENT':'ALL_DISTINCT'));
		$out['native_target_fingerprint']=$target;$out['historical_state_sha256']=$historical;$out['current_state_sha256']=$current;$out['managed_state_sha256']=$managed;
		$out['managed_review_sha256']=$base['review_sha256'];$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	private static function baseline_matches(array $snapshot,array $binding):bool {
		$lineage=$snapshot['lineage_proof']??null;
		if(!is_array($lineage))return false;
		$material=MAD4B_SCP_Adaptive_Operations_Context::unseal(self::BASELINE_CONTRACT,$lineage);
		$value=$snapshot;unset($value['lineage_proof']);
		return !is_wp_error($material)&&($material['snapshot']??null)===$value&&is_array($material['binding']??null)&&
			!is_wp_error(MAD4B_SCP_Adaptive_Operations_Context::assert_same($material['binding'],$binding));
	}

	/**
	 * Snapshots: resource_id/revision/owner_revision/fields/owners; baseline also
	 * has lineage_sha256. Policies are reviewed consumer code, never tool input.
	 * Field names are opaque exact names: no dotted-path expansion or aliases.
	 */
	public static function plan( array $last_managed, array $current, array $desired, array $policies, array $binding ) {
		$v = MAD4B_SCP_Adaptive_Operations_Context::validate( $binding ); if ( is_wp_error( $v ) ) return $v;
		$live_binding = MAD4B_SCP_Adaptive_Operations_Context::current();
		if ( is_wp_error( $live_binding ) ) return $live_binding;
		$v = MAD4B_SCP_Adaptive_Operations_Context::assert_same( $binding, $live_binding ); if ( is_wp_error( $v ) ) return $v;
		foreach ( array( $last_managed, $current, $desired ) as $snapshot ) { $v = self::snapshot_valid( $snapshot ); if ( is_wp_error( $v ) ) return $v; }
		if ( $current['resource_id'] !== $desired['resource_id'] ||
			$last_managed['resource_id'] !== $current['resource_id'] ) return self::error( 'resource_mismatch' );
		if ( ! hash_equals( $last_managed['target_fingerprint'], $current['target_fingerprint'] ) ||
			! hash_equals( $current['target_fingerprint'], $desired['target_fingerprint'] ) ) {
			return self::error( 'target_identity_changed' );
		}
		$v = self::snapshot_values_bounded( $policies ); if ( is_wp_error( $v ) ) return $v;
		$lineage = $last_managed['lineage_proof'] ?? array();
        if ( ! is_array( $lineage ) ) return self::error( 'baseline_lineage_format_invalid' );
        $baseline_material = MAD4B_SCP_Adaptive_Operations_Context::unseal( self::BASELINE_CONTRACT, $lineage );
		$baseline_value = $last_managed; unset( $baseline_value['lineage_proof'] );
		$baseline_valid = ! is_wp_error( self::snapshot_valid( $last_managed ) ) && ! is_wp_error( $baseline_material ) && ( $baseline_material['snapshot'] ?? null ) === $baseline_value && ! is_wp_error( MAD4B_SCP_Adaptive_Operations_Context::assert_same( $baseline_material['binding'] ?? array(), $binding ) ) && $last_managed['resource_id'] === $current['resource_id'];
		$fields = array_unique( array_merge( array_keys( $current['fields'] ), array_keys( $desired['fields'] ), array_keys( $last_managed['fields'] ?? array() ) ) );
		if ( count( $fields ) > self::MAX_FIELDS || count( $policies ) > self::MAX_FIELDS ) return self::error( 'field_limit' );
		sort( $fields, SORT_STRING );
		$changes = array(); $preserved = array(); $conflicts = array(); $classification = array();
		foreach ( $fields as $field ) {
			$now = self::field( $current, $field ); $want = self::field( $desired, $field ); $last = self::field( $last_managed, $field );
			$changed = $now !== $want;
			if ( ! $changed ) { $classification[ $field ] = 'NO_DRIFT'; continue; }
			$p = isset( $policies[ $field ] ) && is_array( $policies[ $field ] ) ? $policies[ $field ] : array();
			$owner = $current['owners'][ $field ] ?? 'unknown'; $old_owner = $last_managed['owners'][ $field ] ?? 'unknown';
			$reason = '';
			if ( ! $baseline_valid ) $reason = 'missing_managed_baseline';
			elseif ( self::security_sensitive( $field, $p ) ) $reason = 'security_or_authority_field';
			elseif ( ! empty( $p['locked'] ) ) $reason = 'centrally_locked_field';
			elseif ( $current['owner_revision'] !== $last_managed['owner_revision'] || $owner !== $old_owner ) $reason = 'ownership_changed';
			elseif ( 'provider' === $owner ) $reason = 'provider_owned_drift';
			elseif ( 'human' === $owner || $now !== $last ) {
				$classification[ $field ] = 'HUMAN_DELTA';
				if ( true === ( $p['preserve_human'] ?? false ) && true === ( $p['human_delta_valid'] ?? false ) && 'preserve' === ( $p['merge_strategy'] ?? '' ) ) {
					$preserved[ $field ] = array( 'reason' => 'valid_unlocked_human_delta', 'current_sha256' => self::value_digest( $now ) );
					continue;
				}
				// The only merge strategy is an explicit, reviewed additive language set.
				$merged = self::language_union( $last, $now, $want, $p );
				if ( ! is_wp_error( $merged ) ) {
					$changes[ $field ] = array( 'before' => $now, 'after' => array( 'present' => true, 'value' => $merged ), 'classification' => 'VALID_HUMAN_REBASE' );
					$classification[ $field ] = 'VALID_HUMAN_REBASE';
					continue;
				}
				$reason = 'human_owned_or_ambiguous_delta';
			} elseif ( 'managed' !== $owner || 'managed' !== ( $p['owner'] ?? '' ) || true !== ( $p['non_authorizing'] ?? false ) || true !== ( $p['bounded'] ?? false ) ) $reason = 'ownership_or_policy_unknown';
			if ( '' !== $reason ) { $conflicts[ $field ] = $reason; $classification[ $field ] = 'REVIEW_REQUIRED'; continue; }
			$changes[ $field ] = array( 'before' => $now, 'after' => $want, 'classification' => 'MANAGED_DRIFT' );
			$classification[ $field ] = 'MANAGED_DRIFT';
		}
		$expected_after = $current;
		foreach ( $changes as $field => $change ) { if ( $change['after']['present'] ) $expected_after['fields'][ $field ] = $change['after']['value']; else unset( $expected_after['fields'][ $field ] ); }
		$expected_after['revision'] += empty( $changes ) ? 0 : 1;
		$basis = array( 'contract' => self::CONTRACT, 'binding' => $binding, 'resource_id' => $current['resource_id'], 'expected_revision' => $current['revision'], 'owner_revision' => $current['owner_revision'], 'current_sha256' => self::snapshot_digest( $current ), 'expected_after_sha256' => self::snapshot_digest( $expected_after ), 'lineage_sha256' => $last_managed['lineage_sha256'] ?? '', 'policy_sha256' => MAD4B_SCP_Adaptive_Operations_Context::digest( 'ownership-field-policy:v1', $policies ), 'baseline_valid' => $baseline_valid, 'changes' => $changes, 'preserved' => $preserved, 'conflicts' => $conflicts, 'classification' => $classification, 'expires_at' => time() + self::TTL );
		foreach ( array( 'current_sha256', 'expected_after_sha256', 'policy_sha256' ) as $key ) if ( is_wp_error( $basis[ $key ] ) ) return $basis[ $key ];
		$sealed = MAD4B_SCP_Adaptive_Operations_Context::seal( self::CONTRACT, $basis );
		if ( is_wp_error( $sealed ) ) return $sealed;
		return array( 'contract' => self::CONTRACT, 'plan_sha256' => $sealed['sha256'], 'sealed_plan' => $sealed, 'state' => $baseline_valid && empty( $conflicts ) ? ( empty( $changes ) ? 'NO_OP' : 'BOUNDED_REPAIR_PLANNED' ) : 'APPROVAL_REQUIRED', 'diff' => self::public_diff( $changes ), 'preserved_fields' => array_keys( $preserved ), 'user_owned_conflicts' => $conflicts, 'mutation_performed' => false, 'authorizing' => false, 'grants_created' => false, 'commit_requires_existing_typed_executor' => true );
	}

	/** Invoke under the consumer's native CAS lock immediately before its write. */
	public static function commit_guard( array $plan, array $current, array $policies, array $binding ) {
		$basis = self::basis( $plan ); if ( is_wp_error( $basis ) ) return $basis;
		$v = MAD4B_SCP_Adaptive_Operations_Context::assert_same( $basis['binding'], $binding ); if ( is_wp_error( $v ) ) return $v;
		$live_binding = MAD4B_SCP_Adaptive_Operations_Context::current();
		if ( is_wp_error( $live_binding ) ) return $live_binding;
		$v = MAD4B_SCP_Adaptive_Operations_Context::assert_same( $binding, $live_binding ); if ( is_wp_error( $v ) ) return $v;
		$v = self::snapshot_valid( $current ); if ( is_wp_error( $v ) ) return $v;
		if ( true !== $basis['baseline_valid'] ) return self::error( 'missing_managed_baseline' );
		if ( time() >= $basis['expires_at'] ) return self::error( 'plan_expired' );
		if ( ! empty( $basis['conflicts'] ) ) return self::error( 'review_required' );
		if ( 'staging' !== $binding['environment'] ) return self::error( 'automatic_repair_environment_denied' );
		$policy_sha = MAD4B_SCP_Adaptive_Operations_Context::digest( 'ownership-field-policy:v1', $policies );
		$sha = self::snapshot_digest( $current );
		if ( is_wp_error( $sha ) || is_wp_error( $policy_sha ) || $current['revision'] !== $basis['expected_revision'] || $current['owner_revision'] !== $basis['owner_revision'] || $current['resource_id'] !== $basis['resource_id'] || ! hash_equals( $basis['current_sha256'], $sha ) || ! hash_equals( $basis['policy_sha256'], $policy_sha ) ) return self::error( 'concurrent_edit_or_policy_changed' );
		return array( 'contract' => 'mad4b.ownership-commit-guard.v1', 'native_cas_required' => true, 'expected_revision' => $basis['expected_revision'], 'changes' => $basis['changes'], 'plan_sha256' => $plan['plan_sha256'], 'authorizing' => false );
	}

	public static function verify_readback( array $plan, array $after, array $binding ) {
		$basis = self::basis( $plan ); if ( is_wp_error( $basis ) ) return $basis;
		$v = MAD4B_SCP_Adaptive_Operations_Context::assert_same( $basis['binding'], $binding ); if ( is_wp_error( $v ) ) return $v;
		$live_binding = MAD4B_SCP_Adaptive_Operations_Context::current();
		if ( is_wp_error( $live_binding ) ) return $live_binding;
		$v = MAD4B_SCP_Adaptive_Operations_Context::assert_same( $binding, $live_binding ); if ( is_wp_error( $v ) ) return $v;
		$v = self::snapshot_valid( $after ); if ( is_wp_error( $v ) ) return $v;
		if ( time() >= $basis['expires_at'] ) return self::error( 'plan_expired' );
		if ( true !== $basis['baseline_valid'] ) return self::error( 'missing_managed_baseline' );
		if ( ! empty( $basis['conflicts'] ) || $after['resource_id'] !== $basis['resource_id'] || $after['revision'] !== $basis['expected_revision'] + ( empty( $basis['changes'] ) ? 0 : 1 ) || $after['owner_revision'] !== $basis['owner_revision'] ) return self::error( 'readback_revision_conflict' );
		foreach ( $basis['changes'] as $field => $change ) if ( self::field( $after, $field ) !== $change['after'] ) return self::error( 'partial_apply_readback' );
		foreach ( $basis['preserved'] as $field => $evidence ) {
			if ( ! is_array( $evidence ) || ! MAD4B_SCP_Adaptive_Operations_Context::sha( $evidence['current_sha256'] ?? null ) ) return self::error( 'preserved_evidence_invalid' );
			$observed = self::value_digest( self::field( $after, $field ) );
			if ( is_wp_error( $observed ) || ! MAD4B_SCP_Adaptive_Operations_Context::sha( $observed ) ||
				! hash_equals( $evidence['current_sha256'], $observed ) ) return self::error( 'human_delta_overwritten' );
		}
		$actual = self::snapshot_digest( $after );
		if ( is_wp_error( $actual ) || ! hash_equals( $basis['expected_after_sha256'], $actual ) ) return self::error( 'unrelated_state_or_owner_changed' );
		return array( 'contract' => 'mad4b.ownership-readback.v1', 'plan_sha256' => $plan['plan_sha256'], 'resource_id' => $basis['resource_id'], 'readback_sha256' => self::snapshot_digest( $after ), 'verified' => true, 'authorizing' => false, 'native_execution_receipt_required' => true );
	}

	private static function basis( array $plan ) {
		$sealed = $plan['sealed_plan'] ?? array();
        if ( ! is_array( $sealed ) ) return self::error( 'plan_evidence_format_invalid' );
        $basis = MAD4B_SCP_Adaptive_Operations_Context::unseal( self::CONTRACT, $sealed );
		if ( is_wp_error( $basis ) ) return $basis;
		if ( ! is_array( $basis ) || ! isset( $plan['plan_sha256'] ) || ! MAD4B_SCP_Adaptive_Operations_Context::sha( $plan['plan_sha256'] ) || ! hash_equals( $plan['plan_sha256'], $plan['sealed_plan']['sha256'] ) ) return self::error( 'plan_digest_changed' );
		if ( ( $basis['contract'] ?? '' ) !== self::CONTRACT || ! isset( $basis['binding'], $basis['resource_id'], $basis['expected_revision'], $basis['owner_revision'], $basis['current_sha256'], $basis['expected_after_sha256'], $basis['policy_sha256'], $basis['baseline_valid'], $basis['changes'], $basis['preserved'], $basis['conflicts'], $basis['expires_at'] ) || ! is_array( $basis['binding'] ) || ! is_array( $basis['changes'] ) || ! is_array( $basis['preserved'] ) || ! is_array( $basis['conflicts'] ) || ! is_bool( $basis['baseline_valid'] ) || ! is_int( $basis['expected_revision'] ) || ! is_int( $basis['owner_revision'] ) || ! is_int( $basis['expires_at'] ) ) return self::error( 'plan_material_invalid' );
		foreach ( array( 'current_sha256', 'expected_after_sha256', 'policy_sha256' ) as $key ) if ( ! MAD4B_SCP_Adaptive_Operations_Context::sha( $basis[ $key ] ) ) return self::error( 'plan_material_invalid' );
		return $basis;
	}
	private static function snapshot_valid( array $s ) {
		if ( empty( $s['resource_id'] ) || ! is_string( $s['resource_id'] ) || ! preg_match( '/^[A-Za-z0-9._:-]{1,191}$/D', $s['resource_id'] ) || ! isset( $s['revision'], $s['owner_revision'], $s['fields'], $s['owners'] ) || ! is_int( $s['revision'] ) || $s['revision'] < 1 || ! is_int( $s['owner_revision'] ) || $s['owner_revision'] < 1 || ! is_array( $s['fields'] ) || ! is_array( $s['owners'] ) ) return self::error( 'snapshot_incomplete' );
		if ( count( $s['fields'] ) > self::MAX_FIELDS || count( $s['owners'] ) > self::MAX_FIELDS ) return self::error( 'field_limit' );
		$allowed = array( 'resource_id', 'revision', 'owner_revision', 'fields', 'owners',
			'target_fingerprint', 'lineage_sha256', 'lineage_proof' );
		foreach ( array_keys( $s ) as $key ) {
			if ( ! is_string( $key ) || ! in_array( $key, $allowed, true ) ) return self::error( 'snapshot_unknown_metadata' );
		}
		if ( ! isset( $s['target_fingerprint'] ) || ! is_string( $s['target_fingerprint'] ) ||
			'' === $s['target_fingerprint'] || strlen( $s['target_fingerprint'] ) > 191 ||
			1 !== preg_match( '/^[A-Za-z0-9._:-]+$/D', $s['target_fingerprint'] ) ) {
			return self::error( 'snapshot_target_invalid' );
		}
		if ( array_key_exists( 'lineage_sha256', $s ) &&
			! MAD4B_SCP_Adaptive_Operations_Context::sha( $s['lineage_sha256'] ) ) return self::error( 'snapshot_lineage_invalid' );
		if ( array_key_exists( 'lineage_proof', $s ) && ! is_array( $s['lineage_proof'] ) ) return self::error( 'snapshot_lineage_invalid' );
		foreach ( array_keys( $s['fields'] ) as $field ) if ( ! is_string( $field ) || ! preg_match( '/^[A-Za-z0-9._:-]{1,100}$/D', $field ) ) return self::error( 'field_identifier_invalid' );
		foreach ( $s['owners'] as $field => $owner ) {
			if ( ! is_string( $field ) || ! preg_match( '/^[A-Za-z0-9._:-]{1,100}$/D', $field ) || ! in_array( $owner, array( 'managed', 'human', 'provider', 'unknown' ), true ) ) return self::error( 'owner_record_invalid' );
		}
		// Covers fields AND signed lineage and all other metadata: validating
		// fields alone left a route for deeply nested extraneous snapshot data.
		return self::snapshot_values_bounded( $s );
	}

	/**
	 * Bound values BEFORE recursive canonicalization and preserve exact
	 * JSON-compatible types. This is a traversal limit, not authorization.
	 * Explicit limits avoid large/cyclic PHP arrays exhausting worker memory.
	 */
	private static function snapshot_values_bounded( array $fields ) {
		$stack = array( array( $fields, 0 ) );
		$nodes = 0; $bytes = 0;
		while ( ! empty( $stack ) ) {
			$item = array_pop( $stack );
			$value = $item[0]; $depth = $item[1];
			if ( ++$nodes > self::MAX_VALUE_NODES || $depth > self::MAX_VALUE_DEPTH ) return self::error( 'snapshot_value_unbounded' );
			if ( is_array( $value ) ) {
				if ( count( $value ) > self::MAX_VALUE_NODES ) return self::error( 'snapshot_value_unbounded' );
				foreach ( $value as $key => $child ) {
					if ( is_string( $key ) ) {
						$bytes += strlen( $key );
						if ( strlen( $key ) > 191 || $bytes > self::MAX_VALUE_BYTES ||
							1 !== preg_match( '//u', $key ) ) return self::error( 'snapshot_value_unbounded' );
					}
					$stack[] = array( $child, $depth + 1 );
					if ( count( $stack ) > self::MAX_VALUE_NODES ) return self::error( 'snapshot_value_unbounded' );
				}
			} elseif ( is_string( $value ) ) {
				$bytes += strlen( $value );
				if ( strlen( $value ) > self::MAX_STRING_BYTES || $bytes > self::MAX_VALUE_BYTES ||
					1 !== preg_match( '//u', $value ) ) return self::error( 'snapshot_value_unbounded' );
			} elseif ( ! is_null( $value ) && ! is_bool( $value ) && ! is_int( $value ) ) {
				// Floats, PHP objects and resources are not deterministic
				// owned-field JSON; canonicalization never gets these values.
				return self::error( 'snapshot_value_type_invalid' );
			}
		}
		return true;
	}
	private static function field( array $s, $field ) { return array( 'present' => array_key_exists( $field, $s['fields'] ?? array() ), 'value' => $s['fields'][ $field ] ?? null ); }
	private static function snapshot_digest( array $s ) { return MAD4B_SCP_Adaptive_Operations_Context::digest( 'ownership-snapshot:v1', $s ); }
	private static function value_digest( $v ) { return MAD4B_SCP_Adaptive_Operations_Context::digest( 'ownership-value:v1', $v ); }
	private static function security_sensitive( $field, array $policy ) {
		return MAD4B_SCP_Structural_Redaction::sensitive_key( $field ) || preg_match( '/(?:authority|grant|permission|scope|consent|approval|eligib|spend|budget|billing|resume|unfreeze|risk|trust|origin|environment|sandbox|lock|enabled|activation)/i', $field ) || true !== ( $policy['non_authorizing'] ?? false ) || ! empty( $policy['security_sensitive'] );
	}
	private static function language_union( array $last, array $now, array $want, array $p ) {
		if ( 'additive_language_set' !== ( $p['merge_strategy'] ?? '' ) || true !== ( $p['human_delta_valid'] ?? false ) || true !== ( $p['preserve_human'] ?? false ) || true !== ( $p['bounded'] ?? false ) || true !== ( $p['non_authorizing'] ?? false ) ) return self::error( 'merge_not_admitted' );
		foreach ( array( $last, $now, $want ) as $f ) { if ( ! $f['present'] || ! is_array( $f['value'] ) || count( $f['value'] ) > 32 ) return self::error( 'language_set_invalid' ); foreach ( $f['value'] as $language ) if ( ! is_string( $language ) || ! preg_match( '/^[a-z]{2,3}(?:-[A-Z]{2})?$/D', $language ) ) return self::error( 'language_set_invalid' ); }
		if ( array_diff( $last['value'], $now['value'] ) || array_diff( $last['value'], $want['value'] ) ) return self::error( 'language_removal_conflict' );
		$merged = array_values( array_unique( array_merge( $want['value'], $now['value'] ) ) ); sort( $merged, SORT_STRING );
		return count( $merged ) > 32 ? self::error( 'language_set_limit' ) : $merged;
	}
	private static function public_diff( array $changes ) {
		$out = array(); foreach ( $changes as $field => $change ) $out[] = array( 'field' => $field, 'classification' => $change['classification'], 'before_sha256' => self::value_digest( $change['before'] ), 'after_sha256' => self::value_digest( $change['after'] ), 'values_redacted' => true ); return $out;
	}
	private static function error( $reason ) { return MAD4B_SCP_Adaptive_Operations_Context::error( 'ownership_' . $reason ); }
}
