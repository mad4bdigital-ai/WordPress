<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-resource-semantic-identity.php';

/** Recursive candidate evidence for selected native references. No execution or identity attestation. */
final class MAD4B_SCP_Resource_Dependency_Identity {
	private static function hash_value($v) { return hash('sha256',serialize($v)); }
	private static function decode($v) { return is_string($v)&&is_serialized($v)?unserialize($v,array('allowed_classes'=>false)):$v; }
	private static function fields(array $fields,$prefix,array &$refs) {
		foreach($fields as $i=>$f){
			if(!is_array($f))continue;
			$p=array_merge($prefix,array($i));
			$source=$f['options_source']??null;
			if('query'===$source)$refs[]=array('family'=>'query','id'=>$f['query_id']??null,'path'=>array_merge($p,array('query_id')));
			if('glossary'===$source||!empty($f['options_from_glossary']))$refs[]=array('family'=>'glossary','id'=>$f['glossary_id']??null,'path'=>array_merge($p,array('glossary_id')));
			if(is_array($f['repeater-fields']??null))self::fields($f['repeater-fields'],array_merge($p,array('repeater-fields')),$refs);
		}
	}
	public static function project(array $families) {
		$rows=array();$memo=array();$active=array();
		foreach($families as $family=>$items){
			if(!in_array($family,array('query','glossary','relation','meta_box'),true)||!is_array($items))return new WP_Error('dependency_identity_family_invalid','Unsupported native family.');
			foreach($items as $r){
				if(!is_array($r)||!is_scalar($r['id']??null)||(string)$r['id']==='')return new WP_Error('dependency_identity_row_invalid','Native row identity required.');
				$key=$family.':'.$r['id'];if(isset($rows[$key]))return new WP_Error('dependency_identity_duplicate','Duplicate native identity.');
				$rows[$key]=array('family'=>$family,'row'=>$r);
			}
		}
		$visit=static function($key)use(&$visit,&$memo,&$active,$rows){
			if(isset($memo[$key]))return $memo[$key];
			if(isset($active[$key]))return array('state'=>'cycle','candidate_key'=>null);
			if(!isset($rows[$key]))return array('state'=>'missing','candidate_key'=>null);
			$active[$key]=true;
			$family=$rows[$key]['family'];$row=$rows[$key]['row'];$original=self::hash_value($row);
			$out=array('family'=>$family,'local_id'=>(string)$row['id'],'definition_sha256'=>$original,'candidate_key'=>null,'state'=>'unresolved','references'=>array(),'opaque_dynamic_configuration'=>false,'reference_mapping_eligible'=>false);
			try{
				$a=self::decode($row['args']??array());$f=self::decode($row['meta_fields']??array());
				if(!is_array($a)||!is_array($f))throw new RuntimeException('encoding');
				$refs=array();
				if('query'===$family){
					$t=$a['query_type']??'';
					$dynamic=$a['__dynamic_'.$t]??array();
					$out['opaque_dynamic_configuration']=!empty($dynamic);
					if('merged-query'===$t&&is_array($a[$t]['queries']??null)){
						foreach($a[$t]['queries'] as $i=>$member){
							if(!is_array($member)||!empty($dynamic['queries'])){ $out['opaque_dynamic_configuration']=true;continue; }
							$refs[]=array('family'=>'query','id'=>$member['query_id']??null,'path'=>array('args',$t,'queries',$i,'query_id'));
						}
					}
				}
				if('relation'===$family&&!empty($a['parent_rel']))$refs[]=array('family'=>'relation','id'=>$a['parent_rel'],'path'=>array('args','parent_rel'));
				if(in_array($family,array('relation','meta_box'),true)){
					self::fields($f,array('meta_fields'),$refs);
					if('relation'===$family&&is_array($a['meta_fields']??null))self::fields($a['meta_fields'],array('args','meta_fields'),$refs);
				}
				$bindings=array();$blocked=false;
				foreach($refs as $ref){
					$id=$ref['id'];$dep=is_string($id)||is_int($id)?$visit($ref['family'].':'.$id):array('state'=>'invalid','candidate_key'=>null);
					$state=$dep['candidate_key']!==null?'dependency_candidate':$dep['state'];
					$out['references'][]=array('family'=>$ref['family'],'path'=>$ref['path'],'state'=>$state,'target_local_key'=>is_string($id)||is_int($id)?$ref['family'].':'.$id:null);
					if(null===$dep['candidate_key']){$blocked=true;continue;}
					$bindings[]=array('family'=>$ref['family'],'path'=>$ref['path'],'candidate_key'=>$dep['candidate_key']);
					if('query'===$family&&$ref['path'][0]==='args'&&$ref['path'][1]==='merged-query'){
						$a['merged-query']['queries'][$ref['path'][3]]['query_id']='mad4b-dependency:'.$dep['candidate_key'];
					}
				}
				// V2 structural projection deliberately retains unknown controls; only typed member references above are replaced.
				$row['args']=$a;
				$base=MAD4B_SCP_Resource_Semantic_Identity::project($family,$row);
				if(!$blocked&&null!==$base['candidate_key']){
					$out['candidate_key']=self::hash_value(array('mad4b.dependency-identity.v3',$base['candidate_key'],$bindings));
					$out['state']='structural_dependency_candidate';
				}elseif($blocked)$out['state']='dependency_unresolved';
			}catch(Throwable $e){$out['state']='unresolved';$out['candidate_key']=null;}
			unset($active[$key]);return $memo[$key]=$out;
		};
		ksort($rows,SORT_STRING);foreach(array_keys($rows) as $key)$visit($key);
		ksort($memo,SORT_STRING);$counts=array();
		foreach($memo as $r)if(null!==$r['candidate_key'])$counts[$r['family']][$r['candidate_key']]=($counts[$r['family']][$r['candidate_key']]??0)+1;
		foreach($memo as &$r)if(null!==$r['candidate_key'])$r['state']=$counts[$r['family']][$r['candidate_key']]>1?'ambiguous':'unique_dependency_candidate';unset($r);
		$review=array();
		foreach($memo as $key=>$r)if($r['state']!=='unique_dependency_candidate')$review[$key]=true;
		do {
			$changed=false;
			foreach($memo as $key=>$r)if(!isset($review[$key]))foreach($r['references'] as $e)if(isset($review[$e['target_local_key']??''])){
				$review[$key]=true;$changed=true;break;
			}
		}while($changed);
		foreach($memo as $key=>&$r){
			$r['dependency_review_required']=isset($review[$key]);
			foreach($r['references'] as &$e)if($e['state']==='dependency_candidate'&&isset($review[$e['target_local_key']??'']))$e['state']='dependency_candidate_review';
			unset($e);
		}unset($r);
		return $memo;
	}
	/** Compare independent complete projections; matches are candidates, not verified mappings. */
	public static function match_candidates(array $source, array $target) {
		$index = array();
		foreach ($target as $row) {
			if (!empty($row['candidate_key'])) $index[$row['family']][$row['candidate_key']][] = $row;
		}
		$results = array();
		foreach ($source as $key=>$row) {
			$matches = $index[$row['family']][$row['candidate_key'] ?? ''] ?? array();
			$state = 'source_unresolved'; $candidate = null;
			if (($row['state'] ?? '') === 'ambiguous' || count($matches)>1) $state = 'ambiguous';
			elseif (self::usable_candidate($row)) {
				if (!$matches) $state = 'no_matching_candidate';
				elseif (!self::usable_candidate($matches[0])) $state = 'target_review_required';
				else { $state = 'unique_semantic_candidate'; $candidate = $matches[0]['local_id']; }
			}
			$results[$key] = array('family'=>$row['family'],'source_local_id'=>$row['local_id'],'target_candidate_id'=>$candidate,'state'=>$state,'candidate_count'=>count($matches),'cross_site_identity_verified'=>false,'write_qualified'=>false);
		}
		return $results;
	}
	private static function usable_candidate(array $row) {
		return ($row['state'] ?? '') === 'unique_dependency_candidate' && !empty($row['candidate_key']) && ($row['dependency_review_required'] ?? true) === false && ($row['opaque_dynamic_configuration'] ?? true) === false;
	}
    /** One native capture for all supported families; never treat an unavailable provider as an empty inventory. */
    public static function collect_native_projection() {
        if(!current_user_can('manage_options')) return new WP_Error('dependency_identity_denied','Administrator required.');
        if(!function_exists('jet_engine')||!class_exists('Jet_Engine\\Query_Builder\\Manager',false)) return new WP_Error('dependency_identity_unavailable','Native providers required.');
        try {
            $j=jet_engine();
            $providers=array('query'=>\Jet_Engine\Query_Builder\Manager::instance()->data ?? null,
                'glossary'=>$j->glossaries->data ?? null,'relation'=>$j->relations->data ?? null,'meta_box'=>$j->meta_boxes->data ?? null);
            $all=array();
            foreach($providers as $family=>$provider) {
                if(!is_object($provider)||!is_callable(array($provider,'get_raw'))) return new WP_Error('dependency_identity_provider_missing','Native resource provider unavailable: '.$family);
                $raw=$provider->get_raw();
                if(!is_array($raw)) return new WP_Error('dependency_identity_provider_invalid','Native resource inventory invalid: '.$family);
                $all[$family]=array_values($raw);
            }
            return self::project($all);
        } catch(Throwable $e) {
            return new WP_Error('dependency_identity_capture_failed','Unable to capture native resource inventory.');
        }
    }
    public static function inventory(array $input) {
        $rows=self::collect_native_projection();if(is_wp_error($rows))return $rows;
		$family=$input['family']??null;
		if(!in_array($family,array('query','glossary','relation','meta_box'),true))return new WP_Error('dependency_identity_family_invalid','Exact family required.');
		$profile=class_exists('MAD4B_SCP_Site_Profile')?array('site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),'profile_digest'=>MAD4B_SCP_Site_Profile::profile_digest(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment()):null;
		$sha=self::hash_value(array($profile,$rows));
		$offset=$input['offset']??0;$limit=$input['limit']??100;
		if(!is_int($offset)||$offset<0||!is_int($limit)||$limit<1||$limit>200||($offset>0&&!isset($input['snapshot_sha256'])))return new WP_Error('dependency_identity_page_invalid','Snapshot required for pagination.');
		if(isset($input['snapshot_sha256'])&&$input['snapshot_sha256']!==$sha)return new WP_Error('dependency_identity_stale','Refresh dependency snapshot.');
		$rows=array_values(array_filter($rows,static fn($r)=>$r['family']===$family));
		$items=array_slice($rows,$offset,$limit);$refs=array();foreach($rows as $r)foreach($r['references'] as $e)$refs[$e['state']]=($refs[$e['state']]??0)+1;
		return array('contract'=>'mad4b.resource-dependency-identity.v3','family'=>$family,'profile'=>$profile,'total'=>count($rows),'states'=>array_count_values(array_column($rows,'state')),'reference_states'=>$refs,'opaque_dynamic_count'=>count(array_filter($rows,static fn($r)=>$r['opaque_dynamic_configuration'])),'snapshot_sha256'=>$sha,'items'=>$items,'next_offset'=>$offset+count($items)<count($rows)?$offset+count($items):null,'complete_dependency_coverage'=>false,'cross_site_identity_verified'=>false,'authorizing'=>false);
	}
}
