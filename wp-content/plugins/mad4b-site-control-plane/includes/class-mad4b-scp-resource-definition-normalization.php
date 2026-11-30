<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-resource-semantic-comparison.php';

/** Conservative native definition comparison. No writes, no claims of behavioral equivalence. */
final class MAD4B_SCP_Resource_Definition_Normalization {
	private static function digest($v) { return hash('sha256',serialize($v)); }
	private static function decode($v) {
		if (is_string($v) && is_serialized($v)) return unserialize($v,array('allowed_classes'=>false));
		return $v;
	}
	private static function normalize($v) {
		if (!is_array($v)) {
			if (!is_scalar($v) && null!==$v) throw new RuntimeException('unsupported_native_value');
			return $v;
		}
		// Preserve list order and mixed/numeric key order; canonicalize string-key records only.
		if ($v && count(array_filter(array_keys($v),'is_string'))===count($v)) ksort($v,SORT_STRING);
		foreach($v as &$item) $item=self::normalize($item);
		unset($item);return $v;
	}
	private static function reference($family,$selector,$value,$side,array $lookup,array &$notes,array $path) {
		if (!is_string($value) && !is_int($value)) { $notes[]=array('path'=>$path,'state'=>'invalid_reference_shape'); return $value; }
		$id=(string)$value;
		if (''===$id || '0'===$id) return $value;
		$matches=$lookup[$family][$selector][$id]??array();
		$key=count($matches)===1?$matches[0]:null;
		$notes[]=array('path'=>$path,'state'=>null===$key?'unresolved_reference':'candidate_reference');
		// Domain-separated typed marker, retaining unresolved side to avoid false equality.
		return array('__mad4b_reference_projection'=>array('family'=>$family,'candidate_key'=>$key,'unresolved_side'=>null===$key?$side:null,'unresolved_value'=>null===$key?$value:null));
	}
	private static function fields(array $fields,$side,array $lookup,array &$notes,array $path) {
		foreach($fields as $i=>&$f) {
			if (!is_array($f)) continue;
			$p=array_merge($path,array($i));
			$source=$f['options_source']??null;
			if ('query'===$source && array_key_exists('query_id',$f)) $f['query_id']=self::reference('query','id',$f['query_id'],$side,$lookup,$notes,array_merge($p,array('query_id')));
			if (('glossary'===$source || !empty($f['options_from_glossary'])) && array_key_exists('glossary_id',$f)) $f['glossary_id']=self::reference('glossary','id',$f['glossary_id'],$side,$lookup,$notes,array_merge($p,array('glossary_id')));
			if (('taxonomy'===$source || 'taxonomy'===($f['type']??null)) && array_key_exists('taxonomy',$f)) $f['taxonomy']=self::reference('taxonomy','slug',$f['taxonomy'],$side,$lookup,$notes,array_merge($p,array('taxonomy')));
			if (is_array($f['repeater-fields']??null)) $f['repeater-fields']=self::fields($f['repeater-fields'],$side,$lookup,$notes,array_merge($p,array('repeater-fields')));
		}
		unset($f);return $fields;
	}
	private static function check_native($v) {
		if (is_array($v)) {
			if (array_key_exists('__mad4b_reference_projection',$v)) throw new RuntimeException('reserved_projection_key');
			foreach($v as $item) self::check_native($item);
		} elseif(!is_scalar($v)&&null!==$v) throw new RuntimeException('unsupported_native_value');
	}
	private static function project($family,array $row,$side,array $lookup,array &$notes) {
		unset($row['id']); // exact owner pair is checked before projection
		foreach(array('args','labels','meta_fields') as $key) if(array_key_exists($key,$row)) $row[$key]=self::decode($row[$key]);
		self::check_native($row);
		if(in_array($family,array('post_type','taxonomy','meta_box','options_page','content_type'),true) && is_array($row['meta_fields']??null)) $row['meta_fields']=self::fields($row['meta_fields'],$side,$lookup,$notes,array('meta_fields'));
		if('relation'===$family && is_array($row['args']['meta_fields']??null)) $row['args']['meta_fields']=self::fields($row['args']['meta_fields'],$side,$lookup,$notes,array('args','meta_fields'));
		// Query/relationship args are preserved, not guessed from numeric-looking keys.
		return self::normalize($row);
	}
	private static function differences($a,$b,array $path,array &$out) {
		if($a===$b)return;
		if(is_array($a)&&is_array($b)&&!isset($a['__mad4b_reference_projection'])&&!isset($b['__mad4b_reference_projection'])){
			if (array_keys($a)!==array_keys($b) && !array_diff_key($a,$b) && !array_diff_key($b,$a)) $out[]=array('path'=>$path,'state'=>'key_order_differs');
			foreach(array_keys($a+$b) as $k){
				$p=array_merge($path,array($k));
				if(!array_key_exists($k,$a))$out[]=array('path'=>$p,'state'=>'target_only_preserve');
				elseif(!array_key_exists($k,$b))$out[]=array('path'=>$p,'state'=>'source_only_review');
				else self::differences($a[$k],$b[$k],$p,$out);
			}
		}else $out[]=array('path'=>$path,'state'=>'value_differs');
	}
	public static function compare(array $source,array $target,array $source_row,array $target_row,array $dependency_snapshots=array()) {
		$root=MAD4B_SCP_Resource_Semantic_Comparison::compare($source,$target);
		if(is_wp_error($root))return $root;
		$family=$root['family'];
		if(!in_array($family,array('post_type','taxonomy','options_page','content_type','data_store'),true))return new WP_Error('normalization_family_unqualified','Native table definition projection required.');
		$sid=(string)($source_row['id']??'');$tid=(string)($target_row['id']??'');
		if(($root['candidate_pairs'][$family.':'.$sid]??null)!==$family.':'.$tid)return new WP_Error('normalization_owner_unresolved','Exact unique owner candidate required.');
		foreach(array(array($source,$source_row,$sid),array($target,$target_row,$tid)) as [$snapshot,$row,$id]){
			$match=array_values(array_filter($snapshot['items'],static fn($r)=>$r['local_id']===$id));
			if(count($match)!==1||($match[0]['definition_sha256']??null)!==self::digest($row))return new WP_Error('normalization_preimage_mismatch','Exact native preimage required.');
		}
		$lookup=array('source'=>array(),'target'=>array());$seen=array();
		foreach(array_merge(array(array($source,$target)),$dependency_snapshots) as $pair){
			if(!is_array($pair)||count($pair)!==2)return new WP_Error('normalization_dependency_invalid','Snapshot pair required.');
			[$a,$b]=$pair;$c=MAD4B_SCP_Resource_Semantic_Comparison::compare($a,$b);
			if(is_wp_error($c))return $c;
			$f=$c['family'];
			if(isset($seen[$f])||$c['source_profile']!==$root['source_profile']||$c['target_profile']!==$root['target_profile'])return new WP_Error('normalization_scope_mismatch','One family per exact scope required.');
			$seen[$f]=true;
			foreach(array('source'=>$a,'target'=>$b) as $side=>$snap)foreach($snap['items'] as $r){
				$local=$f.':'.$r['local_id'];
				if('source'===$side?!isset($c['candidate_pairs'][$local]):!in_array($local,$c['candidate_pairs'],true))continue;
				$lookup[$side][$f]['id'][$r['local_id']][]=$r['candidate_key'];
				if('native_slug_candidate'===$r['basis'])$lookup[$side][$f]['slug'][$r['identity_parts'][0]][]=$r['candidate_key'];
			}
		}
		try{
			$sn=array();$tn=array();
			$x=self::project($family,$source_row,'source',$lookup['source'],$sn);
			$y=self::project($family,$target_row,'target',$lookup['target'],$tn);
			$diff=array();self::differences($x,$y,array(),$diff);
			$notes=array_merge($sn,$tn);$states=array_count_values(array_column($notes,'state'));
			return array('contract'=>'mad4b.resource-definition-normalization.v1','family'=>$family,'source_id'=>$sid,'target_id'=>$tid,'source_projection_sha256'=>self::digest($x),'target_projection_sha256'=>self::digest($y),'projection_equal'=>$x===$y,'difference_paths'=>$diff,'reference_states'=>$states,'source_reference_evidence'=>$sn,'target_reference_evidence'=>$tn,'coverage'=>'selected_native_field_references_and_lossless_other_values','semantic_equivalence_verified'=>false,'attestation_verified'=>false,'write_qualified'=>false,'authorizing'=>false);
		}catch(Throwable $e){return new WP_Error('normalization_projection_failed','Native projection could not be compared.');}
	}
}
