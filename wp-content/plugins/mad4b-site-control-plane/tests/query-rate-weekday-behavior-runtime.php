<?php
/** Read-only native query and visibility comparison for rate weekday listings. */
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
$m=\Jet_Engine\Query_Builder\Manager::instance();
$d=jet_engine()->listings->data;
$rows=array();
foreach($m->data->get_raw() as $r)if(in_array((int)$r['id'],array(320,323),true))$rows[(int)$r['id']]=$r;
if(count($rows)!==2)throw new RuntimeException('Native query missing');
foreach($rows as $id=>$r){
    $a=maybe_unserialize($r['args']);
    if(($a['cache_query']??null)!==false||!empty($a['api_endpoint'])||($a['query_type']??null)!==($id===320?'posts':'terms'))throw new RuntimeException('Unexpected query contract');
}
$before=hash('sha256',serialize($rows));
$candidate_mode=defined('MAD4B_QUERY_CONTEXT_CANDIDATE_TEST')&&MAD4B_QUERY_CONTEXT_CANDIDATE_TEST;
$candidate_hook=null;$candidate_hits=0;
if($candidate_mode){
    if(!class_exists('MAD4B_SCP_Native_Query_Context_Candidate',false))throw new RuntimeException('Candidate implementation required');
    $contracts=array();
    $q=$m->get_query_by_id(323);$contracts['323']=array('sha256'=>MAD4B_SCP_Native_Query_Context_Candidate::fingerprint($q),'argument'=>'object_ids','taxonomy'=>'schudle-days-of-weak','strategy'=>'object_terms_include');

    $candidate_hook=static function($q)use($contracts,&$candidate_hits){
        if(MAD4B_SCP_Native_Query_Context_Candidate::apply($q,$contracts))$candidate_hits++;
    };
    add_action('jet-engine/query-builder/query/after-query-setup',$candidate_hook,PHP_INT_MAX);
}

$posts=get_posts(array('post_type'=>'tour-rates','post_status'=>array('publish','draft'),'numberposts'=>-1,'fields'=>'ids','suppress_filters'=>true,'orderby'=>'ID','order'=>'ASC'));
$checker=new \Jet_Engine\Modules\Dynamic_Visibility\Condition_Checker();
$visibility=array('jedv_enabled'=>'yes','jedv_type'=>'show','jedv_relation'=>'AND','jedv_conditions'=>array(array('jedv_condition'=>'query-has-items','query_id'=>'323')));
$original_lang=apply_filters('wpml_current_language',null);
$original_post=$GLOBALS['post']??null;$original_object=$d->get_current_object();
$stats=array();$examples=array();$blocked_sql=0;$blocked_http=0;
$sql_guard=static function($sql)use(&$blocked_sql){
    if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){++$blocked_sql;throw new RuntimeException('Non-read SQL');}
    return $sql;
};
$http_guard=static function()use(&$blocked_http){++$blocked_http;return new WP_Error('behavior_http_disabled','External calls disabled');};
add_filter('query',$sql_guard,PHP_INT_MAX);
add_filter('pre_http_request',$http_guard,PHP_INT_MAX);
try{
    foreach($posts as $id){
        $p=get_post($id);
        if(!$p||!current_user_can('read_post',$id))throw new RuntimeException('Unreadable rate');
        $lang=apply_filters('wpml_element_language_code',null,array('element_id'=>$id,'element_type'=>'post_tour-rates'));
        if(!$lang)throw new RuntimeException('Missing rate language');
        do_action('wpml_switch_language',$lang);
        $v=get_post_meta($id,'related_tour_id',true);
        $parent=is_scalar($v)&&ctype_digit((string)$v)?get_post((int)$v):null;
        if(!$parent||$parent->post_type!=='tours-and-activities'||!current_user_can('read_post',$parent->ID))throw new RuntimeException('Missing related tour');
        $expected=array();
        $parent_lang=apply_filters('wpml_element_language_code',null,array('element_id'=>$parent->ID,'element_type'=>'post_tours-and-activities'));
        if($parent->post_status==='publish'&&$parent_lang===$lang){
            $expected=wp_get_object_terms($parent->ID,'schudle-days-of-weak',array('fields'=>'ids'));
            if(is_wp_error($expected))throw new RuntimeException('Native taxonomy unavailable');
            $expected=array_values(array_unique(array_map('intval',$expected)));sort($expected);
        }
        $key=$lang.':'.$p->post_status;
        if(!isset($stats[$key]))$stats[$key]=array('cases'=>0,'expected_nonempty'=>0,'native_exact'=>0,'visibility_exact'=>0,'nested_exact'=>0,'nested_visibility_exact'=>0,'parent_scope_mismatch'=>0);
        $stats[$key]['cases']++;
        if($expected)$stats[$key]['expected_nonempty']++;
        if($parent_lang!==$lang)$stats[$key]['parent_scope_mismatch']++;
        foreach(array('direct'=>$p,'nested'=>$parent) as $context=>$global){
            $GLOBALS['post']=$global;$d->set_current_object($p);
            $q=(new \Jet_Engine\Query_Builder\Query_Factory($rows[323]))->get_query();
            if(!$q||$q->cache_query)throw new RuntimeException('Unexpected cache behavior');
            $actual=array();
            foreach($q->get_items() as $term){
                if(!($term instanceof WP_Term)||$term->taxonomy!=='schudle-days-of-weak')throw new RuntimeException('Unexpected output');
                $actual[]=(int)$term->term_id;
            }
            sort($actual);$actual=array_values(array_unique($actual));
            $exact=$context==='direct'?'native_exact':'nested_exact';
            $vis=$context==='direct'?'visibility_exact':'nested_visibility_exact';
            if($actual===$expected)$stats[$key][$exact]++;
            if($checker->check_cond($visibility,$visibility)===!empty($expected))$stats[$key][$vis]++;
            if($actual!==$expected&&!isset($examples[$key.':'.$context]))$examples[$key.':'.$context]=array('rate_id'=>$id,'parent_id'=>$parent->ID,'expected'=>$expected,'actual'=>$actual);
        }
    }
}finally{
    if($original_lang)do_action('wpml_switch_language',$original_lang);
    $GLOBALS['post']=$original_post;
    if(is_object($original_object))$d->set_current_object($original_object);else $d->reset_current_object();
    if($candidate_hook)remove_action('jet-engine/query-builder/query/after-query-setup',$candidate_hook,PHP_INT_MAX);
    remove_filter('query',$sql_guard,PHP_INT_MAX);remove_filter('pre_http_request',$http_guard,PHP_INT_MAX);
}
$after=array();foreach($m->data->get_raw() as $r)if(isset($rows[(int)$r['id']]))$after[(int)$r['id']]=$r;
if(hash('sha256',serialize($after))!==$before)throw new RuntimeException('Definition drift');
echo 'WEEKDAY='.wp_json_encode(array('stats'=>$stats,'examples'=>$examples,'candidate_mode'=>$candidate_mode,'candidate_hits'=>$candidate_hits,'blocked_sql'=>$blocked_sql,'blocked_http'=>$blocked_http,'definitions_unchanged'=>true,'browser_verified'=>false,'authorizing'=>false)).PHP_EOL;
