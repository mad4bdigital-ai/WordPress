<?php
/** Observe registered JetEngine option storage and exact key presence, never values. */
function mad4b_option_storage_keys($slug,$mode,$prefix,$fields): ?array {
    if(!is_string($slug)||!preg_match('/^[A-Za-z0-9_-]{1,120}$/D',$slug)
        ||!in_array($mode,['default','separate'],true)||!is_bool($prefix)||!is_array($fields))return null;
    if($mode==='default')return ['group'=>$slug,'fields'=>[],'excluded'=>0];
    $keys=[];$excluded=0;
    foreach($fields as $field){
        if(!is_array($field)||($field['object_type']??'field')!=='field')continue;
        $name=$field['name']??null;
        if(!is_string($name)||!preg_match('/^[A-Za-z0-9_-]{1,120}$/D',$name)){$excluded++;continue;}
        if(preg_match('/password|credential|secret|token|api.?key|license|private.?key/i',$name)){$excluded++;continue;}
        $key=$prefix?$slug.'_'.$name:$name;
        if(strlen($key)>191||isset($keys[$name]))return null;
        $keys[$name]=$key;
    }
    ksort($keys,SORT_STRING);
    return ['group'=>null,'fields'=>$keys,'excluded'=>$excluded];
}
// END OPTION STORAGE HELPERS
global $wpdb;
$root=realpath(WP_PLUGIN_DIR.'/jet-engine');
$pins=['jet-engine.php'=>'7769cbca83a16cb502ff708f228a96de944128b47278a4aaa831891b3a8ad6c0',
'includes/components/options-pages/manager.php'=>'21c4dfc20260ec62b7668b4cc1488578590ec3ec6aea7f7a17ef2ff4967202c6',
'includes/components/options-pages/options-page.php'=>'e93e957783843e0a25666388c16db5018d172d0fe08c4b2f5394a96d85a05ce0'];
$ok=is_string($root);
foreach($pins as $f=>$sha){if(!$ok||!is_file($root.'/'.$f)||is_link($root.'/'.$f)||hash_file('sha256',$root.'/'.$f)!==$sha){$ok=false;break;}}
$pages=[];$unresolved=0;$state='REVIEWED_RUNTIME_UNAVAILABLE';
if($ok&&class_exists('Jet_Engine',false)){
    $engine=(new ReflectionProperty('Jet_Engine','instance'))->getValue();
    $manager=is_object($engine)?(get_object_vars($engine)['options_pages']??null):null;
    $registered=is_object($manager)&&get_class($manager)==='Jet_Engine_Options_Pages'?(get_object_vars($manager)['registered_pages']??null):null;
    if(is_array($registered)&&count($registered)<=500){
        $state='REGISTERED_PAGES_OBSERVED';
        $claimed=[];$work=[];
        foreach($registered as $slug=>$page){
            if(!is_object($page)||get_class($page)!=='Jet_Engine_Options_Page_Factory'){$unresolved++;continue;}
            $props=get_object_vars($page);$args=$props['page']??null;
            if(!is_array($args)||($props['slug']??null)!==$slug){$unresolved++;continue;}
            $mode=$props['storage_type']??null;$prefix=!empty($args['option_prefix']);
            $fields=$props['meta_box']??null;
            if(!is_array($fields)){$unresolved++;continue;}
            $keys=mad4b_option_storage_keys($slug,$mode,$prefix,$fields);
            if($keys===null){$unresolved++;continue;}
            $work[$slug]=['storage_type'=>$mode,'option_prefix'=>$prefix,'keys'=>$keys];
            foreach(array_merge($keys['group']===null?[]:[$keys['group']],array_values($keys['fields'])) as $key)$claimed[$key]=1+($claimed[$key]??0);
        }
        $presence=[];
        if(count($claimed)>10000)WP_CLI::error('option key inventory exceeded');
        foreach(array_chunk(array_keys($claimed),200) as $chunk){
            $sql="SELECT option_name FROM {$wpdb->options} WHERE BINARY option_name IN (".implode(',',array_fill(0,count($chunk),'%s')).")";
            $names=$wpdb->get_col($wpdb->prepare($sql,$chunk));
            if(!is_array($names)||$wpdb->last_error!=='')WP_CLI::error('option key inventory failed');
            foreach($names as $name)$presence[$name]=true;
        }
        foreach($work as $slug=>$row){
            $keys=$row['keys'];$group=$keys['group'];$out=[];
            foreach($keys['fields'] as $field=>$key)$out[$field]=['present'=>isset($presence[$key]),'ambiguous_key'=>$claimed[$key]!==1];
            $pages[$slug]=['storage_type'=>$row['storage_type'],'option_prefix'=>$row['option_prefix'],
                'group_present'=>$group===null?null:isset($presence[$group]),
                'group_key_ambiguous'=>$group===null?null:$claimed[$group]!==1,
                'fields'=>(object)$out,'excluded_field_count'=>$keys['excluded']];
        }
    }
}
echo wp_json_encode(['contract'=>'mad4b.database.option-storage-observation.v1','site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),
'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
'state'=>$state,'pages'=>(object)$pages,'unresolved_pages'=>$unresolved,'values_read'=>false,'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]);
