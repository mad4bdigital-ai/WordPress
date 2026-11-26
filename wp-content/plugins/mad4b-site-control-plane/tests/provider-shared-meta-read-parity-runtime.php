<?php
/** Isolated actual adapter handlers against a synthetic WordPress metadata API. */
if (PHP_SAPI!=='cli'||defined('ABSPATH')) exit(2);
define('ABSPATH',__DIR__.'/');
define('RANK_MATH_VERSION','fixture');
class Jet_Engine {}
class WP_Error {private $code;public function __construct($code,$message='',$data=[]){$this->code=$code;}public function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function add_action(...$args){}
function add_filter(...$args){}
function apply_filters($name,$value,...$args){
    if($name==='mad4b_scp_jetengine_field_write_allowed')return !empty($GLOBALS['fixture_edit'])&&in_array($args[0],['rank_math_title','rank_math_facebook_title'],true)&&$args[1]===7;
    return $value;
}
function current_user_can($cap,...$args){return ($cap==='read_post'&&!empty($GLOBALS['fixture_read']))||($cap==='edit_post'&&!empty($GLOBALS['fixture_edit']));}
function get_current_user_id(){return 1;}
function get_post_meta($id,$key='',$single=false){$GLOBALS['reads']++;$v=$GLOBALS['metadata'][$id][$key]??[];return $single?($v[0]??''):$v;}
function metadata_exists($type,$id,$key){return isset($GLOBALS['metadata'][$id])&&array_key_exists($key,$GLOBALS['metadata'][$id]);}
// Synthetic single-process metadata model: update without prev_value changes every existing row.
function get_post($id){return isset($GLOBALS['metadata'][$id])?(object)['ID'=>$id]:null;}
function sanitize_text_field($v){return trim(strip_tags($v));}
function update_post_meta($id,$key,$value){
    if($key===($GLOBALS['fixture_fail_key']??null))return false;
    $old=$GLOBALS['metadata'][$id][$key]??[];$new=array_fill(0,max(1,count($old)),$value);
    if($old===$new)return false;
    $GLOBALS['metadata'][$id][$key]=$new;return true;
}
function delete_post_meta($id,$key){unset($GLOBALS['metadata'][$id][$key]);return true;}
class MAD4B_SCP_Audit {public static function record(...$args){$GLOBALS['audit'][]=$args;}}
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
$dir=dirname(__DIR__).'/includes/';
require $dir.'class-mad4b-scp-policy.php';
require $dir.'adapters/class-mad4b-scp-adapter-base.php';
require $dir.'adapters/class-mad4b-scp-jetengine-adapter.php';
require $dir.'adapters/class-mad4b-scp-seo-adapter.php';
$j=new MAD4B_SCP_JetEngine_Adapter();$s=new MAD4B_SCP_SEO_Adapter();
$keys=['title','description','focus_keyword','robots','canonical_url','facebook_title','facebook_description','twitter_title','twitter_description'];
$GLOBALS['metadata']=[7=>['rank_math_title'=>['Title'],'rank_math_description'=>[''],'rank_math_focus_keyword'=>['0'],'rank_math_robots'=>[['index','follow']],'rank_math_canonical_url'=>['https://fixture.invalid/'],'rank_math_facebook_title'=>['first','second'],'rank_math_facebook_description'=>['Description'],'rank_math_twitter_title'=>['Title 2'],'fixture_token'=>['not exposed'],'_protected'=>['not exposed']]];
$GLOBALS['reads']=0;$GLOBALS['fixture_read']=true;$before=$GLOBALS['metadata'];
ck($j->is_available()&&$s->is_available()&&$j->can_read_post(['post_id'=>7])&&$s->can_read_post(['post_id'=>7]),'Both original read handlers and fixture permissions available');
$seo=$s->get_meta(['post_id'=>7]);
ck(array_keys($seo['fields'])===$keys,'SEO original nine-field contract');
foreach($keys as $key){$meta=$j->get_post_meta_value(['post_id'=>7,'field'=>'rank_math_'.$key]);ck(!is_wp_error($meta)&&$meta['value']===$seo['fields'][$key],'Matching field value '.$key);}
$empty=$j->get_post_meta_value(['post_id'=>7,'field'=>'rank_math_description']);$missing=$j->get_post_meta_value(['post_id'=>7,'field'=>'rank_math_twitter_description']);
ck($empty['exists']&&!$missing['exists']&&$empty['value']===$missing['value'],'JetEngine distinguishes missing from stored empty');
ck($seo['fields']['description']===$seo['fields']['twitter_description'],'SEO projection does not distinguish missing and empty');
ck($seo['fields']['facebook_title']==='first'&&count($before[7]['rank_math_facebook_title'])===2,'Both single-value readers omit second physical row');
ck($seo['sha256']!==$empty['sha256'],'Whole-object digest cannot substitute for single-field digest');
$reads=$GLOBALS['reads'];
foreach(['fixture_token'=>'mad4b_jetengine_sensitive_meta_read','_protected'=>'mad4b_jetengine_protected_meta_read','Rank_Math_Title'=>'mad4b_jetengine_invalid_field'] as $key=>$code){$v=$j->get_post_meta_value(['post_id'=>7,'field'=>$key]);ck(is_wp_error($v)&&$v->get_error_code()===$code,'Original key guard '.$code);}
ck($GLOBALS['reads']===$reads,'Denied reads did not access metadata');
$GLOBALS['fixture_read']=false;ck(!$j->can_read_post(['post_id'=>7])&&!$s->can_read_post(['post_id'=>7]),'Original permission callbacks deny fixture reader');
ck($GLOBALS['metadata']===$before,'Synthetic resource unchanged');
echo 'READ_VALUE_PARITY_ONLY_NOT_WRITE_OR_FULL_CONTRACT_EQUIVALENCE'.PHP_EOL;

// The following calls exercise adapter methods in memory only; no WP, DB, grants or dispatch.
$GLOBALS['fixture_read']=true;$GLOBALS['fixture_edit']=true;
$GLOBALS['metadata'][7]['rank_math_facebook_title']=['first']; // establish a single-row baseline
$baseline=$GLOBALS['metadata'];$ji=['post_id'=>7,'field'=>'rank_math_title','value'=>'New title','expected_sha256'=>$j->get_post_meta_value(['post_id'=>7,'field'=>'rank_math_title'])['sha256']];
$si=['post_id'=>7,'fields'=>['title'=>'New title'],'expected_sha256'=>$s->get_meta(['post_id'=>7])['sha256']];
$ja='jetengine/update-post-meta';$sa='seo/update-meta';
ck($j->can_edit_post($ji)&&$s->can_edit_post($si),'Fixture edit permissions');
$js=$j->capture_reversible_state($ja,$ji);$jr=$j->update_post_meta_value($ji);$jafter=$GLOBALS['metadata'];
ck(!is_wp_error($js)&&!is_wp_error($jr)&&$jr['value']==='New title','JetEngine single-field update');
ck($j->restore_reversible_state($ja,$js['target'],$js['state'],[])===true&&$GLOBALS['metadata']===$baseline,'JetEngine single-row exact restoration');
$ss=$s->capture_reversible_state($sa,$si);$sr=$s->update_meta($si);
ck(!is_wp_error($ss)&&!is_wp_error($sr)&&$GLOBALS['metadata']===$jafter,'SEO identical single-field physical postimage in fixture');
ck($s->restore_reversible_state($sa,$ss['target'],$ss['state'],[])===true&&$GLOBALS['metadata']===$baseline,'SEO single-row exact restoration');
$wrong=$ji;$wrong['expected_sha256']=str_repeat('0',64);$r=$j->update_post_meta_value($wrong);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_jetengine_stale_meta'&&$GLOBALS['metadata']===$baseline,'JetEngine stale input rejected without change');
$wrong=$si;$wrong['expected_sha256']=str_repeat('0',64);$r=$s->update_meta($wrong);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_seo_stale_meta'&&$GLOBALS['metadata']===$baseline,'SEO stale input rejected without change');
$GLOBALS['fixture_fail_key']='rank_math_title';$r=$j->update_post_meta_value($ji);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_jetengine_update_failed'&&$GLOBALS['metadata']===$baseline,'JetEngine reports simulated storage failure');
$r=$s->update_meta($si);
ck(!is_wp_error($r)&&$r['fields']['title']==='Title'&&$GLOBALS['metadata']===$baseline,'SEO returns ordinary readback after simulated failed update');
unset($GLOBALS['fixture_fail_key']);
// Characterize limitations, do not declare these successful physical rollbacks.
$GLOBALS['metadata'][7]['rank_math_facebook_title']=['first','second'];$multi=$GLOBALS['metadata'];
$ji=['post_id'=>7,'field'=>'rank_math_facebook_title','value'=>'changed','expected_sha256'=>$j->get_post_meta_value(['post_id'=>7,'field'=>'rank_math_facebook_title'])['sha256']];
$si=['post_id'=>7,'fields'=>['facebook_title'=>'changed'],'expected_sha256'=>$s->get_meta(['post_id'=>7])['sha256']];
$js=$j->capture_reversible_state($ja,$ji);$j->update_post_meta_value($ji);$j->restore_reversible_state($ja,$js['target'],$js['state'],[]);
ck($j->read_reversible_state($ja,$js['target'])===$js['state']&&$GLOBALS['metadata']!==$multi,'JetEngine single-value readback masks loss of second distinct row');
$GLOBALS['metadata']=$multi;$ss=$s->capture_reversible_state($sa,$si);$s->update_meta($si);$s->restore_reversible_state($sa,$ss['target'],$ss['state'],[]);
ck($s->read_reversible_state($sa,$ss['target'])===$ss['state']&&$GLOBALS['metadata']!==$multi,'SEO single-value readback masks loss of second distinct row');
echo 'SINGLE_ROW_WRITE_PARITY_ONLY_MULTI_ROW_ROLLBACK_AND_FAILURE_GAPS_OBSERVED'.PHP_EOL;
