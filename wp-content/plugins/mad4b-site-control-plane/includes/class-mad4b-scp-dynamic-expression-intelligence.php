<?php
if(!defined('ABSPATH'))exit;
/** Observes saved expression grammar and registries. Never calls render, macro callbacks or condition checks. */
final class MAD4B_SCP_Dynamic_Expression_Intelligence {
    /** Classify saved storage configuration only; do not inspect option values. */
    private static function option_storage_mode($args):string {
        if(is_string($args))$args=@unserialize($args,['allowed_classes'=>false]);
        if(!is_array($args))return 'unresolved';
        $mode=$args['storage_type']??null;
        if($mode==='default')return 'options_default';
        if($mode!=='separate'||!is_bool($args['option_prefix']??null))return 'unresolved';
        return $args['option_prefix']?'options_separate_prefixed':'options_separate_unprefixed';
    }
    /** Read definition identities, not option values or rendered output. */
    private static function option_page_definitions():array {
        if(!function_exists('jet_engine'))return [];
        try{
            $data=jet_engine()->options_pages->data??null;
            if(!is_object($data)||!is_callable([$data,'get_raw']))return [];
            $rows=$data->get_raw();
            if(!is_array($rows))return [];
            $ids=[];$slugCounts=[];$idCounts=[];$fields=[];$storage=[];
            foreach($rows as $row){
                $slug=$row['slug']??null;$id=$row['id']??null;
                if(!is_string($slug)||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$slug)
                    ||(!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)
                    ||(string)(int)$id!==(string)$id)continue;
                $id=(string)$id;$ids[$slug]=$id;
                $slugCounts[$slug]=($slugCounts[$slug]??0)+1;$idCounts[$id]=($idCounts[$id]??0)+1;
                $raw=$row['meta_fields']??null;
                if(is_string($raw))$raw=@unserialize($raw,['allowed_classes'=>false]);
                $seen=[];$types=[];
                if(is_array($raw))foreach($raw as $field){
                    if(!is_array($field))continue;
                    $name=$field['name']??null;$type=$field['type']??null;
                    if(!is_string($name)||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$name))continue;
                    $seen[$name]=($seen[$name]??0)+1;
                    if(($field['object_type']??null)!=='field'||!is_string($type)||!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$type))continue;
                    $types[$name]=$type;
                }
                foreach($types as $name=>$type)if($seen[$name]!==1)unset($types[$name]);
                ksort($types,SORT_STRING);$fields[$id]=$types;$storage[$id]=self::option_storage_mode($row['args']??null);

            }
            foreach($ids as $slug=>$id)if($slugCounts[$slug]!==1||$idCounts[$id]!==1)unset($ids[$slug]);
            ksort($ids,SORT_STRING);$fields=array_intersect_key($fields,array_fill_keys(array_values($ids),true));ksort($fields,SORT_STRING);$storage=array_intersect_key($storage,$fields);ksort($storage,SORT_STRING);return ['ids'=>$ids,'fields'=>$fields,'storage'=>$storage];
        }catch(Throwable $e){return [];}
    }
    private static function option_shortcode_reference(string $tag,string $literal,array $registry):?array {
        $callback=$GLOBALS['shortcode_tags'][$tag]??null;
        $method=$tag==='jet_engine'?'base_shortcode':'data_shortcode';
        if(!is_array($callback)||count($callback)!==2||!is_object($callback[0]??null)
            ||!is_a($callback[0],'Jet_Engine_Shortcodes')||($callback[1]??null)!==$method)return null;
        if(!preg_match('/^\['.preg_quote($tag,'/').'\s+([^\]\r\n]+)\]$/D',$literal,$m))return null;
        $raw=trim($m[1]);$attrs=[];
        while($raw!==''){
            if(!preg_match('/^([a-z_]+)\s*=\s*(?:"([A-Za-z0-9_:-]+)"|\'([A-Za-z0-9_:-]+)\'|([A-Za-z0-9_:-]+))(?=\s|$)/D',$raw,$part))return null;
            if(isset($attrs[$part[1]]))return null;
            $attrs[$part[1]]=($part[2]??'')!==''?$part[2]:(($part[3]??'')!==''?$part[3]:($part[4]??''));
            $raw=ltrim(substr($raw,strlen($part[0])));
        }
        if($tag==='jet_engine'){
            if(($attrs['component']??null)!=='option'||array_diff(array_keys($attrs),['component','page','field','sanitize']))return null;
            $parts=[$attrs['page']??'',$attrs['field']??''];
        }else{
            if(($attrs['dynamic_field_source']??null)!=='options_page'||array_diff(array_keys($attrs),['dynamic_field_source','dynamic_field_option','sanitize']))return null;
            $parts=explode('::',$attrs['dynamic_field_option']??'');
        }
        if(count($parts)!==2||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$parts[0])||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$parts[1]))return null;
        return self::option_field_reference(implode('::',$parts),$registry);
    }
    /** Page identity is retained even if the exact field is not qualified. */
    private static function option_field_reference($selector,array $registry):?array {
        if(!is_string($selector))return null;
        $parts=explode('::',$selector);
        if(count($parts)!==2||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$parts[0])||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$parts[1]))return null;
        $id=$registry['option_page_ids'][$parts[0]]??null;
        if(!is_string($id)||!preg_match('/^[1-9][0-9]*$/D',$id))return null;
        $type=$registry['option_page_fields'][$id][$parts[1]]??null;
        return ['id'=>$id,'field_name'=>$parts[1],'field_type'=>is_string($type)?$type:null,
            'field_state'=>is_string($type)?'definition_matched':'unresolved',
            'storage_mode_candidate'=>is_string($type)?($registry['option_page_storage'][$id]??'unresolved'):'unresolved',
            'storage_verified'=>false];
    }
    private static function record_option_reference(array &$out,?array $ref,array $path):void {
        if($ref===null){++$out['unresolved_reference_count'];return;}
        $id=$ref['id'];unset($ref['id']);
        self::reference($out,'options_page',$id,$path);
        $i=count($out['references'])-1;
        $out['references'][$i]+=$ref;
        if($ref['field_state']!=='definition_matched')++$out['unresolved_reference_count'];
    }
	public static function registry(){
		$tags=array();$macros=array();$conditions=array();$macro_args=array();
		$shortcodes=is_array($GLOBALS['shortcode_tags']??null)?array_keys($GLOBALS['shortcode_tags']):array();sort($shortcodes,SORT_STRING);
		if(class_exists('Elementor\\Plugin',false)&&isset(\Elementor\Plugin::$instance->dynamic_tags))$tags=array_keys(\Elementor\Plugin::$instance->dynamic_tags->get_tags());
		if(function_exists('jet_engine')&&isset(jet_engine()->listings->macros)){
			$raw=jet_engine()->listings->macros->get_all();$macros=array_keys($raw);
			foreach($raw as $name=>$desc)if(is_array($desc)&&is_array($desc['args']??null))$macro_args[$name]=array_keys($desc['args']);
		}
		if(class_exists('Jet_Engine\\Modules\\Dynamic_Visibility\\Module',false))$conditions=array_keys(\Jet_Engine\Modules\Dynamic_Visibility\Module::instance()->conditions->get_conditions_for_options());
		sort($tags);sort($macros);sort($conditions);
        $optionDefinitions=self::option_page_definitions();
		return array('tags'=>$tags,'macros'=>$macros,'conditions'=>$conditions,'macro_args'=>$macro_args,'shortcodes'=>$shortcodes,'option_page_ids'=>$optionDefinitions['ids']??[],'option_page_fields'=>$optionDefinitions['fields']??[],'option_page_storage'=>$optionDefinitions['storage']??[]);
	}
	private static function reference(array &$out,$family,$id,$path){
		if((is_int($id)||is_string($id))&&preg_match('/^[1-9][0-9]*$/D',(string)$id))$out['references'][]=array('family'=>$family,'local_id'=>(string)$id,'path'=>$path,'state'=>'literal_reference_candidate');
		else $out['unresolved_reference_count']++;
	}
    /** Observe only the native saved query visibility grammar.
     * No shortcode callback, condition checker or query is invoked. */
    private static function condition_shortcode_reference(string $literal,array $registry):?string {
        $callback=$GLOBALS['shortcode_tags']['jet_engine_condition']??null;
        if(!is_array($callback)||count($callback)!==2||!is_object($callback[0]??null)
            ||!is_a($callback[0],'Jet_Engine\Modules\Dynamic_Visibility\Shortcode')
            ||($callback[1]??null)!=='do_shortcode')return null;
        if(!preg_match('/^\[jet_engine_condition\s+([^\]\r\n]+)\]$/D',$literal,$m))return null;
        $raw=trim($m[1]);$attrs=[];
        while($raw!==''){
            if(!preg_match('/^(jedv_condition|query_id|jedv_type)\s*=\s*(?:"([A-Za-z0-9_-]+)"|\'([A-Za-z0-9_-]+)\'|([A-Za-z0-9_-]+))(?=\s|$)/D',$raw,$part))return null;
            if(isset($attrs[$part[1]]))return null;
            $attrs[$part[1]]=($part[2]??'')!==''?$part[2]:(($part[3]??'')!==''?$part[3]:($part[4]??''));
            $raw=ltrim(substr($raw,strlen($part[0])));
        }
        $name=$attrs['jedv_condition']??null;$id=$attrs['query_id']??'';
        if(!in_array($name,['query-has-items','query-has-not-items'],true)||!in_array($name,$registry['conditions']??[],true)
            ||!in_array($attrs['jedv_type']??'show',['show','hide'],true)
            ||!preg_match('/^[1-9][0-9]*$/D',$id)||(string)(int)$id!==$id)return null;
        return $id;
    }
	public static function scan($value,array $registry,$manager=null){
		$out=array('percent_placeholders'=>0,'tags'=>array(),'macros'=>array(),'conditions'=>array(),'shortcodes'=>array(),'references'=>array(),'unresolved_reference_count'=>0,'opaque_count'=>0);
		$record=static function($kind,$name)use(&$out,$registry){
			$state=in_array($name,$registry[$kind]??array(),true)?'registered':'unregistered';
			$key=$state.':'.$name;$out[$kind][$key]=($out[$kind][$key]??0)+1;
			return 'registered'===$state;
		};
		$walk=static function($v,$path,$depth=0)use(&$walk,&$out,$record,$manager,$registry){
			if($depth>80){++$out['opaque_count'];return;}
			if(is_array($v)){
				if(is_string($v['jedv_condition']??null)&&''!==$v['jedv_condition']){
					$name=$v['jedv_condition'];
					if($record('conditions',$name)&&in_array($name,array('query-has-items','query-has-not-items'),true))self::reference($out,'query',$v['query_id']??null,array_merge($path,array('query_id')));
					else ++$out['opaque_count'];
				}
				foreach($v as $k=>$item)$walk($item,array_merge($path,array($k)),$depth+1);
				return;
			}
			if(!is_string($v)||''===$v)return;
			if(strlen($v)>262144){++$out['opaque_count'];return;}
			if(str_contains($v,'[elementor-tag')){
                // Split only the native saved tag grammar, never execute the
                // surrounding markup or a shortcode callback. Keep standalone
                // paths stable and give composite occurrences distinct paths.
                if(!preg_match('/^\[elementor-tag id="[A-Za-z0-9_-]+" name="[A-Za-z0-9_-]+" settings="[^"]*"\]$/D',$v)){
                    $pattern='/(?<!\[)\[elementor-tag id="[A-Za-z0-9_-]+" name="[A-Za-z0-9_-]+" settings="[^"]*"\](?!\])/D';
                    $count=preg_match_all($pattern,$v,$matches,PREG_OFFSET_CAPTURE);
                    if(!$count){++$out['opaque_count'];return;}
                    $rest='';$cursor=0;
                    foreach($matches[0] as $index=>$match){
                        [$literal,$offset]=$match;
                        $rest.=substr($v,$cursor,$offset-$cursor).' ';
                        $cursor=$offset+strlen($literal);
                        $walk($literal,array_merge($path,['tag_occurrence',$index]),$depth+1);
                    }
                    $rest.=substr($v,$cursor);
                    $walk($rest,array_merge($path,['expression_remainder']),$depth+1);
                    return;
                }
				if(!preg_match('/^\[elementor-tag id="[A-Za-z0-9_-]+" name="[A-Za-z0-9_-]+" settings="[^"]*"\]$/D',$v)||!is_object($manager)||!is_callable(array($manager,'tag_text_to_tag_data'))){++$out['opaque_count'];return;}
				try {$t=$manager->tag_text_to_tag_data($v);} catch(Throwable $e){++$out['opaque_count'];return;}
				if(!is_array($t)||!is_string($t['name']??null)||!is_array($t['settings']??null)){++$out['opaque_count'];return;}
				if($record('tags',$t['name'])&&in_array($t['name'],array('jet-query-count','jet-query-calculations'),true))self::reference($out,'query',$t['settings']['query_id']??null,array_merge($path,array('tag_settings','query_id')));
				elseif($t['name']==='jet-options-page'&&in_array($t['name'],$registry['tags']??[],true)){
                    self::record_option_reference($out,self::option_field_reference($t['settings']['option_field']??null,$registry),array_merge($path,['tag_settings','option_field']));
                    ++$out['opaque_count'];
                }elseif($t['name']!=='jet-macros'||!in_array($t['name'],$registry['tags']??array(),true))++$out['opaque_count'];
				if('jet-macros'===$t['name']&&is_string($t['settings']['macros']??null)){
					$name=$t['settings']['macros'];
					if($record('macros',$name)){
						$first=$registry['macro_args'][$name][0]??null;
						$family=in_array($name,array('query_count','query_results','query_calculations'),true)&&'query_id'===$first?'query':(in_array($name,array('rel_get_items','rel_get_items_count','rel_get_item_meta'),true)&&'rel_id'===$first?'relation':null);
						if($family)self::reference($out,$family,$t['settings'][$first]??null,array_merge($path,array('tag_settings',$first)));
						else ++$out['opaque_count'];
					}else ++$out['opaque_count'];
				}
				$walk($t['settings'],array_merge($path,array('tag_settings')),$depth+1);return;
			}
            // Inspect shortcode syntax without executing callbacks. Until the
            // provider exposes a typed parameter contract, retain it as opaque.
            if (str_contains($v,'[')) {
                preg_match_all('/(?<!\[)\[([A-Za-z][A-Za-z0-9_-]*)(?=[\s\/\]])[^\]\r\n]*\]/u',$v,$shortcode_matches,PREG_SET_ORDER);
                foreach($shortcode_matches as $index=>$match) {
                    if($match[1]==='elementor-tag') continue;
                    $registered=$record('shortcodes',$match[1]);
                    if($registered&&$match[1]==='jet_engine_condition'){
                        $id=self::condition_shortcode_reference($match[0],$registry);
                        if($id!==null)self::reference($out,'query',$id,array_merge($path,['shortcode_occurrence',$index,'query_id']));
                    }
                    if($registered&&in_array($match[1],['jet_engine','jet_engine_data'],true)){
                        $ref=self::option_shortcode_reference($match[1],$match[0],$registry);
                        self::record_option_reference($out,$ref,array_merge($path,['shortcode_occurrence',$index,'option_page']));
                    }
                    ++$out['opaque_count'];
                }
            }
			if(str_contains($v,'%')){
				preg_match_all('/%([a-z_-]+)(?:\|[^%]*)?%(?:\{[^}]*\})?/u',$v,$matches,PREG_SET_ORDER);
				foreach($matches as $m){
					if(!in_array($m[1],$registry['macros']??array(),true)){++$out['percent_placeholders'];if(str_contains($m[0],'|')||str_contains($m[0],'{'))++$out['opaque_count'];continue;}
					$record('macros',$m[1]);
					$first=$registry['macro_args'][$m[1]][0]??null;
					$family=in_array($m[1],array('query_count','query_results','query_calculations'),true)&&'query_id'===$first?'query':(in_array($m[1],array('rel_get_items','rel_get_items_count','rel_get_item_meta'),true)&&'rel_id'===$first?'relation':null);
					if($family&&preg_match('/^%[a-z_-]+\|([1-9][0-9]*)(?:\||%)/D',$m[0],$arg))self::reference($out,$family,$arg[1],$path);
					elseif(str_contains($m[0],'|')||str_contains($m[0],'{'))++$out['opaque_count'];
				}
			}
		};
		$walk($value,array());
		return $out;
	}
	public static function census(){
		if(!current_user_can('manage_options'))return new WP_Error('expression_access_denied','Administrator required.');
		if(!function_exists('jet_engine')||!class_exists('Jet_Engine\\Query_Builder\\Manager',false))return new WP_Error('expression_provider_unavailable','Native provider required.');
		$reg=self::registry();$manager=class_exists('Elementor\\Plugin',false)?\Elementor\Plugin::$instance->dynamic_tags:null;
		$summary=array();$merge=static function($family,$r)use(&$summary){
			if(!isset($summary[$family]))$summary[$family]=array('resources'=>0,'percent_placeholders'=>0,'tags'=>array(),'macros'=>array(),'conditions'=>array(),'shortcodes'=>array(),'references'=>0,'unresolved_reference_count'=>0,'opaque_count'=>0);
			$s=&$summary[$family];$s['resources']++;$s['percent_placeholders']+=$r['percent_placeholders'];
			foreach(array('tags','macros','conditions','shortcodes') as $kind)foreach($r[$kind] as $k=>$n)$s[$kind][$k]=($s[$kind][$k]??0)+$n;
			$s['references']+=count($r['references']);$s['unresolved_reference_count']+=$r['unresolved_reference_count'];$s['opaque_count']+=$r['opaque_count'];
		};
		foreach(\Jet_Engine\Query_Builder\Manager::instance()->data->get_raw() as $row){
			$a=maybe_unserialize($row['args']);$t=$a['query_type']??'';
			$merge('query',self::scan($a['__dynamic_'.$t]??array(),$reg,$manager));
		}
		$j=jet_engine();$types=array('listing'=>$j->listings->post_type->slug(),'elementor_template'=>'elementor_library');
		foreach($types as $family=>$type){
			$ids=get_posts(array('post_type'=>$type,'post_status'=>array('publish','draft','pending','private','future'),'posts_per_page'=>-1,'fields'=>'ids','suppress_filters'=>true));
			foreach($ids as $id){
				if(!current_user_can('read_post',$id))continue;
				$raw=get_post_meta($id,'_elementor_data',true);$tree=is_string($raw)?json_decode($raw,true):null;
				if(!is_array($tree))$tree=array();
				$merge($family,self::scan($tree,$reg,$manager));
			}
		}
		return array('contract'=>'mad4b.dynamic-expression-observation.v1','registry_counts'=>array_map('count',$reg),'registry_sha256'=>hash('sha256',serialize($reg)),'families'=>$summary,'complete_expression_coverage'=>false,'evaluation_performed'=>false,'authorizing'=>false);
	}
}
