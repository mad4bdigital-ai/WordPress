<?php
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/class-mad4b-scp-resource-dependencies.php';

/** Read-only diagnosis and plan binding. No inference of replacement identity from a reused ID. */
final class MAD4B_SCP_Resource_Reference_Review {
	public static function visibility_activity(array $tree,array $path) {
		$index=array_search('jedv_conditions',$path,true);
		if(false===$index||0===$index||'settings'!==$path[$index-1])return 'not_proven';
		$v=$tree;
		foreach(array_slice($path,0,$index) as $key){
			if(!is_array($v)||!array_key_exists($key,$v))return 'not_proven';
			$v=$v[$key];
		}
		if(!is_array($v)||!array_key_exists('jedv_enabled',$v)||!empty($v['__dynamic__']['jedv_enabled']))return 'not_proven';
		$flag=$v['jedv_enabled'];
		if(!is_scalar($flag))return 'not_proven';
		$bool=filter_var($flag,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
		return null===$bool?'not_proven':($bool?'visibility_explicitly_enabled':'visibility_explicitly_disabled');
	}
	private static function target(array $e,array $known_ids) {
		$f=$e['target_family'];$id=$e['reference'];
		if('ambiguous'===$e['state'])return array('state'=>'ambiguous_inventory_identity');
		if('slug'===$e['selector']){
			return array('state'=>'post_type'===$f?'post_type_not_registered':('taxonomy'===$f?'taxonomy_not_registered':'slug_outside_inventory'));
		}
		if(in_array($f,array('listing','component','elementor_template','smart_filter'),true)){
			$p=get_post((int)$id);
			if(!$p)return array('state'=>'post_not_found');
			if(!current_user_can('read_post',$p->ID))return array('state'=>'post_outside_read_scope');
			$expected=array('listing'=>jet_engine()->listings->post_type->slug(),'component'=>jet_engine()->listings->post_type->slug(),'elementor_template'=>'elementor_library','smart_filter'=>function_exists('jet_smart_filters')?jet_smart_filters()->post_type->slug():'')[$f];
			if($p->post_type!==$expected)return array('state'=>'post_type_mismatch','actual_post_type'=>$p->post_type,'actual_post_status'=>$p->post_status);
			if(in_array($f,array('listing','component'),true)&&((get_post_meta($p->ID,'_entry_type',true)?:'listing')!==$f))return array('state'=>'entry_type_mismatch','actual_post_status'=>$p->post_status);
			return array('state'=>'post_outside_inventory','actual_post_status'=>$p->post_status);
		}
		$other=array_values(array_diff($known_ids[$id]??array(),array($f)));
		return array('state'=>'native_definition_not_in_family_inventory','other_native_families'=>$other);
	}
	public static function inspect(array $input=array()){
		if(!current_user_can('manage_options'))return new WP_Error('reference_review_denied','Administrator required.');
		$offset=$input['offset']??0;$limit=$input['limit']??50;
		if(!is_int($offset)||$offset<0||!is_int($limit)||$limit<1||$limit>200||($offset>0&&!isset($input['review_sha256'])))return new WP_Error('reference_review_page_invalid','Review snapshot required.');
		foreach(array('review_sha256','snapshot_sha256') as $field){
			if(isset($input[$field])&&(!is_string($input[$field])||!preg_match('/^[a-f0-9]{64}$/D',$input[$field])))return new WP_Error('reference_review_page_invalid','Exact review or graph snapshot required.');
		}
		$args=array('include_diagnostics'=>true);
		if(isset($input['snapshot_sha256']))$args['snapshot_sha256']=$input['snapshot_sha256'];
		$graph=MAD4B_SCP_Resource_Dependencies::inspect($args);
		if(is_wp_error($graph))return $graph;
		$known_ids=array();
		foreach(array('query','relation','glossary','post_type','taxonomy','options_page','content_type','data_store') as $family){
			$off=0;$sha=null;
			do{
				$page=MAD4B_SCP_Resource_Registry::inventory(array('family'=>$family,'offset'=>$off,'limit'=>200,'snapshot_sha256'=>$sha));
				if(is_wp_error($page))return $page;
				$sha=$page['snapshot_sha256'];$off=$page['next_offset'];
				foreach($page['items'] as $r)$known_ids[$r['id']][]=$family;
			}while(null!==$off);
		}
		$trees=array();$rows=array();$target_counts=array();$activity_counts=array();
		foreach($graph['unresolved_references'] as $edge){
			$activity='not_proven';$owner_status=null;
			[$family,$id]=explode(':',$edge['from'],2);
			if(in_array($family,array('listing','component','elementor_template','smart_filter'),true)){
				$p=get_post((int)$id);
				if(!$p||!current_user_can('read_post',$p->ID))return new WP_Error('reference_owner_changed','Refresh owner observation.');
				$owner_status=$p->post_status;
				if(!isset($trees[$id])){
					$raw=get_post_meta($p->ID,'_elementor_data',true);
					$trees[$id]=is_string($raw)?json_decode($raw,true):array();
				}
				if(is_array($trees[$id])&&preg_match('/^elementor_data:(.*)#[0-9]+$/D',$edge['path'],$m)){
					$path=json_decode($m[1],true);
					if(is_array($path))$activity=self::visibility_activity($trees[$id],$path);
				}
			}
			$target=self::target($edge,$known_ids);
			$row=array('edge'=>$edge,'target_evidence'=>$target,'owner_status'=>$owner_status,'configuration_activity'=>$activity,'runtime_activity_verified'=>false,'action'=>'review_identity_and_provider_contract','replacement'=>null,'write_qualified'=>false);
			if('visibility_explicitly_disabled'===$activity)$row['action']='preserve_inactive_configuration_review';
			$rows[]=$row;
			$target_counts[$target['state']]=($target_counts[$target['state']]??0)+1;
			$activity_counts[$activity]=($activity_counts[$activity]??0)+1;
		}
		// Reobserve graph to reject changed owner/target state during review.
		$confirm=MAD4B_SCP_Resource_Dependencies::inspect(array('snapshot_sha256'=>$graph['snapshot_sha256']));
		if(is_wp_error($confirm))return $confirm;
		$sha=hash('sha256',serialize(array($graph['snapshot_sha256'],$rows)));
		if(isset($input['review_sha256'])&&$sha!==$input['review_sha256'])return new WP_Error('reference_review_stale','Refresh reference review.');
		$items=array_slice($rows,$offset,$limit);
		return array('contract'=>'mad4b.resource-reference-review.v1','graph_snapshot_sha256'=>$graph['snapshot_sha256'],'review_sha256'=>$sha,'total'=>count($rows),'target_states'=>$target_counts,'activity_states'=>$activity_counts,'items'=>$items,'next_offset'=>$offset+count($items)<count($rows)?$offset+count($items):null,'automatic_repair_qualified'=>false,'authorizing'=>false);
	}
}
