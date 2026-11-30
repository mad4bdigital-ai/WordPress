<?php
/** Read-only observations of the native query field option provider. */
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
$j=jet_engine();$m=\Jet_Engine\Query_Builder\Manager::instance();
$selected=array('tour-rates/related_day_of_week_term_id'=>'schudle-days-of-weak','tour-rates/related_origin_destination_term_id'=>'destinations','tours-and-activities/cruise_runs/origin'=>'destinations');
$fields=array();$all=array();
$walk=static function($items,$prefix)use(&$walk,&$fields,&$all,$selected){
    foreach($items as $f){
        if(!is_array($f))continue;
        $path=$prefix.($f['name']??'');
        if(($f['options_source']??null)==='query'){
            $all[$path]=(string)($f['query_id']??'');
            if(isset($selected[$path])){
                if(isset($fields[$path]))throw new RuntimeException('Duplicate field path');
                $fields[$path]=$f;
            }
        }
        if(is_array($f['repeater-fields']??null))$walk($f['repeater-fields'],$path.'/');
    }
};
$cpt=$j->cpt->data->get_raw();$qrows=$m->data->get_raw();
$before=hash('sha256',serialize(array($cpt,$qrows)));
foreach($cpt as $r)$walk((array)maybe_unserialize($r['meta_fields']),$r['slug'].'/');
if(count($fields)!==count($selected))throw new RuntimeException('Field contract missing');
foreach($fields as $path=>$f){
    $q=$m->get_query_by_id((int)$f['query_id']);
    if(!$q||$q->query_type!=='terms'||$q->cache_query||$q->query['taxonomy']!==array($selected[$path])||($f['query_value_field']??null)!=='term_id'||($f['query_label_field']??null)!=='name')throw new RuntimeException('Field provider contract changed');
    foreach($qrows as $r)if((string)$r['id']===(string)$q->id&& !empty(maybe_unserialize($r['args'])['api_endpoint']))throw new RuntimeException('API consumer excluded');
}
$data=$j->listings->data;$original_post=$GLOBALS['post']??null;$original_object=$data->get_current_object();$original_lang=apply_filters('wpml_current_language',null);
$stats=array();$no_context=array();$blocked_sql=0;$blocked_http=0;
$sql_guard=static function($sql)use(&$blocked_sql){if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){++$blocked_sql;throw new RuntimeException('Non-read SQL');}return $sql;};
$http_guard=static function()use(&$blocked_http){++$blocked_http;return new WP_Error('observation_http_disabled','HTTP disabled');};
$read_options=static function($f){
    $cb=apply_filters('jet-engine/meta-fields/field-options',array(),$f);
    if(!is_callable($cb))throw new RuntimeException('Native lazy options provider absent');
    $items=$cb();if(!is_array($items))throw new RuntimeException('Unexpected options');
    $ids=array();foreach($items as $id=>$option){
        if((string)$id==='')continue;
        if(!ctype_digit((string)$id)||!is_array($option)||!isset($option['label']))throw new RuntimeException('Unexpected option shape');
        $ids[]=(int)$id;
    }
    sort($ids);return array_values(array_unique($ids));
};
add_filter('query',$sql_guard,PHP_INT_MAX);add_filter('pre_http_request',$http_guard,PHP_INT_MAX);
try{
    // A fresh request with no explicit object, before any test context is assigned.
    $GLOBALS['post']=null;$data->reset_current_object();
    $context=$data->get_current_object();
    if(!$context)foreach($fields as $path=>$f)$no_context[$path]=count($read_options($f));
    foreach($fields as $path=>$f){
        $type=explode('/',$path,2)[0];$tax=$selected[$path];
        $ids=get_posts(array('post_type'=>$type,'post_status'=>'publish','numberposts'=>-1,'fields'=>'ids','suppress_filters'=>true));
        foreach($ids as $id){
            $p=get_post($id);if(!$p||!current_user_can('read_post',$id))throw new RuntimeException('Unreadable consumer');
            $lang=apply_filters('wpml_element_language_code',null,array('element_id'=>$id,'element_type'=>'post_'.$type));
            if(!$lang)throw new RuntimeException('Language missing');
            do_action('wpml_switch_language',$lang);
            $GLOBALS['post']=$p;$data->set_current_object($p);
            $target=$p;
            if($type==='tour-rates'){
                $parent=get_post_meta($id,'related_tour_id',true);
                $target=is_scalar($parent)&&ctype_digit((string)$parent)?get_post((int)$parent):null;
                if(!$target||$target->post_type!=='tours-and-activities'||!current_user_can('read_post',$target->ID))throw new RuntimeException('Related tour missing');
            }
            $expected=$target->post_status==='publish'?wp_get_object_terms($target->ID,$tax,array('fields'=>'ids')):array();
            if(is_wp_error($expected))throw new RuntimeException('Term reader error');
            $expected=array_values(array_unique(array_map('intval',$expected)));sort($expected);
            $actual=$read_options($f);
            $k=$path.':'.$lang;
            if(!isset($stats[$k]))$stats[$k]=array('cases'=>0,'exact'=>0,'expected_empty'=>0,'unexpected_nonempty'=>0,'unexpected_empty'=>0);
            $stats[$k]['cases']++;
            $stats[$k]['exact']+=(int)($actual===$expected);
            $stats[$k]['expected_empty']+=(int)!$expected;
            $stats[$k]['unexpected_nonempty']+=(int)(!$expected&&!!$actual);
            $stats[$k]['unexpected_empty']+=(int)(!!$expected&&!$actual);
        }
    }
}finally{
    if($original_lang)do_action('wpml_switch_language',$original_lang);
    $GLOBALS['post']=$original_post;
    if(is_object($original_object))$data->set_current_object($original_object);else $data->reset_current_object();
    remove_filter('query',$sql_guard,PHP_INT_MAX);remove_filter('pre_http_request',$http_guard,PHP_INT_MAX);
}
if($before!==hash('sha256',serialize(array($j->cpt->data->get_raw(),$m->data->get_raw()))))throw new RuntimeException('Definition drift');
echo 'FIELD_OPTIONS='.wp_json_encode(array('cpt_query_field_count'=>count($all),'distinct_query_count'=>count(array_unique(array_values($all))),'selected_fields'=>array_keys($fields),'no_explicit_object_options'=>$no_context,'no_object_context_observed'=>!$context,'stats'=>$stats,'blocked_sql'=>$blocked_sql,'blocked_http'=>$blocked_http,'definitions_unchanged'=>true,'admin_browser_verified'=>false,'repeater_row_verified'=>false,'authorizing'=>false)).PHP_EOL;
