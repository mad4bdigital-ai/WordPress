<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-smart-filter-intelligence.php';
function sfi_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$s=MAD4B_SCP_Smart_Filter_Intelligence::discover();
sfi_check(!is_wp_error($s)&&!$s['write_qualified'],'native schema discovered');
$f=jet_smart_filters();
sfi_check(count($s['types'])===count($f->filter_types->get_filter_types()),'native type registry');
sfi_check(count($s['providers'])===count($f->providers->get_providers()),'native provider registry');
$posts=get_posts(array('post_type'=>$f->post_type->slug(),'post_status'=>array('publish','draft','private','pending','future'),'posts_per_page'=>-1,'suppress_filters'=>true));
$stats=array('filters'=>0,'types'=>array(),'sources'=>array(),'fields'=>0,'states'=>array(),'references'=>0,'unregistered'=>array());$plans=array();$sample=null;
foreach($posts as $post){
    $r=MAD4B_SCP_Smart_Filter_Intelligence::read(array('filter_id'=>$post->ID));
    if(is_wp_error($r))throw new RuntimeException($r->get_error_code());
    ++$stats['filters'];$t=$r['filter_type']?:'missing';$d=$r['data_source']?:'missing';
    $stats['types'][$t]=($stats['types'][$t]??0)+1;$stats['sources'][$d]=($stats['sources'][$d]??0)+1;
    $stats['fields']+=count($r['fields']);$stats['references']+=count($r['reference_candidates']);
    foreach($r['unregistered_stored_keys'] as $k)$stats['unregistered'][$k]=true;
    foreach($r['fields'] as $k=>$field){$state=$field['condition_state'];$stats['states'][$state]=($stats['states'][$state]??0)+1;}
    if(isset($plans[$t])||!isset($r['fields']['_filter_label']))continue;
    $v=get_post_meta($post->ID,'_filter_label',true);
    $i=array('filter_id'=>$post->ID,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'key'=>'_filter_label','value'=>$v);
    $p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);
    if(is_wp_error($p)||$p['changed'])throw new RuntimeException('no-op plan failed');
    $i['value']=$v==='fixture_preview'?'fixture_other':'fixture_preview';
    $p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);
    if(is_wp_error($p)||!$p['changed']||$p['write_qualified'])throw new RuntimeException('changed plan failed');
    $after=MAD4B_SCP_Smart_Filter_Intelligence::read($i);
    if($after['definition_sha256']!==$r['definition_sha256'])throw new RuntimeException('unexpected mutation');
    $plans[$t]=true;$sample=$i;
}
sfi_check($stats['filters']===count($posts),'all stored definitions inspected');
sfi_check(count($plans)>0,'no-op and changed previews for '.count($plans).' stored types');
$i=$sample;$i['expected_sha256']=str_repeat('0',64);sfi_check(is_wp_error(MAD4B_SCP_Smart_Filter_Intelligence::plan($i)),'stale definition rejected');
$i=$sample;$i['schema_sha256']=str_repeat('0',64);sfi_check(is_wp_error(MAD4B_SCP_Smart_Filter_Intelligence::plan($i)),'stale schema rejected');
$i=$sample;$i['key']='fixture_unknown';sfi_check(is_wp_error(MAD4B_SCP_Smart_Filter_Intelligence::plan($i)),'unregistered control rejected');
$i=$sample;$i['key']='_filter_type';sfi_check(is_wp_error(MAD4B_SCP_Smart_Filter_Intelligence::plan($i)),'type migration not silently admitted');
$extension=static function($settings){$settings['fixture_new_control']=array('type'=>'text','conditions'=>array('_filter_type'=>'select'));return $settings;};
add_filter('jet-smart-filters/post-type/meta-fields-settings',$extension);
try{$e=MAD4B_SCP_Smart_Filter_Intelligence::discover();sfi_check(isset($e['controls']['fixture_new_control'])&&$e['schema_sha256']!==$s['schema_sha256'],'extension discovered with changed schema');}
finally{remove_filter('jet-smart-filters/post-type/meta-fields-settings',$extension);}
sfi_check(MAD4B_SCP_Smart_Filter_Intelligence::discover()['schema_sha256']===$s['schema_sha256'],'schema restored after extension removal');
$uid=get_current_user_id();wp_set_current_user(0);try{sfi_check(is_wp_error(MAD4B_SCP_Smart_Filter_Intelligence::discover()),'anonymous access rejected');}finally{wp_set_current_user($uid);}
$stats['unregistered']=array_keys($stats['unregistered']);
echo 'STATS='.wp_json_encode($stats).PHP_EOL;
echo 'PLANNED='.wp_json_encode(array_keys($plans)).PHP_EOL;

$conditional=false;$inactive=false;$option_reject=false;
foreach($posts as $post){
    $r=MAD4B_SCP_Smart_Filter_Intelligence::read(array('filter_id'=>$post->ID));
    foreach($r['fields'] as $k=>$field){
        $d=$s['controls'][$k];if(!$d['conditional']||in_array($d['type'],array('html','repeater'),true)||in_array($k,array('title','_filter_type','_data_source','_language_code'),true))continue;
        $v=get_post_meta($post->ID,$k,true);if(!is_scalar($v))continue;
        $i=array('filter_id'=>$post->ID,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'key'=>$k,'value'=>$v);
        $p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);
        if($field['condition_state']==='inactive'&&is_wp_error($p)&&$p->get_error_code()==='smart_filter_control_context_unresolved')$inactive=true;
        if($field['condition_state']==='matched'&&!is_wp_error($p)){
            $conditional=true;
            if(isset($d['option_keys'])){$i['value']='fixture_invalid_option';$bad=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);if(is_wp_error($bad)&&$bad->get_error_code()==='smart_filter_option_invalid')$option_reject=true;}
        }
        if($conditional&&$inactive&&$option_reject)break 2;
    }
}
sfi_check($conditional,'matched conditional control preview');
sfi_check($inactive,'inactive conditional control rejected');
sfi_check($option_reject,'unknown native option rejected');
