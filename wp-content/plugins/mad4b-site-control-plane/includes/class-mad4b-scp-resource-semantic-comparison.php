<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Advisory comparison of complete portable-identity observations. No provider dispatch. */
final class MAD4B_SCP_Resource_Semantic_Comparison {
	private static function index( array $snapshot ) {
		$rows = $snapshot['items'] ?? null;
		$profile = $snapshot['profile'] ?? null;
		$family = $snapshot['family'] ?? null;
		if ( ($snapshot['contract'] ?? null) !== 'mad4b.resource-portable-identity.v1' || ! is_array($rows) || ! array_is_list($rows) || count($rows) !== ($snapshot['total'] ?? null) || null !== ($snapshot['next_offset'] ?? null) || ! is_string($family) || ! is_array($profile) || true !== ($profile['enrolled'] ?? null) ) return new WP_Error('comparison_observation_incomplete','Complete enrolled observation required.');
		foreach(array('site_uuid','origin','environment','profile_digest') as $k) if(!is_string($profile[$k]??null)||''===$profile[$k]) return new WP_Error('comparison_profile_incomplete','Exact site profile required.');
		$native = $snapshot['native_snapshot_sha256'] ?? null;
		$sha = $snapshot['snapshot_sha256'] ?? null;
		if(!is_string($native)||!preg_match('/^[a-f0-9]{64}$/D',$native)||!is_string($sha)||!hash_equals(hash('sha256',serialize(array($profile,$native,$rows))),$sha)) return new WP_Error('comparison_snapshot_mismatch','Observation fingerprint mismatch.');
		$ids=array();$keys=array();$missing=array();
		foreach($rows as $r){
			if(!is_array($r)||($r['family']??null)!==$family||!is_string($r['local_id']??null)||''===$r['local_id']||isset($ids[$r['local_id']])||false!==($r['portable_identity_verified']??null)) return new WP_Error('comparison_identity_invalid','Invalid or duplicate local identity.');
			$ids[$r['local_id']]=$r;
			$key=$r['candidate_key']??null;$basis=$r['basis']??null;$parts=$r['identity_parts']??null;
			if(null===$key){$missing[]=$r['local_id'];continue;}
			if(!is_array($parts)||!array_is_list($parts)||!$parts||!is_string($basis)||!in_array($basis,array('native_slug_candidate','localized_post_slug_candidate','label_only_candidate'),true)||!is_string($key)||!hash_equals(hash('sha256',serialize(array($family,$basis,$parts))),$key))return new WP_Error('comparison_candidate_invalid','Candidate projection mismatch.');
			$keys[$key][]=$r;
		}
		return array('ids'=>$ids,'keys'=>$keys,'missing'=>$missing);
	}
	public static function compare( array $source, array $target ) {
		$a=self::index($source);if(is_wp_error($a))return $a;
		$b=self::index($target);if(is_wp_error($b))return $b;
		if($source['family']!==$target['family']||$source['profile']['site_uuid']===$target['profile']['site_uuid']||$source['profile']['origin']===$target['profile']['origin'])return new WP_Error('comparison_scope_invalid','Distinct site identities and same family required.');
		$keys=array_unique(array_merge(array_keys($a['keys']),array_keys($b['keys'])));sort($keys,SORT_STRING);
		$rows=array();$pairs=array();
		foreach($keys as $k){
			$x=$a['keys'][$k]??array();$y=$b['keys'][$k]??array();
			$state=count($x)>1||count($y)>1?'ambiguous':(!$x?'target_only_preserve':(!$y?'source_only_review':($x[0]['basis']==='label_only_candidate'?'label_match_review':'unique_identity_candidate')));
			$r=array('candidate_key'=>$k,'state'=>$state,'source_ids'=>array_column($x,'local_id'),'target_ids'=>array_column($y,'local_id'),'semantic_equivalence_verified'=>false,'mutation_eligible'=>false);
			if(count($x)===1&&count($y)===1){
				$r['raw_definition_hash_equal']=null!==$x[0]['definition_sha256']&&$x[0]['definition_sha256']===$y[0]['definition_sha256'];
				if('unique_identity_candidate'===$state)$pairs[$source['family'].':'.$x[0]['local_id']]=$target['family'].':'.$y[0]['local_id'];
			}
			$rows[]=$r;
		}
		return array('contract'=>'mad4b.resource-semantic-comparison.v1','source_profile'=>$source['profile'],'target_profile'=>$target['profile'],'source_snapshot_sha256'=>$source['snapshot_sha256'],'target_snapshot_sha256'=>$target['snapshot_sha256'],'family'=>$source['family'],'counts'=>array_count_values(array_column($rows,'state')),'source_unresolved'=>$a['missing'],'target_unresolved'=>$b['missing'],'rows'=>$rows,'candidate_pairs'=>$pairs,'source_target_attestation_verified'=>false,'semantic_equivalence_verified'=>false,'authorizing'=>false);
	}
	/** Only translate observed graph references to candidate pairs; never rewrite provider payloads. */
	public static function reference_preview( array $edges, array $comparisons ) {
		$map=array();$reverse=array();$scope=null;
		foreach($comparisons as $c){
			if(($c['contract']??null)!=='mad4b.resource-semantic-comparison.v1'||false!==($c['authorizing']??null)||!is_array($c['candidate_pairs']??null))return new WP_Error('reference_comparison_invalid','Comparison observation required.');
			$pair=array($c['source_profile']??null,$c['target_profile']??null);
			if(null!==$scope&&$scope!==$pair)return new WP_Error('reference_scope_mismatch','Mixed site scopes.');
			$scope=$pair;
			foreach($c['candidate_pairs'] as $a=>$b){
				if(!is_string($a)||!is_string($b)||isset($map[$a])||isset($reverse[$b]))return new WP_Error('reference_mapping_conflict','Mapping must be one to one.');
				$map[$a]=$b;$reverse[$b]=$a;
			}
		}
		$rows=array();foreach($edges as $e){
			$a=$e['from']??null;$b=$e['to']??null;
			$state=is_string($a)&&is_string($b)&&isset($map[$a],$map[$b])?'candidate_rebind_review':'unresolved_rebind';
			$rows[]=array('source_from'=>$a,'source_to'=>$b,'target_from'=>is_string($a)?($map[$a]??null):null,'target_to'=>is_string($b)?($map[$b]??null):null,'path'=>$e['path']??null,'state'=>$state,'write_qualified'=>false);
		}
		return array('contract'=>'mad4b.resource-reference-preview.v1','counts'=>array_count_values(array_column($rows,'state')),'references'=>$rows,'authorizing'=>false,'execution_ready'=>false);
	}
}
