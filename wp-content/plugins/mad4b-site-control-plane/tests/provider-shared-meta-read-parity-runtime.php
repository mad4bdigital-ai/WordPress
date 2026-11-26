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
function apply_filters($name,$value,...$args){return $value;}
function current_user_can($cap,...$args){return $cap==='read_post'&&!empty($GLOBALS['fixture_read']);}
function get_current_user_id(){return 1;}
function get_post_meta($id,$key='',$single=false){$GLOBALS['reads']++;$v=$GLOBALS['metadata'][$id][$key]??[];return $single?($v[0]??''):$v;}
function metadata_exists($type,$id,$key){return isset($GLOBALS['metadata'][$id])&&array_key_exists($key,$GLOBALS['metadata'][$id]);}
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
