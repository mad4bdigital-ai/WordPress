<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Dynamic_Recovery {
	const INSPECT_CONTRACT='mad4b.dynamic-recovery-inspect.v1';
	const PLAN_CONTRACT='mad4b.dynamic-recovery-plan.v1';
	const PLAN_TTL=900;

	public static function inspect($operation_id){
		if(!class_exists('MAD4B_SCP_Operation_Journal')) return new WP_Error('mad4b_recovery_journal_unavailable','Operation journal is unavailable.');
		$status=MAD4B_SCP_Operation_Journal::status($operation_id);
		if(is_wp_error($status)) return $status;
		$trace=MAD4B_SCP_Operation_Journal::trace($operation_id,1000);
		if(is_wp_error($trace)) return $trace;
		$blockers=array();
		if(empty($trace['chain_valid'])) $blockers[]='journal_chain_invalid';
		if(empty($trace['complete'])) $blockers[]='journal_trace_incomplete';
		$outcome=isset($status['terminal_outcome'])?(string)$status['terminal_outcome']:'';
		$state=isset($status['lifecycle_state'])?(string)$status['lifecycle_state']:'';
		$needs_recovery='recovery_required'===$outcome||!empty($status['orphan_candidate'])||'recovering'===$state;
		if('success'===$outcome&&'completed'===$state) $blockers[]='operation_already_completed';
		if('compensated'===$outcome) $blockers[]='operation_already_compensated';
		return array(
			'contract'=>self::INSPECT_CONTRACT,
			'operation_id'=>(string)$status['operation_id'],
			'operation_key'=>(string)$status['operation_key'],
			'operation_binding_sha256'=>(string)$status['operation_binding_sha256'],
			'journal_head_sha256'=>(string)$status['journal_head_sha256'],
			'lifecycle_state'=>$state,
			'terminal_outcome'=>$outcome,
			'needs_recovery'=>$needs_recovery,
			'blockers'=>$blockers,
			'ready'=>$needs_recovery&&empty($blockers),
			'status'=>$status,
			'trace_summary'=>array('count'=>$trace['count'],'chain_valid'=>$trace['chain_valid'],'complete'=>$trace['complete']),
			'read_only'=>true,'mutation_performed'=>false
		);
	}

	/** Read-only comparison of an exact journal-bound expected postimage.
	 * The caller-supplied target is not a signed plan or ownership proof.
	 */
	public static function observe_resource_postimage(string $operation_id, array $target):array {
		$out=['contract'=>'mad4b.resource-postimage-comparison.v1','state'=>'READBACK_UNAVAILABLE',
			'authorizing'=>false,'mutation_performed'=>false,'causal_effect_verified'=>false,
			'retry_authorized'=>false,'execution_receipt_eligible'=>false];
		$keys=['site_uuid','canonical_origin','environment','resource_id','ownership_scope','preimage_sha256',
			'postimage_sha256','pre_manifest_sha256','post_manifest_sha256','company_preservation_sha256'];
		if(!current_user_can('manage_options')||count($target)!==count($keys)||array_diff($keys,array_keys($target)))return $out;
		foreach($keys as $key)if(!is_string($target[$key])||strlen($target[$key])>512)return $out;
		foreach(['preimage_sha256','postimage_sha256','pre_manifest_sha256','post_manifest_sha256','company_preservation_sha256'] as $key)
			if(!preg_match('/^[a-f0-9]{64}$/D',$target[$key]))return $out;
		if(!preg_match('/^[1-9][0-9]{0,9}$/D',$target['resource_id']))return $out;
		$digest=MAD4B_SCP_Canonicalization::digest('resource-postimage-target:v1',$target);
		if(is_wp_error($digest))return $out;
		$j='MAD4B_SCP_Operation_Journal';$reader='MAD4B_Company_Exact_Resource_Evidence_V1';
		if(!is_callable([$j,'trace'])||!is_callable([$reader,'observe_committed_post']))return $out;
		$head=$j::head($operation_id);$trace=$j::trace($operation_id,1000);
		if(is_wp_error($head)||is_wp_error($trace)||empty($trace['complete'])||empty($trace['chain_valid'])||
			$trace['count']!==(int)$head['latest_sequence']||
			($trace['events'][$trace['count']-1]['event_sha256']??null)!==$head['latest_event_sha256'])return $out;
		$references=[];
		foreach($trace['events'] as $event){
			$m=$event['safe_metadata'];
			if($event['event_type']==='resource_effect_observed'&&($m['scope']??null)==='immediate'&&
				($m['resource_set_sha256']??null)===$digest)$references[]=$event['event_sha256'];
		}
		if(!$references){$out['state']='TARGET_REFERENCE_NOT_OBSERVED';return $out;}
		$sample=$reader::observe_committed_post($target['resource_id']);
		$after=$j::head($operation_id);
		if(is_wp_error($after)||$after!==$head){$out['state']='JOURNAL_CHANGED_DURING_READBACK';return $out;}
		if(($sample['state']??null)!=='PHYSICAL_SAMPLE_OBSERVED')return $out;
		foreach(['site_uuid','canonical_origin','environment','ownership_scope','company_preservation_sha256'] as $key)
			if($target[$key]!==$sample[$key]){$out['state']='IDENTITY_OR_PRESERVATION_MISMATCH';return $out;}
		if($sample['resource_key']!=='wordpress.post:'.$target['resource_id'])return $out;
		$pre=$sample['before_sha256']===$target['preimage_sha256']&&$sample['resource_manifest_sha256']===$target['pre_manifest_sha256'];
		$post=$sample['before_sha256']===$target['postimage_sha256']&&$sample['resource_manifest_sha256']===$target['post_manifest_sha256'];
		$out['state']=$pre&&$post?'UNCHANGED_TARGET_MATCH':($post?'POSTIMAGE_MATCH':($pre?'PREIMAGE_MATCH':'OTHER_PHYSICAL_STATE'));
		$out['target_sha256']=$digest;$out['journal_head_sha256']=$head['latest_event_sha256'];
		$out['reference_event_sha256']=$references;$out['physical_observation_sha256']=$sample['observation_sha256'];
		$out['operation_id']=$trace['operation_id'];
		return $out;
	}
	/** Compare one exact declared set, never infer closure from a subset. */
	public static function observe_resource_postimage_set(string $operation_id,array $targets):array {
		return self::compare_resource_set($operation_id,$targets,false);
	}
	public static function observe_typed_resource_postimage_set(string $operation_id,array $targets):array {
		return self::compare_resource_set($operation_id,$targets,true);
	}
	private static function compare_resource_set(string $operation_id,array $targets,bool $typed):array {
		$out=['contract'=>$typed?'mad4b.resource-typed-postimage-set-comparison.v1':'mad4b.resource-postimage-set-comparison.v1','state'=>'READBACK_UNAVAILABLE',
			'authorizing'=>false,'mutation_performed'=>false,'causal_effect_verified'=>false,
			'retry_authorized'=>false,'execution_receipt_eligible'=>false,'snapshot_certified'=>false,'effect_closure_verified'=>false];
		$keys=['site_uuid','canonical_origin','environment','resource_id','ownership_scope','preimage_sha256',
			'postimage_sha256','pre_manifest_sha256','post_manifest_sha256','company_preservation_sha256'];
		if(!current_user_can('manage_options')||!array_is_list($targets)||!$targets||count($targets)>20)return $out;
		if($typed)$keys[]='resource_type';
		$indexed=[];
		foreach($targets as $t){
			if(!is_array($t)||count($t)!==count($keys)||array_diff($keys,array_keys($t)))return $out;
			foreach($keys as $key)if(!is_string($t[$key])||strlen($t[$key])>512)return $out;
			foreach(['preimage_sha256','postimage_sha256','pre_manifest_sha256','post_manifest_sha256','company_preservation_sha256'] as $key)
				if(!preg_match('/^[a-f0-9]{64}$/D',$t[$key]))return $out;
			$id=$t['resource_id'];
			$type=$typed?$t['resource_type']:'wordpress.post';
			if(!in_array($type,['wordpress.post','wordpress.term','jetengine.cct','jetengine.relation','jetengine.custom_post_meta'],true)||!preg_match($type==='jetengine.cct'?'/^[a-z0-9_-]{1,80}:[1-9][0-9]{0,9}:[1-9][0-9]{0,9}$/D':($type==='jetengine.relation'?'/^[1-9][0-9]{0,9}:[1-9][0-9]{0,9}:[1-9][0-9]{0,9}$/D':($type==='jetengine.custom_post_meta'?'/^[a-z0-9_-]{1,20}:[1-9][0-9]{0,9}$/D':'/^[1-9][0-9]{0,9}$/D')),$id)||isset($indexed[$type.':'.$id]))return $out;
			$indexed[$type.':'.$id]=$t;
		}
		ksort($indexed,SORT_STRING);$targets=array_values($indexed);
		$digest=MAD4B_SCP_Canonicalization::digest($typed?'resource-typed-postimage-target-set:v1':'resource-postimage-target-set:v1',$targets);
		if(is_wp_error($digest))return $out;
		$j='MAD4B_SCP_Operation_Journal';$reader='MAD4B_Company_Exact_Resource_Evidence_V1';
		if(!is_callable([$j,'trace'])||!is_callable([$reader,$typed?'observe_committed_resource_set':'observe_committed_post_set']))return $out;
		$head=$j::head($operation_id);$trace=$j::trace($operation_id,1000);
		if(is_wp_error($head)||is_wp_error($trace)||empty($trace['complete'])||empty($trace['chain_valid'])||
			$trace['count']!==(int)$head['latest_sequence']||
			($trace['events'][$trace['count']-1]['event_sha256']??null)!==$head['latest_event_sha256'])return $out;
		$references=[];
		foreach($trace['events'] as $event){
			$m=$event['safe_metadata'];
			if($event['event_type']==='resource_effect_observed'&&($m['scope']??null)==='immediate'&&
				($m['resource_set_sha256']??null)===$digest)$references[]=$event['event_sha256'];
		}
		if(!$references){$out['state']='TARGET_REFERENCE_NOT_OBSERVED';return $out;}
		$sample=$typed?$reader::observe_committed_resource_set(array_map(static fn($t)=>['resource_type'=>$t['resource_type'],'resource_id'=>$t['resource_id']],$targets)):$reader::observe_committed_post_set(array_column($targets,'resource_id'));
		$after=$j::head($operation_id);
		if(is_wp_error($after)||$after!==$head){$out['state']='JOURNAL_CHANGED_DURING_READBACK';return $out;}
		if(($sample['state']??null)!=='PHYSICAL_SET_SAMPLE_OBSERVED'||count($sample['resources'])!==count($targets))return $out;
		$states=[];$allPre=true;$allPost=true;
		foreach($targets as $i=>$t){
			$r=$sample['resources'][$i];
			foreach(['site_uuid','canonical_origin','environment','ownership_scope','company_preservation_sha256'] as $key)
				if($t[$key]!==$r[$key]){$out['state']='IDENTITY_OR_PRESERVATION_MISMATCH';return $out;}
			if($r['resource_key']!==($typed?$t['resource_type']:'wordpress.post').':'.$t['resource_id'])return $out;
			$pre=$r['before_sha256']===$t['preimage_sha256']&&$r['resource_manifest_sha256']===$t['pre_manifest_sha256'];
			$post=$r['before_sha256']===$t['postimage_sha256']&&$r['resource_manifest_sha256']===$t['post_manifest_sha256'];
			$states[]=['resource_key'=>$r['resource_key'],'state'=>$pre&&$post?'UNCHANGED_TARGET_MATCH':($post?'POSTIMAGE_MATCH':($pre?'PREIMAGE_MATCH':'OTHER_PHYSICAL_STATE'))];
			$allPre=$allPre&&$pre;$allPost=$allPost&&$post;
		}
		$out['state']=$allPre&&$allPost?'ALL_UNCHANGED_TARGET_MATCH':($allPost?'ALL_POSTIMAGE_MATCH':($allPre?'ALL_PREIMAGE_MATCH':'MIXED_OR_OTHER_PHYSICAL_STATE'));
		$out['resources']=$states;$out['target_sha256']=$digest;$out['journal_head_sha256']=$head['latest_event_sha256'];
		$out['reference_event_sha256']=$references;$out['physical_observation_sha256']=$sample['observation_sha256'];
		$out['operation_id']=$trace['operation_id'];
		return $out;
	}
	public static function plan(array $input){
		$operation_id=isset($input['operation_id'])?(string)$input['operation_id']:'';
		$inspect=self::inspect($operation_id);
		if(is_wp_error($inspect)) return $inspect;
		$required=array('current_state_sha256','provider_state_digest','pipeline_settings_sha256','policy_sha256','environment');
		foreach($required as $key){
			if(!isset($input[$key])||''===trim((string)$input[$key])) return new WP_Error('mad4b_recovery_plan_evidence_missing','Recovery plan requires exact current evidence.',array('missing'=>$key));
		}
		foreach(array('current_state_sha256','provider_state_digest','pipeline_settings_sha256','policy_sha256') as $key){
			if(1!==preg_match('/^[a-f0-9]{64}$/',strtolower((string)$input[$key]))) return new WP_Error('mad4b_recovery_plan_digest_invalid','Recovery plan digest is invalid.',array('field'=>$key));
		}
		$now=time();
		$basis=array(
			'operation_id'=>$inspect['operation_id'],
			'operation_key'=>$inspect['operation_key'],
			'operation_binding_sha256'=>$inspect['operation_binding_sha256'],
			'journal_head_sha256'=>$inspect['journal_head_sha256'],
			'current_state_sha256'=>strtolower((string)$input['current_state_sha256']),
			'provider_state_digest'=>strtolower((string)$input['provider_state_digest']),
			'pipeline_settings_sha256'=>strtolower((string)$input['pipeline_settings_sha256']),
			'policy_sha256'=>strtolower((string)$input['policy_sha256']),
			'environment'=>sanitize_key((string)$input['environment']),
			'generated_at'=>gmdate('c',$now),
			'expires_at'=>gmdate('c',$now+self::PLAN_TTL),
			'action'=>'reconcile_owned_dynamic_content_state',
		);
		$sha=MAD4B_SCP_Canonicalization::digest('dynamic-recovery-plan:v1',$basis);
		if(is_wp_error($sha)) return $sha;
		$blockers=isset($inspect['blockers'])?(array)$inspect['blockers']:array();
		if(empty($inspect['needs_recovery'])) $blockers[]='recovery_not_required';
		return array(
			'contract'=>self::PLAN_CONTRACT,
			'ready'=>empty($blockers),
			'blockers'=>array_values(array_unique($blockers)),
			'plan_sha256'=>$sha,
			'plan'=>$basis,
			'approval_requirement'=>array('impact_level'=>'high','impact_flags'=>array('recovery'),'ai_approval_allowed'=>false),
			'read_only'=>true,'mutation_performed'=>false
		);
	}
}
