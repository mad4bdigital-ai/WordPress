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
	/** Candidate samples are unsigned observations, not historical proof.
	 * Never convert a changed discovery boundary into creation/deletion. */
	public static function compare_cross_storage_samples(array $before,array $after):array {
		$out=['contract'=>'mad4b.cross-storage-delta.v1','state'=>'SAMPLE_INVALID',
			'authorizing'=>false,'execution_ready'=>false,'causal_effect_verified'=>false,
			'effect_closure_verified'=>false,'snapshot_certified'=>false];
		if(!current_user_can('manage_options'))return $out;
		$identity=['site_uuid','canonical_origin','environment','company_preservation_sha256'];
		$index=static function(array $s)use($identity){
			$sha=$s['observation_sha256']??null;unset($s['observation_sha256']);
			if(!is_string($sha)||!hash_equals($sha,hash('sha256',serialize($s)))||
				($s['contract']??null)!=='mad4b.cross-storage-candidate-evidence.v1'||
				($s['state']??null)!=='CANDIDATE_PHYSICAL_SET_OBSERVED'||
				!is_array($s['root_ids']??null)||!is_int($s['depth_limit']??null)||
				!is_array($s['discovery_blockers']??null)||!is_string($s['discovery_sha256']??null))return null;
			$p=$s['physical_observation']??null;
			if(!is_array($p)||($p['state']??null)!=='PHYSICAL_SET_SAMPLE_OBSERVED'||
				($p['contract']??null)!=='mad4b.resource-committed-typed-set-observation.v1')return null;
			$ps=$p['observation_sha256']??null;unset($p['observation_sha256']);
			$json=wp_json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
			if(!is_string($ps)||!is_string($json)||!hash_equals($ps,hash('sha256',$json)))return null;
			$rows=$p['resources']??null;$members=$s['candidate_members']??null;
			if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>20||
				!is_array($members)||!array_is_list($members)||count($members)!==count($rows))return null;
			$index=[];$site=null;
			foreach($rows as $i=>$r){
				if(!is_array($r)||($r['state']??null)!=='EXACT_RESOURCE_READ_ONLY_OBSERVED')return null;
				foreach(array_merge($identity,['resource_type','resource_id','resource_key','ownership_scope','before_sha256','resource_manifest_sha256']) as $k)
					if(!is_string($r[$k]??null)||strlen($r[$k])>512||$r[$k]==='')return null;
				foreach(['before_sha256','resource_manifest_sha256','company_preservation_sha256'] as $k)
					if(!preg_match('/^[a-f0-9]{64}$/D',$r[$k]))return null;
				$key=$r['resource_type'].':'.$r['resource_id'];
				if($r['resource_key']!==$key||isset($index[$key])||$members[$i]!==['resource_type'=>$r['resource_type'],'resource_id'=>$r['resource_id']])return null;
				$local=array_intersect_key($r,array_flip($identity));
				if($site!==null&&$local!==$site)return null;
				$site=$local;$index[$key]=$r;
			}
			return ['site'=>$site,'rows'=>$index,'roots'=>$s['root_ids'],'depth'=>$s['depth_limit'],'blockers'=>$s['discovery_blockers'],'graph'=>$s['discovery_sha256']];
		};
		$a=$index($before);$b=$index($after);
		if(!$a||!$b)return $out;
		if($a['site']!==$b['site']){$out['state']='IDENTITY_OR_PRESERVATION_MISMATCH';return $out;}
		if($a['roots']!==$b['roots']||$a['depth']!==$b['depth']){$out['state']='DISCOVERY_SCOPE_MISMATCH';return $out;}
		$keys=array_unique(array_merge(array_keys($a['rows']),array_keys($b['rows'])));sort($keys,SORT_STRING);
		$changes=[];$targets=[];$sameSet=true;
		foreach($keys as $key){
			$x=$a['rows'][$key]??null;$y=$b['rows'][$key]??null;
			if(!$x||!$y){$sameSet=false;$changes[]=['resource_key'=>$key,'state'=>$x?'CANDIDATE_NOT_REDISCOVERED':'CANDIDATE_NEWLY_DISCOVERED'];continue;}
			if($x['ownership_scope']!==$y['ownership_scope']){$out['state']='IDENTITY_OR_PRESERVATION_MISMATCH';return $out;}
			$same=$x['before_sha256']===$y['before_sha256']&&$x['resource_manifest_sha256']===$y['resource_manifest_sha256'];
			$changes[]=['resource_key'=>$key,'state'=>$same?'OBSERVED_UNCHANGED':'OBSERVED_STATE_CHANGED'];
			$targets[]=array_intersect_key($x,array_flip(array_merge($identity,['resource_type','resource_id','ownership_scope'])))+
				['preimage_sha256'=>$x['before_sha256'],'postimage_sha256'=>$y['before_sha256'],
				 'pre_manifest_sha256'=>$x['resource_manifest_sha256'],'post_manifest_sha256'=>$y['resource_manifest_sha256']];
		}
		$out['state']=$sameSet?'SAME_CANDIDATE_SET_COMPARED':'CANDIDATE_MEMBERSHIP_CHANGED';
		$out['resources']=$changes;$out['graph_changed']=$a['graph']!==$b['graph'];
		$out['before_blockers']=$a['blockers'];$out['after_blockers']=$b['blockers'];
		$out['before_observation_sha256']=$before['observation_sha256'];$out['after_observation_sha256']=$after['observation_sha256'];
		// Never offer a truncated intersection as a complete target set.
		if($sameSet){
			$digest=MAD4B_SCP_Canonicalization::digest('resource-typed-postimage-target-set:v1',$targets);
			if(is_wp_error($digest))return $out;
			$out['targets']=$targets;$out['target_sha256']=$digest;
		}
		return $out;
	}
	public static function observe_cross_storage_postimage(string $operation_id,array $before,array $after):array {
		$delta=self::compare_cross_storage_samples($before,$after);
		if(($delta['state']??null)!=='SAME_CANDIDATE_SET_COMPARED'||empty($delta['targets']))return $delta;
		$delta['journal_comparison']=self::observe_typed_resource_postimage_set($operation_id,$delta['targets']);
		return $delta;
	}
	/** Advisory reconciliation review, deliberately separate from an
	 * executable recovery plan. No operation is selected for mutation. */
	public static function plan_cross_storage_review(string $operation_id,array $before,array $after):array {
		$out=['contract'=>'mad4b.cross-storage-reconciliation-review.v1','state'=>'REVIEW_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'mutation_performed'=>false,'retry_authorized'=>false,
			'effect_closure_verified'=>false,'snapshot_certified'=>false];
		if(!current_user_can('manage_options'))return $out;
		$inspect=self::inspect($operation_id);if(is_wp_error($inspect))return $out;
		$delta=self::observe_cross_storage_postimage($operation_id,$before,$after);
		$out['delta_state']=$delta['state'];$out['operation_id']=$inspect['operation_id'];
		$out['journal_head_sha256']=$inspect['journal_head_sha256'];
		$out['blockers']=$inspect['blockers'];
		if(!in_array($delta['state'],['SAME_CANDIDATE_SET_COMPARED','CANDIDATE_MEMBERSHIP_CHANGED'],true)){
			$out['blockers'][]=$delta['state'];return $out;
		}
		$out['blockers']=array_values(array_unique(array_merge($out['blockers'],$delta['before_blockers'],$delta['after_blockers'])));
		$comparison=$delta['journal_comparison']??null;$current=[];
		if(is_array($comparison)&&isset($comparison['resources'])&&($comparison['journal_head_sha256']??null)===$inspect['journal_head_sha256'])
			$current=array_column($comparison['resources'],'state','resource_key');
		$out['journal_comparison_state']=$comparison['state']??'NOT_COMPARED';
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$bindings=MAD4B_SCP_Progressive_Operation_Discovery::observe_existing_resource_review_bindings();
		$rows=[];
		foreach($delta['resources'] as $r){
			$key=$r['resource_key'];$state=$current[$key]??'CURRENT_STATE_UNVERIFIED';
			if($state==='UNCHANGED_TARGET_MATCH'||$state==='POSTIMAGE_MATCH')$action='PRESERVE_OBSERVED_STATE';
			elseif($state==='PREIMAGE_MATCH')$action='REVIEW_ORIGINAL_OPERATION_OUTCOME';
			elseif($state==='OTHER_PHYSICAL_STATE')$action='REVIEW_CONFLICTING_PHYSICAL_STATE';
			else $action='REOBSERVE_EXACT_RESOURCE_AND_MEMBERSHIP';
			$type=explode(':',$key,2)[0];
			$refs=in_array($state,['PREIMAGE_MATCH','OTHER_PHYSICAL_STATE'],true)?
				array_values(array_filter($bindings,static fn($b)=>$b['resource_type']===$type)):[];
			$rows[]=['resource_key'=>$key,'historical_delta'=>$r['state'],'current_state'=>$state,'review_action'=>$action,
				'registered_type_references'=>$refs,'exact_repair_operation'=>null,'execution_ready'=>false];
		}
		$end=self::inspect($operation_id);
		if(is_wp_error($end)||$end['journal_head_sha256']!==$inspect['journal_head_sha256']||
			$bindings!==MAD4B_SCP_Progressive_Operation_Discovery::observe_existing_resource_review_bindings()){
			$out['blockers'][]='review_basis_changed';return $out;
		}
		$out['state']='ADVISORY_REVIEW_PROJECTED';$out['resources']=$rows;
		$out['before_observation_sha256']=$delta['before_observation_sha256'];$out['after_observation_sha256']=$delta['after_observation_sha256'];
		$out['target_sha256']=$delta['target_sha256']??null;
		$out['review_sha256']=hash('sha256',serialize($out));
		return $out;
	}
	/** Caller supplies a prior exact row observation, never a desired value.
	 * Compare current bytes and only project matching original selectors. */
	public static function review_exact_meta_row(array $prior):array {
		$out=['contract'=>'mad4b.exact-meta-row-reconciliation-review.v1','state'=>'SAMPLE_INVALID',
			'authorizing'=>false,'execution_ready'=>false,'retry_authorized'=>false,
			'exact_repair_operation'=>null,'desired_value_verified'=>false,'historical_sample_authenticated'=>false];
		if(!current_user_can('manage_options'))return $out;
		$sha=$prior['observation_sha256']??null;$copy=$prior;unset($copy['observation_sha256']);
		if(!is_string($sha)||!hash_equals($sha,hash('sha256',serialize($copy)))||
			($prior['contract']??null)!=='mad4b.post-meta-row-sample.v1'||($prior['state']??null)!=='PHYSICAL_ROW_SAMPLE_OBSERVED'||
			!is_int($id=$prior['post_id']??null)||!is_int($mid=$prior['meta_id']??null)||!is_string($key=$prior['key']??null)||
			!is_array($old=$prior['row']??null))return $out;
		foreach(['identity_sha256','row_state_sha256','sibling_set_sha256','other_rows_sha256'] as $k)
			if(!is_string($old[$k]??null)||!preg_match('/^[a-f0-9]{64}$/D',$old[$k]))return $out;
		if(!is_int($old['row_count']??null)||$old['row_count']<1)return $out;
		require_once __DIR__.'/class-mad4b-scp-resource-registry.php';
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$read=static fn()=>MAD4B_SCP_Resource_Registry::observe_post_meta_row($id,$key,$mid);
		$current=$read();$out['state']='CURRENT_ROW_UNAVAILABLE';
		if($current['state']!=='PHYSICAL_ROW_SAMPLE_OBSERVED')return $out;
		$now=$current['row'];
		if($old['identity_sha256']!==$now['identity_sha256']){$out['state']='ROW_IDENTITY_MISMATCH';return $out;}
		$out['row_changed']=$old['row_state_sha256']!==$now['row_state_sha256'];
		$out['siblings_changed']=$old['other_rows_sha256']!==$now['other_rows_sha256'];
		$out['before_observation_sha256']=$sha;$out['current_observation_sha256']=$current['observation_sha256'];
		$refs=[];
		if(!$out['row_changed']&&!$out['siblings_changed'])$out['state']='OBSERVED_ROW_UNCHANGED';
		elseif($old['row_count']!==1||$now['row_count']!==1)$out['state']='MULTI_ROW_REVIEW_REQUIRED';
		else{
			$out['state']='EXACT_FIELD_SELECTOR_REVIEW';
			$refs=MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_review_bindings($id,$key);
		}
		if($current!==$read()||($out['state']==='EXACT_FIELD_SELECTOR_REVIEW'&&
			$refs!==MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_review_bindings($id,$key))){
			$out['state']='REVIEW_BASIS_CHANGED';return $out;
		}
		$out['registered_field_references']=$refs;
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}
	/** Compare bounded safe field inventories, never infer desired values. */
	public static function review_post_field_inventory(array $prior):array {
		$out=['contract'=>'mad4b.post-field-inventory-review.v1','state'=>'SAMPLE_INVALID',
			'authorizing'=>false,'execution_ready'=>false,'historical_sample_authenticated'=>false,
			'field_routing_verified'=>false,'desired_value_verified'=>false];
		if(!current_user_can('manage_options'))return $out;
		$sha=$prior['observation_sha256']??null;$copy=$prior;unset($copy['observation_sha256']);
		if(!is_string($sha)||!hash_equals($sha,hash('sha256',serialize($copy)))||
			($prior['contract']??null)!=='mad4b.post-field-inventory.v1'||($prior['state']??null)!=='PHYSICAL_FIELD_INVENTORY_OBSERVED'||
			!is_int($id=$prior['post_id']??null)||!is_array($old=$prior['fields']??null)||count($old)>262)return $out;
		require_once __DIR__.'/class-mad4b-scp-resource-registry.php';
		require_once __DIR__.'/class-mad4b-scp-progressive-operation-discovery.php';
		$read=static fn()=>MAD4B_SCP_Resource_Registry::observe_post_field_inventory($id);
		$current=$read();$out['state']='CURRENT_INVENTORY_UNAVAILABLE';
		if($current['state']!=='PHYSICAL_FIELD_INVENTORY_OBSERVED')return $out;
		foreach(['identity_sha256','custom_storage_identity_sha256','owner_state'] as $k)
			if(!array_key_exists($k,$prior)||$prior[$k]!==$current[$k]){$out['state']='STORAGE_IDENTITY_CHANGED';return $out;}
		$now=$current['fields'];$keys=array_unique(array_merge(array_keys($old),array_keys($now)));sort($keys,SORT_STRING);
		$changes=[];$refs=[];
		foreach($keys as $k){
			$x=$old[$k]??null;$y=$now[$k]??null;
			foreach([$x,$y] as $f)if($f!==null&&(!is_array($f)||!is_string($f['field']??null)||
				!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,190}$/D',$f['field'])||
				MAD4B_SCP_Policy::is_sensitive_database_column($f['field'])||
				!in_array($f['storage']??null,['wordpress_postmeta','jetengine_custom_post_meta'],true)||
				$k!==($f['storage']==='wordpress_postmeta'?'postmeta:':'custom:').$f['field']||
				!is_int($f['row_count']??null)||$f['row_count']<1||
				!is_string($f['state_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$f['state_sha256']))){
					$out['state']='SAMPLE_INVALID';return $out;
			}
			if($x===$y)continue;
			$f=$y??$x;$key=$f['field'];$overlap=(isset($old['postmeta:'.$key])||isset($now['postmeta:'.$key]))&&
				(isset($old['custom:'.$key])||isset($now['custom:'.$key]));
			$state=!$x?'FIELD_NEWLY_OBSERVED':(!$y?'FIELD_NOT_REOBSERVED':($overlap?'MULTIPLE_STORAGE_LOCATIONS_REVIEW':
				($x['row_count']!==1||$y['row_count']!==1?'MULTI_ROW_REVIEW_REQUIRED':'FIELD_STATE_CHANGED')));
			$links=[];
			if($state==='FIELD_STATE_CHANGED'&&$f['storage']==='wordpress_postmeta'&&
				($x['first_row_identity_sha256']??null)===($y['first_row_identity_sha256']??null)){
				$links=MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_review_bindings($id,$key);
				$refs[$key]=$links;
			}
			$changes[]=['field'=>$key,'storage'=>$f['storage'],'state'=>$state,'storage_overlap_observed'=>$overlap,
				'registered_field_references'=>$links,'exact_repair_operation'=>null];
		}
		if($current!==$read()){$out['state']='REVIEW_BASIS_CHANGED';return $out;}
		foreach($refs as $key=>$links)if($links!==MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_review_bindings($id,$key)){
			$out['state']='REVIEW_BASIS_CHANGED';return $out;
		}
		$out['state']='FIELD_INVENTORY_REVIEW_PROJECTED';$out['changes']=$changes;
		$out['before_observation_sha256']=$sha;$out['current_observation_sha256']=$current['observation_sha256'];
		$out['excluded_scope_changed']=($prior['excluded_postmeta_rows']??null)!==$current['excluded_postmeta_rows']||
			($prior['excluded_custom_fields']??null)!==$current['excluded_custom_fields'];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Bind one automatically detected field delta to the exact current storage
	 * and registered selectors. Advisory only: neither a writer nor a value. */
	public static function review_storage_bound_field(array $prior,string $key):array {
		$out=['contract'=>'mad4b.storage-bound-field-review.v1','state'=>'FIELD_REVIEW_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'historical_sample_authenticated'=>false,
			'write_routing_verified'=>false,'desired_value_verified'=>false,'exact_repair_operation'=>null];
		if(!current_user_can('manage_options'))return $out;
		$review=self::review_post_field_inventory($prior);
		if($review['state']!=='FIELD_INVENTORY_REVIEW_PROJECTED'){$out['state']=$review['state'];return $out;}
		$matches=array_values(array_filter($review['changes'],static fn($c)=>$c['field']===$key));
		if(!$matches)return $out;
		if(count($matches)!==1||$matches[0]['storage_overlap_observed']){$out['state']='MULTIPLE_STORAGE_LOCATIONS_REVIEW';return $out;}
		$c=$matches[0];if($c['state']!=='FIELD_STATE_CHANGED'){$out['state']=$c['state'];return $out;}
		$id=$prior['post_id'];$reg='MAD4B_SCP_Resource_Registry';$discovery='MAD4B_SCP_Progressive_Operation_Discovery';
		$current=$reg::observe_post_field_inventory($id);
		if(($current['observation_sha256']??null)!==$review['current_observation_sha256']){$out['state']='REVIEW_BASIS_CHANGED';return $out;}
		$slot=($c['storage']==='wordpress_postmeta'?'postmeta:':'custom:').$key;
		$old=$prior['fields'][$slot];$now=$current['fields'][$slot];
		$rowIdentity=$c['storage']==='wordpress_postmeta'?($now['first_row_identity_sha256']??null):$current['custom_storage_identity_sha256'];
		$oldIdentity=$c['storage']==='wordpress_postmeta'?($old['first_row_identity_sha256']??null):$prior['custom_storage_identity_sha256'];
		if(!is_string($rowIdentity)||!preg_match('/^[a-f0-9]{64}$/D',$rowIdentity)||$rowIdentity!==$oldIdentity){$out['state']='ROW_IDENTITY_MISMATCH';return $out;}
		$parity=$reg::observe_native_field_parity($id,$key);
		if(($parity['state']??null)!=='SCALAR_VALUE_MATCH'){$out['state']=$parity['state'];return $out;}
		if(($parity['inventory_observation_sha256']??null)!==$current['observation_sha256']||$parity['storage']!==$c['storage']){$out['state']='REVIEW_BASIS_CHANGED';return $out;}
		$refs=$discovery::observe_meta_field_review_bindings($id,$key);
		if($review!==self::review_post_field_inventory($prior)||$parity!==$reg::observe_native_field_parity($id,$key)||
			$refs!==$discovery::observe_meta_field_review_bindings($id,$key)){$out['state']='REVIEW_BASIS_CHANGED';return $out;}
		$out['state']=$refs?'STORAGE_BOUND_SELECTOR_REVIEW':'NO_REGISTERED_SELECTOR_OBSERVED';
		$out['post_id']=$id;$out['field']=$key;$out['storage']=$c['storage'];
		$out['resource_identity_sha256']=$current['identity_sha256'];$out['storage_row_identity_sha256']=$rowIdentity;
		$out['prior_field_state_sha256']=$old['state_sha256'];$out['current_field_state_sha256']=$now['state_sha256'];
		$out['inventory_review_sha256']=$review['review_sha256'];$out['native_parity_observation_sha256']=$parity['physical_observation_sha256'];
		$out['registered_field_references']=$refs;$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Bind source-declared semantic roles to a stable observed scalar state.
	 * No desired value, write-route qualification or executable input is returned. */
	public static function review_scalar_input_basis(int $id,string $key):array {
		$out=['contract'=>'mad4b.scalar-input-basis-review.v1','state'=>'INPUT_BASIS_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'desired_value_verified'=>false,
			'write_routing_verified'=>false,'repair_input_generated'=>false,'operations'=>[]];
		if(!current_user_can('manage_options'))return $out;
		$r='MAD4B_SCP_Resource_Registry';$d='MAD4B_SCP_Progressive_Operation_Discovery';
		if(!is_callable([$r,'observe_native_field_parity'])||!is_callable([$d,'observe_meta_field_input_shapes']))return $out;
		$parity=$r::observe_native_field_parity($id,$key);
		if(($parity['state']??null)!=='SCALAR_VALUE_MATCH'){$out['state']=$parity['state'];return $out;}
		$shapes=$d::observe_meta_field_input_shapes($id,$key);
		if($shapes['state']!=='REGISTERED_INPUT_SHAPES_OBSERVED'){$out['state']=$shapes['state'];return $out;}
		$rows=[];
		foreach($shapes['operations'] as $shape){
			$roles=$shape['declared_input_roles'];
			if(!is_array($roles)||$roles['effect']!=='set'||$roles['hash_contract']!=='sha256_wp_json_encode_value')continue;
			$rows[]=['ability'=>$shape['ability'],'registration_sha256'=>$shape['registration_sha256'],
				'roles_sha256'=>$roles['roles_sha256'],'input_schema_sha256'=>$shape['input_schema_sha256'],
				'observed_value_digest_role'=>$roles['expected_value_sha256_parameter'],
				'observed_existence_role'=>$roles['existence_parameter'],
				'creation_control_role'=>$roles['create_parameter'],'desired_value_role'=>$roles['value_parameter'],
				'runtime_semantics_verified'=>false,'authorizing'=>false];
		}
		if($parity!==$r::observe_native_field_parity($id,$key)||$shapes!==$d::observe_meta_field_input_shapes($id,$key)){$out['state']='INPUT_BASIS_CHANGED';return $out;}
		$out['state']=$rows?'SCALAR_INPUT_BASIS_OBSERVED':'NO_DECLARED_SCALAR_SET_ROLES';
		$out['post_id']=$id;$out['field']=$key;$out['storage']=$parity['storage'];
		foreach(['resource_identity_sha256','storage_row_identity_sha256','field_state_sha256','native_state_sha256','native_value_sha256','physical_observation_sha256','native_target_fingerprint'] as $k)$out[$k]=$parity[$k];
		$out['observed_exists']=true;$out['schema_review_sha256']=$shapes['review_sha256'];$out['operations']=$rows;
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}
	/** Join local historical evidence to the exact current input basis.
	 * This is a review, not a decision to restore a historically valid value. */
	public static function review_scalar_journal_input_basis(array $prior,string $key,MAD4B_SCP_Adapter_Base $adapter,string $ability,string $mutation,string $targetType,string $targetId,array $target):array {
		$out=['contract'=>'mad4b.scalar-journal-input-basis-review.v1','state'=>'JOURNAL_INPUT_BASIS_UNAVAILABLE',
			'authorizing'=>false,'execution_ready'=>false,'desired_value_verified'=>false,'external_anchor_verified'=>false,
			'later_mutation_conflicts_excluded'=>false,'write_routing_verified'=>false,'repair_input_generated'=>false];
		if(!current_user_can('manage_options')||!is_callable(['MAD4B_SCP_Reversible_Adapter_Mutations','observe_scalar_journal_audit']))return $out;
		$field=self::review_storage_bound_field($prior,$key);
		if($field['state']!=='STORAGE_BOUND_SELECTOR_REVIEW'){$out['state']=$field['state'];return $out;}
		$id=$field['post_id'];$basis=self::review_scalar_input_basis($id,$key);
		if($basis['state']!=='SCALAR_INPUT_BASIS_OBSERVED'){$out['state']=$basis['state'];return $out;}
		$refs=array_values(array_filter($field['registered_field_references'],static fn($r)=>$r['ability']===$ability));
		$roles=array_values(array_filter($basis['operations'],static fn($r)=>$r['ability']===$ability));
		if(count($refs)!==1||count($roles)!==1||$refs[0]['identity_selectors']!==$target||$refs[0]['registration_sha256']!==$roles[0]['registration_sha256']){$out['state']='REGISTERED_SET_TARGET_MISMATCH';return $out;}
		$j='MAD4B_SCP_Reversible_Adapter_Mutations';
		$pre=$j::observe_recorded_scalar_preimage($adapter,$ability,$mutation,$targetType,$targetId,$target);
		if(($pre['recorded_storage_identity_matches']??false)!==true){$out['state']='STORAGE_BOUND_JOURNAL_REQUIRED';return $out;}
		if($pre['recorded_inventory_sha256']!==$prior['observation_sha256']||$pre['recorded_field_state_sha256']!==$field['prior_field_state_sha256']||
			$pre['registration_sha256']!==$roles[0]['registration_sha256']||$pre['recorded_after_sha256']!==$basis['native_state_sha256']||
			$field['native_parity_observation_sha256']!==$basis['physical_observation_sha256']||$field['current_field_state_sha256']!==$basis['field_state_sha256']||$field['storage']!==$basis['storage']){$out['state']='HISTORICAL_INPUT_BASIS_MISMATCH';return $out;}
		foreach(['resource_identity_sha256','storage_row_identity_sha256'] as $k)if($field[$k]!==$basis[$k]||$field[$k]!==$pre[$k]){$out['state']='HISTORICAL_INPUT_BASIS_MISMATCH';return $out;}
		$audit=$j::observe_scalar_journal_audit($adapter,$ability,$mutation,$targetType,$targetId,$target);
		if($audit['state']!=='LOCAL_JOURNAL_AND_AUDIT_MATCH'){$out['state']=$audit['state'];return $out;}
		if($audit['preimage_review_sha256']!==$pre['review_sha256']||$field!==self::review_storage_bound_field($prior,$key)||
			$basis!==self::review_scalar_input_basis($id,$key)||$audit!==$j::observe_scalar_journal_audit($adapter,$ability,$mutation,$targetType,$targetId,$target)){$out['state']='JOURNAL_INPUT_BASIS_CHANGED';return $out;}
		$out['state']='LOCAL_HISTORICAL_INPUT_BASIS_MATCH';$out['post_id']=$id;$out['field']=$key;$out['ability']=$ability;$out['mutation_id']=$mutation;
		$out['historical_state_sha256']=$pre['recorded_before_sha256'];$out['current_state_sha256']=$basis['native_state_sha256'];
		$out['native_target_fingerprint']=$basis['native_target_fingerprint'];$out['current_value_sha256']=$basis['native_value_sha256'];$out['field_review_sha256']=$field['review_sha256'];$out['input_basis_sha256']=$basis['review_sha256'];
		$out['audit_review_sha256']=$audit['review_sha256'];$out['roles_sha256']=$roles[0]['roles_sha256'];
		foreach(['receipt_sequence','audit_head_sequence','later_audit_event_count','later_audit_review_required','suffix_review'] as $k)$out[$k]=$audit[$k];
		$out['conflict_review']=self::summarize_scalar_conflict_candidates($audit['suffix_review']);
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Join fresh historical evidence with the original sealed ownership reader. */
	public static function review_scalar_managed_history(array $prior,string $key,MAD4B_SCP_Adapter_Base $adapter,string $ability,string $mutation,string $targetType,string $targetId,array $target,array $snapshot,array $binding):array {
		$out=['contract'=>'mad4b.scalar-managed-history-review.v1','state'=>'MANAGED_HISTORY_UNAVAILABLE','authorizing'=>false,'execution_ready'=>false,
			'desired_value_verified'=>false,'later_mutation_conflicts_excluded'=>false,'repair_input_generated'=>false];
		if(!current_user_can('manage_options'))return $out;
		require_once __DIR__.'/class-mad4b-scp-ownership-reconciliation.php';
		$history=static fn()=>self::review_scalar_journal_input_basis($prior,$key,$adapter,$ability,$mutation,$targetType,$targetId,$target);
		$h=$history();if($h['state']!=='LOCAL_HISTORICAL_INPUT_BASIS_MATCH'){$out['state']=$h['state'];return $out;}
		$compare=static fn()=>MAD4B_SCP_Ownership_Reconciliation::review_native_scalar_history($snapshot,$binding,$h['post_id'],$key,$h['native_target_fingerprint'],$h['historical_state_sha256'],$h['current_state_sha256']);
		$c=$compare();if($c['state']!=='THREE_STATE_RELATION_OBSERVED'){$out['state']=$c['state'];return $out;}
		if($h!==$history()||$c!==$compare()){$out['state']='MANAGED_HISTORY_CHANGED';return $out;}
		$out['state']='LOCAL_MANAGED_HISTORY_COMPARED';$out['comparison']=$c;$out['historical_review_sha256']=$h['review_sha256'];$out['conflict_review']=$h['conflict_review'];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Project review priorities from the original observations, not execution permission. */
	private static function summarize_scalar_conflict_candidates(array $suffix):array {
		$out=['contract'=>'mad4b.scalar-conflict-candidate-review.v1','state'=>'CONFLICT_EVIDENCE_INCOMPLETE',
			'authorizing'=>false,'execution_ready'=>false,'conflicts_excluded'=>false,'historical_effect_verified'=>false,
			'recommendation'=>'PRESERVE_CURRENT_STATE_PENDING_REVIEW','review_priorities'=>[]];
		if(($suffix['complete']??false)!==true)return $out;
		$counts=$suffix['declared_target_counts'];$hints=$suffix['counts'];$links=$suffix['dependency_reviews'];
		$priorities=[];
		if($counts['exact_declared_target']>0)$priorities[]='EXACT_DECLARED_TARGET_REVIEW';
		if($hints['same_mutation_reference']>0)$priorities[]='ORIGINAL_MUTATION_REFERENCE_REVIEW';
		if($counts['same_declared_resource']>0)$priorities[]='SAME_RESOURCE_REVIEW';
		$shared=0;$context=0;$unavailable=0;
		foreach($links as $link){
			$r=$link['current_overlap'];
			if($r['state']!=='CURRENT_DEPENDENCY_OVERLAP_OBSERVED'){++$unavailable;continue;}
			if($r['shared_field_reference_query_count']>0||$r['shared_configured_cached_query_count']>0)++$shared;
			elseif($r['shared_consumer_count']>0)++$context;
		}
		if($shared)$priorities[]='SHARED_FIELD_QUERY_REVIEW';
		if($context)$priorities[]='SHARED_CONSUMER_CONTEXT_REVIEW';
		if($counts['unresolved']||$unavailable)$priorities[]='UNRESOLVED_EVENT_SCOPE_REVIEW';
		$out['state']=$priorities?'CONFLICT_CANDIDATES_REQUIRE_REVIEW':'NO_PRIORITY_CANDIDATE_OBSERVED';
		$out['review_priorities']=$priorities;$out['unresolved_event_count']=$counts['unresolved'];
		$out['shared_query_event_count']=$shared;$out['shared_context_event_count']=$context;$out['dependency_review_unavailable_count']=$unavailable;
		$out['suffix_sha256']=$suffix['suffix_sha256'];$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

    /** Local journal review only. A checkpoint is not independent proof of
     * delivery or permission to resume, and a missing intent is not a receipt. */
    public static function review_native_effect_checkpoint(string $mutation):array {
        $out=['contract'=>'mad4b.native-effect-checkpoint-review.v1','state'=>'CHECKPOINT_UNQUALIFIED',
            'authorizing'=>false,'execution_ready'=>false,'mutation_performed'=>false,'blind_retry_allowed'=>false,
            'restore_available'=>false,'hook_replay_qualified'=>false];
        if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9-]{36}$/D',$mutation)||
            !class_exists('MAD4B_SCP_Reversible_Adapter_Mutations')||!class_exists('MAD4B_SCP_Mutation_Manager'))return $out;
        $g='MAD4B_SCP_Database_Transaction_Guard';
        if(!is_callable([$g,'assert_no_external_transaction'])||$g::assert_no_external_transaction()!==true)return $out;
        $row=MAD4B_SCP_Mutation_Manager::get($mutation);
        if(!is_array($row)||($row['mutation_id']??null)!==$mutation||($row['ability_name']??null)!=='jetengine/update-post-meta'||
            ($row['target_type']??null)!=='jetengine-post-meta'||!in_array($row['status']??null,['executing','verification_failed'],true)||
            ($row['after_sha256']??null)!==''||!in_array($row['verification_code']??null,MAD4B_SCP_Reversible_Adapter_Mutations::native_effect_checkpoints(),true))return $out;
        $raw=$row['rollback_payload']??null;
        if(!is_string($raw)||strlen($raw)>262144||hash('sha256',$raw)!==($row['rollback_payload_sha256']??null))return $out;
        $payload=json_decode($raw,true);$p=$payload['storage_preimage']??null;$target=$payload['target']??null;$before=$payload['state']??null;
        if(($payload['contract']??null)!=='mad4b.rollback.adapter.v1'||($payload['ability']??null)!==$row['ability_name']||
            !is_array($target)||count($target)!==2||!is_int($id=$target['post_id']??null)||$id<1||!is_string($field=$target['field']??null)||
            $row['target_id']!==$id.':'.$field||!current_user_can('read_post',$id)||!is_array($before)||count($before)!==2||
            ($before['exists']??null)!==true||!is_string($before['value']??null)||!is_array($p)||($p['contract']??null)!=='mad4b.scalar-storage-preimage.v1'||
            ($p['ability']??null)!==$row['ability_name']||($p['storage']??null)!=='jetengine_custom_post_meta'||($p['post_id']??null)!==$id||($p['field']??null)!==$field||
            ($p['authorizing']??null)!==false||($p['snapshot_certified']??null)!==false||
            hash('sha256',wp_json_encode($before,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))!==$row['before_sha256']||($p['native_state_sha256']??null)!==$row['before_sha256'])return $out;
        $digest=$p['evidence_sha256']??null;unset($p['evidence_sha256']);
        if(!is_string($digest)||hash('sha256',serialize($p))!==$digest)return $out;
        $lifecycle='MAD4B_Cache_Lifecycle_V1';$key='object:jet_engine_custom_tables:'.$id;
        $cache=['state'=>'LEDGER_UNAVAILABLE','delivery_confirmed'=>false,'provider_receipt_verified'=>false];
        if(is_callable([$lifecycle,'read_route_ledger'])){
            $ledger=$lifecycle::read_route_ledger();
            if(is_array($ledger)){
                $intent=$ledger[$key]??null;
                if(!array_key_exists($key,$ledger))$cache['state']='INTENT_ABSENT_UNPROVEN';
                elseif(!is_array($intent))$cache['state']='INTENT_UNQUALIFIED';
                elseif(($intent['journal_binding']??null)===null)$cache['state']='INTENT_UNBOUND';
                elseif(($intent['journal_binding']['mutation_id']??null)!==$mutation)$cache['state']='OTHER_MUTATION_INTENT';
                elseif(($intent['journal_binding']??null)!==['mutation_id'=>$mutation,'rollback_payload_sha256'=>$row['rollback_payload_sha256'],'preimage_sha256'=>$digest]||
                    ($intent['state']??null)!=='OBJECT_INVALIDATION_PENDING'||($intent['post_id']??null)!==$id||($intent['field']??null)!==$field||
                    ($intent['resource_identity_sha256']??null)!==($p['resource_identity_sha256']??null)||
                    ($intent['storage_row_identity_sha256']??null)!==($p['storage_row_identity_sha256']??null)||
                    !is_string($intent['revision']??null)||!preg_match('/^[a-f0-9]{24}$/D',$intent['revision']))$cache['state']='INTENT_BINDING_MISMATCH';
                else $cache=array_replace($cache,['state'=>'EXACT_PENDING_INTENT_OBSERVED','intent_sha256'=>hash('sha256',serialize($intent))]);
                $observationKey='object-delivery:'.$mutation;$observation=$ledger[$observationKey]??null;
                $cache['local_delivery_observation']='ABSENT';
                if(array_key_exists($observationKey,$ledger)){
                    $cache['local_delivery_observation']='UNQUALIFIED';
                    if(is_array($observation)){
                        $material=$observation;$sha=$material['observation_sha256']??null;unset($material['observation_sha256']);
                        if(is_string($sha)&&hash('sha256',serialize($material))===$sha&&
                            ($material['contract']??null)==='mad4b.local-object-delivery-observation.v1'&&($material['state']??null)==='OBJECT_ABSENCE_OBSERVED'&&
                            ($material['journal_binding']??null)===['mutation_id'=>$mutation,'rollback_payload_sha256'=>$row['rollback_payload_sha256'],'preimage_sha256'=>$digest]&&
                            ($material['post_id']??null)===$id&&($material['field']??null)===$field&&
                            ($material['resource_identity_sha256']??null)===($p['resource_identity_sha256']??null)&&($material['storage_row_identity_sha256']??null)===($p['storage_row_identity_sha256']??null)&&
                            ($material['provider_receipt_verified']??null)===false&&in_array($material['observation_scope']??null,['native_backend_absence','request_local_absence','provider_delete_api_acknowledged','mixed_cache_owner_observations'],true)&&
                            is_string($material['intent_revision']??null)&&preg_match('/^[a-f0-9]{24}$/D',$material['intent_revision'])&&
                            is_string($material['intent_sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$material['intent_sha256'])&&
                            is_string($material['cache_key_sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$material['cache_key_sha256'])){
                            $cache['local_delivery_observation']=$cache['state']==='EXACT_PENDING_INTENT_OBSERVED'?'CONFLICT_PENDING_AND_OBSERVED':'LOCAL_ABSENCE_OBSERVED';
                            $cache['observation_sha256']=$sha;
                            $cache['observation_scope']=$material['observation_scope'];
                        }
                    }
                }
                $repeat=$lifecycle::read_route_ledger();
                if(!is_array($repeat)||array_key_exists($key,$repeat)!==array_key_exists($key,$ledger)||($repeat[$key]??null)!==$intent||
                    array_key_exists($observationKey,$repeat)!==array_key_exists($observationKey,$ledger)||($repeat[$observationKey]??null)!==$observation)return $out;
            }
        }
        if(MAD4B_SCP_Mutation_Manager::get($mutation)!==$row||$g::assert_no_external_transaction()!==true)return $out;
        $stage=$row['verification_code'];
        $actions=['native_source_persisted'=>'review_cache_delivery','native_cache_confirmed'=>'review_not_entered_hooks',
            'native_hooks_entered'=>'review_possible_partial_hook_effects','native_hooks_returned'=>'review_readback_and_effects',
            'native_hooks_not_required'=>'review_readback'];
        return array_replace($out,['state'=>'LOCAL_CHECKPOINT_OBSERVED','mutation_id'=>$mutation,'journal_status'=>$row['status'],
            'checkpoint'=>$stage,'error_code'=>$row['error_code'],'review_next'=>$actions[$stage],
            'cache_intent'=>$cache,
            'journal_row_sha256'=>hash('sha256',serialize($row)),'reconciliation_required'=>true,'provider_receipt_verified'=>false]);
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
