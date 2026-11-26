<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-resource-registry.php';

/** Additional structural identity evidence, never a grant or an automatic local-ID mapping. */
final class MAD4B_SCP_Resource_Semantic_Identity {
	private static function digest($v) { return hash('sha256',serialize($v)); }
	private static function decode($v) {
		if(is_string($v)&&is_serialized($v))$v=unserialize($v,array('allowed_classes'=>false));
		return $v;
	}
	private static function canonical($v) {
		if(is_array($v)){
			if($v&&count(array_filter(array_keys($v),'is_string'))===count($v))ksort($v,SORT_STRING);
			foreach($v as &$x)$x=self::canonical($x);unset($x);
		}elseif(!is_scalar($v)&&null!==$v)throw new RuntimeException('unsupported_value');
		return $v;
	}
	private static function field_shape(array $fields) {
		$out=array();$names=array();
		foreach($fields as $f){
			if(!is_array($f))throw new RuntimeException('invalid_field');
			$role=$f['object_type']??'field';
			if('field'!==$role)continue;
			$name=$f['name']??null;$type=$f['type']??null;
			if(!is_string($name)||''===$name||!is_string($type)||''===$type||isset($names[$name]))throw new RuntimeException('ambiguous_field');
			$names[$name]=true;
			$out[]=array('name'=>$name,'type'=>$type,'children'=>is_array($f['repeater-fields']??null)?self::field_shape($f['repeater-fields']):array());
		}
		return $out;
	}
	public static function project($family,array $row) {
		$result=array('family'=>$family,'local_id'=>(string)($row['id']??''),'definition_sha256'=>self::digest($row),'candidate_key'=>null,'basis'=>'unresolved','portable_identity_verified'=>false,'reference_mapping_eligible'=>false);
		try {
			$a=self::decode($row['args']??array());$f=self::decode($row['meta_fields']??array());
			if(!is_array($a)||!is_array($f))return $result;
			$basis=null;$parts=null;
			switch($family){
				case 'query':
					$t=$a['query_type']??null;
					if(!is_string($t)||''===$t||!is_array($a[$t]??null))break;
					// Preserve the whole native query configuration except editor labels/preview presentation.
					// Local references, macros, endpoint options and unknown extensions remain unnormalized.
					foreach(array('name','description','show_preview','preview_page_title') as $k)unset($a[$k]);
					$basis='query_configuration_candidate';$parts=array($t,$a,$f);break;
				case 'glossary':
					if(($a['source']??null)!=='manual'||!$f)break;
					$values=array();$seen=array();
					foreach($f as $option){
						$v=$option['value']??null;
						if(!is_string($v)&&!is_int($v))break 2;
						$k=self::digest($v);if(isset($seen[$k]))break 2;
						$seen[$k]=true;$values[]=$v;
					}
					$basis='manual_glossary_value_sequence_candidate';$parts=$values;break;
				case 'relation':
					$p=$a['parent_object']??null;$c=$a['child_object']??null;$t=$a['type']??null;
					if(!is_string($p)||!is_string($c)||!is_string($t)||''===$p||''===$c||''===$t||!empty($a['is_legacy']))break;
					$basis='relation_endpoints_and_field_shape_candidate';$parts=array($p,$c,$t,self::field_shape($f));break;
				case 'meta_box':
					$t=$a['object_type']??null;
					if(!is_string($t)||''===$t)break;
					$shape=self::field_shape($f);if(!$shape)break;
					// Preserve selectors and conditions including any local identifiers.
					unset($a['name']);
					$basis='meta_box_scope_and_field_shape_candidate';$parts=array($a,$shape);break;
			}
			if(null!==$parts){
				$result['basis']=$basis;
				$result['candidate_key']=self::digest(array($family,$basis,self::canonical($parts)));
			}
		}catch(Throwable $e){$result['basis']='unresolved';$result['candidate_key']=null;}
		return $result;
	}
	public static function inventory(array $input) {
		if(!current_user_can('manage_options'))return new WP_Error('semantic_identity_denied','Administrator required.');
		$family=$input['family']??'';
		if(!function_exists('jet_engine')||!in_array($family,array('query','glossary','relation','meta_box'),true))return new WP_Error('semantic_identity_family_unavailable','Exact supported native family required.');
		$j=jet_engine();
		if('query'===$family&&!class_exists('Jet_Engine\\Query_Builder\\Manager',false))return new WP_Error('semantic_identity_provider_unavailable','Provider unavailable.');
		$d='query'===$family?\Jet_Engine\Query_Builder\Manager::instance()->data:($j->{array('glossary'=>'glossaries','relation'=>'relations','meta_box'=>'meta_boxes')[$family]}->data??null);
		if(!is_object($d))return new WP_Error('semantic_identity_provider_unavailable','Provider unavailable.');
		$raw=$d->get_raw();$rows=array();$seen=array();
		foreach($raw as $row){
			if(!is_array($row))return new WP_Error('semantic_identity_invalid','Native row invalid.');
			$r=self::project($family,$row);
			if(''===$r['local_id']||isset($seen[$r['local_id']]))return new WP_Error('semantic_identity_conflict','Duplicate native identity.');
			$seen[$r['local_id']]=true;$rows[]=$r;
		}
		usort($rows,static fn($a,$b)=>strcmp($a['local_id'],$b['local_id']));
		$counts=array_count_values(array_filter(array_column($rows,'candidate_key'),'is_string'));
		foreach($rows as &$r)$r['state']=null===$r['candidate_key']?'unresolved':($counts[$r['candidate_key']]>1?'ambiguous':'unique_structural_candidate');unset($r);
		$profile=class_exists('MAD4B_SCP_Site_Profile')?array('site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),'profile_digest'=>MAD4B_SCP_Site_Profile::profile_digest(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment()):null;
		$sha=self::digest(array($profile,$family,$rows));
		$offset=$input['offset']??0;$limit=$input['limit']??100;
		if(!is_int($offset)||$offset<0||!is_int($limit)||$limit<1||$limit>200||($offset>0&&!isset($input['snapshot_sha256'])))return new WP_Error('semantic_identity_page_invalid','Snapshot required for pagination.');
		if(isset($input['snapshot_sha256'])&&$input['snapshot_sha256']!==$sha)return new WP_Error('semantic_identity_stale','Refresh inventory.');
		$items=array_slice($rows,$offset,$limit);
		return array('contract'=>'mad4b.resource-semantic-identity.v2','family'=>$family,'profile'=>$profile,'total'=>count($rows),'states'=>array_count_values(array_column($rows,'state')),'snapshot_sha256'=>$sha,'items'=>$items,'next_offset'=>$offset+count($items)<count($rows)?$offset+count($items):null,'authorizing'=>false,'cross_site_identity_verified'=>false);
	}
}
