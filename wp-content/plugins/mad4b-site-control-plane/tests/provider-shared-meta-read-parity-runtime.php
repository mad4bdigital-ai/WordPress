<?php
/** Isolated actual adapter handlers against a synthetic WordPress metadata API. */
if (PHP_SAPI!=='cli'||defined('ABSPATH')) exit(2);
define('ABSPATH',__DIR__.'/');
define('RANK_MATH_VERSION','fixture');
class Jet_Engine {}
class WP_Error {private $code,$data;public function __construct($code,$message='',$data=[]){$this->code=$code;$this->data=$data;}public function get_error_code(){return $this->code;}public function get_error_data(){return $this->data;}}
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
function get_post_meta($id,$key='',$single=false){$GLOBALS['reads']++;$v=$GLOBALS['metadata'][$id][$key]??[];if($key===($GLOBALS['fixture_projection_key']??null))return $single?$GLOBALS['fixture_single_projection']:$GLOBALS['fixture_rows_projection'];return $single?($v[0]??''):$v;}
function metadata_exists($type,$id,$key){if($key===($GLOBALS['fixture_hidden_exists_key']??null))return false;return isset($GLOBALS['metadata'][$id])&&array_key_exists($key,$GLOBALS['metadata'][$id]);}
// Synthetic single-process metadata model: update without prev_value changes every existing row.
function get_post($id){return isset($GLOBALS['metadata'][$id])?(object)['ID'=>$id,'post_type'=>$id===8?'jet-smart-filters':'post']:null;}
function post_type_exists($type){return $type==='jet-smart-filters';}
function sanitize_text_field($v){return trim(strip_tags($v));}
function wp_slash($v){return is_array($v)?array_map('wp_slash',$v):(is_string($v)?addslashes($v):$v);}
function wp_unslash($v){return is_array($v)?array_map('wp_unslash',$v):(is_string($v)?stripslashes($v):$v);}
function update_post_meta($id,$key,$value){
    if($key===($GLOBALS['fixture_fail_key']??null))return false;
    $value=wp_unslash($value);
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
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_seo_update_readback_mismatch'&&$GLOBALS['metadata']===$baseline,'SEO reports simulated failed update');
unset($GLOBALS['fixture_fail_key']);

// Preserve the single-row legacy state shape; do not overwrite multi-row resources.
$js=$j->capture_reversible_state($ja,$ji);$ss=$s->capture_reversible_state($sa,$si);
ck(array_keys($js['state'])===['exists','value']&&array_keys($ss['state']['title'])===['exists','value'],'Legacy rollback state schema preserved');
$noop=$si;$noop['fields']['title']='Title';$r=$s->update_meta($noop);
ck(!is_wp_error($r)&&$GLOBALS['metadata']===$baseline,'No-op false storage return accepted only with matching readback');
$partial=$si;$partial['fields']['description']='New description';$GLOBALS['fixture_fail_key']='rank_math_description';
$r=$s->update_meta($partial);ck(is_wp_error($r)&&$GLOBALS['metadata'][7]['rank_math_title']===['New title']&&$GLOBALS['metadata'][7]['rank_math_description']===[''],'Partial write reported instead of success');
unset($GLOBALS['fixture_fail_key']);
$reordered=array_reverse($ss['state'],true);$reordered['title']=array_reverse($reordered['title'],true);
ck($s->restore_reversible_state($sa,$ss['target'],$reordered,[])===true&&$GLOBALS['metadata']===$baseline,'Original rollback restores partial write and reordered legacy state');
$r=$j->update_post_meta_value($ji);$GLOBALS['fixture_fail_key']='rank_math_title';
$r=$j->restore_reversible_state($ja,$js['target'],$js['state'],[]);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_single_meta_restore_mismatch','JetEngine failed rollback no longer returns true');
$r=$s->restore_reversible_state($sa,$ss['target'],$ss['state'],[]);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_single_meta_restore_mismatch','SEO failed rollback no longer returns true');
unset($GLOBALS['fixture_fail_key']);ck($j->restore_reversible_state($ja,$js['target'],$js['state'],[])===true&&$GLOBALS['metadata']===$baseline,'Fixture restored after simulated storage recovers');
$create=$si;$create['fields']=['twitter_description'=>'Created'];$r=$s->update_meta($create);
ck(!is_wp_error($r)&&metadata_exists('post',7,'rank_math_twitter_description'),'SEO missing row can be created under original contract');
ck($s->restore_reversible_state($sa,$ss['target'],$ss['state'],[])===true&&$GLOBALS['metadata']===$baseline,'Missing row restored as absent, not empty');
$malformed=$ss['state'];unset($malformed['twitter_description']);$malformed['title']['value']='must not write';
ck(is_wp_error($s->restore_reversible_state($sa,$ss['target'],$malformed,[]))&&$GLOBALS['metadata']===$baseline,'Entire restore payload validated before any mutation');
$GLOBALS['metadata'][7]['rank_math_facebook_title']=['first','second'];$multi=$GLOBALS['metadata'];
$mi=['post_id'=>7,'field'=>'rank_math_facebook_title','value'=>'changed','expected_sha256'=>$j->get_post_meta_value(['post_id'=>7,'field'=>'rank_math_facebook_title'])['sha256']];
$ms=['post_id'=>7,'fields'=>['facebook_title'=>'changed'],'expected_sha256'=>$s->get_meta(['post_id'=>7])['sha256']];
$target=['post_id'=>7,'field'=>'rank_math_facebook_title'];
foreach([$j->capture_reversible_state($ja,$mi),$j->update_post_meta_value($mi),$j->read_reversible_state($ja,$target),$j->restore_reversible_state($ja,$target,['exists'=>true,'value'=>'first'],[])] as $v)
 ck(is_wp_error($v)&&$v->get_error_code()==='mad4b_single_meta_contract_incomplete','JetEngine rejects unrepresentable multi-row state');
foreach([$s->capture_reversible_state($sa,$ms),$s->update_meta($ms),$s->read_reversible_state($sa,$ss['target']),$s->restore_reversible_state($sa,$ss['target'],$ss['state'],[]),$s->update_meta($si)] as $v)
 ck(is_wp_error($v)&&$v->get_error_code()==='mad4b_single_meta_contract_incomplete','SEO rejects unrepresentable group state');
ck($GLOBALS['metadata']===$multi,'Multi-row fixture preserved in full');
$GLOBALS['metadata']=$baseline;$GLOBALS['fixture_edit']=false;
ck(is_wp_error($j->update_post_meta_value($ji))&&$GLOBALS['metadata']===$baseline,'Original JetEngine field allowlist still enforced');
echo 'SINGLE_ROW_WRITE_AND_RESTORE_VERIFIED_MULTI_ROW_REQUIRES_DEDICATED_CONTRACT'.PHP_EOL;

// JetSmartFilters uses the same cardinality contract, but retains its exact native scope.
require $dir.'adapters/class-mad4b-scp-jetsmartfilters-adapter.php';
$f=new MAD4B_SCP_JetSmartFilters_Adapter();$fa='jetsmartfilters/update-filter-meta';
$GLOBALS['metadata'][8]=['_query_var'=>['before'],'other'=>['preserved']];$baseline=$GLOBALS['metadata'];
$fi=['filter_id'=>8,'meta_key'=>'_query_var','value'=>'after','expected_sha256'=>hash('sha256',wp_json_encode('before'))];$ft=['filter_id'=>8,'meta_key'=>'_query_var'];
ck($f->is_available(),'Original filter post type recognized');
$fs=$f->capture_reversible_state($fa,$fi);ck(!is_wp_error($fs)&&$fs['state']===['exists'=>true,'value'=>'before'],'Original filter capture schema preserved');
$r=$f->update_filter_meta($fi);ck(!is_wp_error($r)&&$GLOBALS['metadata'][8]['_query_var']===['after']&&$GLOBALS['metadata'][8]['other']===['preserved'],'Filter single-row write and bounded scope');
ck($f->read_reversible_state($fa,$ft)===['exists'=>true,'value'=>'after'],'Filter readback exact');
$GLOBALS['fixture_fail_key']='_query_var';$r=$f->restore_reversible_state($fa,$ft,$fs['state'],[]);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_single_meta_restore_mismatch','Filter rollback failure not reported as success');unset($GLOBALS['fixture_fail_key']);
ck($f->restore_reversible_state($fa,$ft,$fs['state'],[])===true&&$GLOBALS['metadata']===$baseline,'Filter original state restored');
$wrong=$fi;$wrong['meta_key']='other';ck(is_wp_error($f->update_filter_meta($wrong))&&$GLOBALS['metadata']===$baseline,'Filter original key allowlist unchanged');
$wrong=$fi;$wrong['filter_id']=7;ck(is_wp_error($f->update_filter_meta($wrong))&&$GLOBALS['metadata']===$baseline,'Filter original target post type unchanged');
$wrong=$fi;$wrong['expected_sha256']=str_repeat('0',64);ck(is_wp_error($f->update_filter_meta($wrong))&&$GLOBALS['metadata']===$baseline,'Filter stale digest rejected');
$GLOBALS['metadata'][8]['_query_var']=['before','second'];$multi=$GLOBALS['metadata'];
foreach([$f->capture_reversible_state($fa,$fi),$f->update_filter_meta($fi),$f->read_reversible_state($fa,$ft),$f->restore_reversible_state($fa,$ft,$fs['state'],[])] as $v)
 ck(is_wp_error($v)&&$v->get_error_code()==='mad4b_single_meta_contract_incomplete','Filter rejects unrepresentable multiple rows');
ck($GLOBALS['metadata']===$multi,'Filter duplicate rows preserved');
$GLOBALS['metadata']=$baseline;$GLOBALS['metadata'][8]['_query_var']=['invalid value'];$invalid=$GLOBALS['metadata'];$wrong=$fi;$wrong['expected_sha256']=hash('sha256',wp_json_encode('invalid value'));
ck(is_wp_error($f->capture_reversible_state($fa,$wrong))&&is_wp_error($f->update_filter_meta($wrong))&&$GLOBALS['metadata']===$invalid,'Invalid previous value cannot be captured as reversible');
unset($GLOBALS['metadata'][8]['_query_var']);$missing=$GLOBALS['metadata'];ck(is_wp_error($f->update_filter_meta($fi))&&$GLOBALS['metadata']===$missing,'Filter write cannot create missing row');
$GLOBALS['metadata']=$baseline;$GLOBALS['fixture_hidden_exists_key']='rank_math_title';
$r=$j->read_reversible_state($ja,['post_id'=>7,'field'=>'rank_math_title']);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_single_meta_contract_incomplete','Contradictory row/existence observation rejected');unset($GLOBALS['fixture_hidden_exists_key']);
echo 'FILTER_SINGLE_ROW_CONTRACT_VERIFIED'.PHP_EOL;

// Provider-neutral content operations keep their public read shape and use the shared bounded writer/restore contract.
require_once $dir.'adapters/class-mad4b-scp-full-content-operations-adapter.php';
$c=new MAD4B_SCP_Full_Content_Operations_Adapter();$ca='mad4b/content-set-meta';$cd='mad4b/content-delete-meta';
$GLOBALS['fixture_edit']=true;$GLOBALS['fixture_read']=true;$GLOBALS['metadata'][7]['fixture_content']=['old'];$baseline=$GLOBALS['metadata'];
$ct=['post_id'=>7,'key'=>'fixture_content'];$ci=$ct+['value'=>'new','expected_exists'=>true,'expected_sha256'=>hash('sha256',wp_json_encode('old'))];
$cs=$c->capture_reversible_state($ca,$ci);ck(!is_wp_error($cs)&&$cs['state']===['exists'=>true,'value'=>'old'],'Content legacy capture contract preserved');
$r=$c->content_set_meta($ci);ck(!is_wp_error($r)&&$r['value']==='new'&&$r['exists'],'Content single-row update');
ck($c->restore_reversible_state($ca,$ct,$cs['state'],[])===true&&$GLOBALS['metadata']===$baseline,'Content update restored');
$ds=$c->capture_reversible_state($cd,$ci);$r=$c->content_delete_meta($ci);
ck(!is_wp_error($ds)&&!is_wp_error($r)&&!$r['exists']&&!metadata_exists('post',7,'fixture_content'),'Content single-row delete');
ck($c->restore_reversible_state($cd,$ct,$ds['state'],[])===true&&$GLOBALS['metadata']===$baseline,'Content delete restored');
$wrong=$ci;$wrong['expected_sha256']=str_repeat('0',64);ck(is_wp_error($c->content_set_meta($wrong))&&$GLOBALS['metadata']===$baseline,'Content stale digest rejected');
$c->content_set_meta($ci);$GLOBALS['fixture_fail_key']='fixture_content';$r=$c->restore_reversible_state($ca,$ct,$cs['state'],[]);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_single_meta_restore_mismatch','Content failed restore reported');unset($GLOBALS['fixture_fail_key']);
ck($c->restore_reversible_state($ca,$ct,$cs['state'],[])===true&&$GLOBALS['metadata']===$baseline,'Content restore after storage recovers');
$GLOBALS['metadata'][7]['fixture_content']=['old','second'];$multi=$GLOBALS['metadata'];
ck($c->content_get_meta($ct)['value']==='old','Public content read shape unchanged');
foreach([$c->capture_reversible_state($ca,$ci),$c->capture_reversible_state($cd,$ci),$c->content_set_meta($ci),$c->content_delete_meta($ci),$c->read_reversible_state($ca,$ct),$c->restore_reversible_state($ca,$ct,$cs['state'],[])] as $v)
 ck(is_wp_error($v)&&$v->get_error_code()==='mad4b_single_meta_contract_incomplete','Content refuses unrepresentable multiple rows');
ck($GLOBALS['metadata']===$multi,'Content multiple rows preserved');
$GLOBALS['metadata']=$baseline;foreach(['fixture_token','_protected'] as $key){$bad=$ci;$bad['key']=$key;ck(is_wp_error($c->content_set_meta($bad))&&$GLOBALS['metadata']===$baseline,'Original sensitive/protected content policy preserved');}
echo 'CONTENT_SINGLE_ROW_CONTRACT_VERIFIED'.PHP_EOL;

// Actual adapter readback uses the common API cardinality check. No physical table claims.
$GLOBALS['metadata'][7]['fixture_content']=[['first','second']];
ck($c->read_reversible_state($ca,$ct)===['exists'=>true,'value'=>['first','second']],'Array in one row is representable and distinct from two rows');
$GLOBALS['metadata'][7]['fixture_content']=['first','second'];$before=$GLOBALS['metadata'];
$r=$c->read_reversible_state($ca,$ct);$d=$r->get_error_data()['storage_observation'];
ck($d['reason']==='MULTIPLE_API_ROWS'&&$d['api_row_count']===2&&$d['exists']===true,'Multiple API rows reported without values');
ck(!$d['physical_storage_verified']&&!$d['mutation_qualified']&&!$d['authorizing']&&!isset($d['value']),'No physical proof or value exposed');
$GLOBALS['metadata'][7]['fixture_content']=['old'];$before=$GLOBALS['metadata'];
$GLOBALS['fixture_projection_key']='fixture_content';$GLOBALS['fixture_single_projection']='old';$GLOBALS['fixture_rows_projection']='not an array';
$r=$c->read_reversible_state($ca,$ct);ck($r->get_error_data()['storage_observation']['reason']==='INVALID_API_OBSERVATION','Unexpected API row shape classified');
$GLOBALS['fixture_rows_projection']=[];$r=$c->read_reversible_state($ca,$ct);ck($r->get_error_data()['storage_observation']['reason']==='EXISTENCE_CARDINALITY_MISMATCH','Existing key with zero projected rows classified');
$GLOBALS['fixture_rows_projection']=['different'];$r=$c->read_reversible_state($ca,$ct);ck($r->get_error_data()['storage_observation']['reason']==='SINGLE_VALUE_PROJECTION_MISMATCH','Conflicting single and multiple readers classified');
$r=$c->content_set_meta($ci);ck(is_wp_error($r)&&$GLOBALS['metadata']===$before,'Inconsistent projection fails before write');
unset($GLOBALS['fixture_projection_key'],$GLOBALS['fixture_single_projection'],$GLOBALS['fixture_rows_projection']);
ck($c->read_reversible_state($ca,$ct)===['exists'=>true,'value'=>'old'],'Legacy single-row state unchanged');
