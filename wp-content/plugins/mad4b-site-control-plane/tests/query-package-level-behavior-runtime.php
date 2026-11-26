<?php
/** Read-only CLI behavioral observations of the registered terms queries. */
if(!defined('ABSPATH')||!class_exists('WP_CLI'))exit(1);
if(!current_user_can('manage_options'))throw new RuntimeException('Administrator required');
$m=\Jet_Engine\Query_Builder\Manager::instance();
$data=jet_engine()->listings->data;
$rows=array();
foreach($m->data->get_raw() as $r)if(in_array((int)$r['id'],array(350,351),true))$rows[(int)$r['id']]=$r;
if(count($rows)!==2)throw new RuntimeException('query definitions missing');
foreach($rows as $id=>$r){
    $a=maybe_unserialize($r['args']);
    if(($a['query_type']??null)!=='terms'||($a['terms']['taxonomy']??null)!==array('package_levels')||($a['cache_query']??null)!==false||!empty($a['api_endpoint']))throw new RuntimeException('Unexpected query contract');
}
$before=hash('sha256',serialize($rows));
$candidate_mode=defined('MAD4B_QUERY_CONTEXT_CANDIDATE_TEST')&&MAD4B_QUERY_CONTEXT_CANDIDATE_TEST;
$candidate_hook=null;$candidate_hits=0;
if($candidate_mode){
    if(!class_exists('MAD4B_SCP_Native_Query_Context_Candidate',false))throw new RuntimeException('Candidate implementation required');
    $contracts=array();
    $q=$m->get_query_by_id(350);$contracts['350']=array('sha256'=>MAD4B_SCP_Native_Query_Context_Candidate::fingerprint($q),'argument'=>'include','taxonomy'=>'package_levels');

    $candidate_hook=static function($q)use($contracts,&$candidate_hits){
        if(MAD4B_SCP_Native_Query_Context_Candidate::apply($q,$contracts))$candidate_hits++;
    };
    add_action('jet-engine/query-builder/query/after-query-setup',$candidate_hook,PHP_INT_MAX);
}

$posts=get_posts(array('post_type'=>'tour-rates','post_status'=>array('publish','draft'),'numberposts'=>-1,'fields'=>'ids','suppress_filters'=>true,'orderby'=>'ID','order'=>'ASC'));
$checker=new \Jet_Engine\Modules\Dynamic_Visibility\Condition_Checker();
$conditions=\Jet_Engine\Modules\Dynamic_Visibility\Module::instance()->conditions;
if(!$conditions->get_condition('exists')||!$conditions->get_condition('query-has-items'))throw new RuntimeException('Native visibility contract unavailable');
$visibility=array('jedv_enabled'=>'yes','jedv_type'=>'show','jedv_relation'=>'AND','jedv_conditions'=>array(
    array('jedv_condition'=>'exists','jedv_field'=>'related_package_term_id','jedv_context'=>'current_listing'),
    array('jedv_condition'=>'query-has-items','query_id'=>'350')
));
$stats=array();$examples=array();$original_lang=apply_filters('wpml_current_language',null);
$original_post=$GLOBALS['post']??null;$original_object=$data->get_current_object();
$blocked_sql=0;$blocked_http=0;
$sql_guard=static function($sql)use(&$blocked_sql){
    if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){++$blocked_sql;throw new RuntimeException('Non-read SQL during behavioral observation');}
    return $sql;
};
$http_guard=static function()use(&$blocked_http){++$blocked_http;return new WP_Error('behavior_http_disabled','External calls disabled for observation');};
add_filter('query',$sql_guard,PHP_INT_MAX);
add_filter('pre_http_request',$http_guard,PHP_INT_MAX);
try{
    foreach($posts as $id){
        $p=get_post($id);
        if(!$p||!current_user_can('read_post',$id))throw new RuntimeException('Unreadable rate');
        $lang=apply_filters('wpml_element_language_code',null,array('element_id'=>$id,'element_type'=>'post_tour-rates'));
        if(!$lang)throw new RuntimeException('Missing rate language');
        do_action('wpml_switch_language',$lang);
        $GLOBALS['post']=$p;$data->set_current_object($p);
        $v=get_post_meta($id,'related_package_term_id',true);
        if(!is_scalar($v))throw new RuntimeException('Unexpected package term field shape');
        $expected=array();$kind='empty';
        if(''!==(string)$v&&'0'!==(string)$v){
            if(!ctype_digit((string)$v))throw new RuntimeException('Non-numeric package reference');
            $term=get_term((int)$v,'package_levels');
            if($term&&!is_wp_error($term)){
                $translated=apply_filters('wpml_object_id',(int)$v,'package_levels',false,$lang);
                if($translated)$expected[]=(int)$translated;
                else $kind='translation_missing';
                if($expected)$kind='valid';
            }else $kind='term_missing';
        }
        $key=$lang.':'.$p->post_status.':'.$kind;
        if(!isset($stats[$key]))$stats[$key]=array('cases'=>0,'350_exact'=>0,'351_exact'=>0,'350_has_items_correct'=>0,'351_has_items_correct'=>0,'350_empty'=>0,'351_empty'=>0,'guarded_visibility_correct'=>0,'nested_350_exact'=>0,'nested_guarded_visibility_correct'=>0);
        $stats[$key]['cases']++;
        foreach($rows as $qid=>$r){
            $q=(new \Jet_Engine\Query_Builder\Query_Factory($r))->get_query();
            if(!$q||$q->cache_query)throw new RuntimeException('Native cache contract changed');
            $items=$q->get_items();$actual=array();
            foreach($items as $t){if(!($t instanceof WP_Term)||$t->taxonomy!=='package_levels')throw new RuntimeException('Unexpected result type');$actual[]=(int)$t->term_id;}
            sort($actual);$actual=array_values(array_unique($actual));
            if($actual===$expected)$stats[$key][$qid.'_exact']++;
            if($q->has_items()===!empty($expected))$stats[$key][$qid.'_has_items_correct']++;
            if(!$actual)$stats[$key][$qid.'_empty']++;
            if($actual!==$expected&&!isset($examples[$key.':'.$qid]))$examples[$key.':'.$qid]=array('rate_id'=>$id,'expected'=>$expected,'actual'=>$actual,'args_keys'=>array_keys($q->get_query_args()));
        }
        $registered=$m->get_query_by_id(350);
        if(!$registered||$registered->cache_query||$registered->query_type!=='terms')throw new RuntimeException('Registered visibility query changed');
        // Exercise the actual condition checker, not a simulated boolean expression.
        $visible=$checker->check_cond($visibility,$visibility);
        if($visible===!empty($expected))$stats[$key]['guarded_visibility_correct']++;
        else $examples[$key.':visibility']=array('rate_id'=>$id,'expected'=>!empty($expected),'actual'=>$visible);
        // Real nested listing context: global post is the related tour, listing object is the rate.
        $parent_id=get_post_meta($id,'related_tour_id',true);
        $parent=is_scalar($parent_id)&&ctype_digit((string)$parent_id)?get_post((int)$parent_id):null;
        if(!$parent||$parent->post_type!=='tours-and-activities')throw new RuntimeException('Related tour missing');
        $GLOBALS['post']=$parent;
        $q=(new \Jet_Engine\Query_Builder\Query_Factory($rows[350]))->get_query();
        $nested=array_map(static fn($t)=>(int)$t->term_id,$q->get_items());sort($nested);
        if($nested===$expected)$stats[$key]['nested_350_exact']++;
        $visible=$checker->check_cond($visibility,$visibility);
        if($visible===!empty($expected))$stats[$key]['nested_guarded_visibility_correct']++;
        else $examples[$key.':nested_visibility']=array('rate_id'=>$id,'expected'=>!empty($expected),'actual'=>$visible);

    }
}finally{
    if($original_lang)do_action('wpml_switch_language',$original_lang);
    $GLOBALS['post']=$original_post;
    if(is_object($original_object))$data->set_current_object($original_object);else $data->reset_current_object();
    if($candidate_hook)remove_action('jet-engine/query-builder/query/after-query-setup',$candidate_hook,PHP_INT_MAX);
    remove_filter('query',$sql_guard,PHP_INT_MAX);remove_filter('pre_http_request',$http_guard,PHP_INT_MAX);
}
$after=array();foreach($m->data->get_raw() as $r)if(isset($rows[(int)$r['id']]))$after[(int)$r['id']]=$r;
if($before!==hash('sha256',serialize($after)))throw new RuntimeException('Query definition drift');
echo 'BEHAVIOR='.wp_json_encode(array('cases'=>count($posts),'stats'=>$stats,'mismatch_examples'=>$examples,'candidate_mode'=>$candidate_mode,'candidate_hits'=>$candidate_hits,'blocked_sql'=>$blocked_sql,'blocked_http'=>$blocked_http,'definition_unchanged'=>true,'behavioral_scope'=>'wpcli_native_terms_query_current_object','browser_verified'=>false,'authorizing'=>false)).PHP_EOL;
