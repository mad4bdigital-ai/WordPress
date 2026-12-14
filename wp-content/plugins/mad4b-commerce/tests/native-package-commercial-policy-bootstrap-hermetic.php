<?php
define('ABSPATH',__DIR__);define('WP_PLUGIN_DIR',dirname(__DIR__,2));
class WP_Error{function __construct(public string $code){}}
class WP_Term{function __construct(public int $term_id,public string $slug){}}
class WP_Post{function __construct(public int $ID){}}
function jet_engine(){return $GLOBALS['jet']??null;}
function get_queried_object_id(){return $GLOBALS['main_id']??0;}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function did_action($h){return (int)$GLOBALS['late'];}
function apply_filters($h,$v,...$args){return match($h){'wpml_current_language'=>$GLOBALS['lang'],'wpml_default_language'=>'en',default=>$v};}
function do_action($h,...$a){if($h==='wpml_switch_language')$GLOBALS['lang']=$a[0];}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function get_post_type($id){return in_array($id,[11,12,13],true)?'tours-and-activities':false;}
function get_term_by($field,$slug,$tax){$ids=['silver-package'=>801,'gold-package'=>802,'diamond-package'=>803,'platinum-package'=>804];return isset($ids[$slug])?new WP_Term($ids[$slug],$slug):false;}
function wp_get_object_terms($id,$tax,$args){return $tax==='tour-types'?['packages']:($GLOBALS['assigned'][$id]??[]);}
function get_posts($args){$GLOBALS['query']=$args;return [11,12,13];}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function home_url($p=''){return 'https://fixture.invalid'.$p;}
function current_user_can(...$a){return false;}
class MAD4B_Company_Runtime_Capability_Contract_V1{static function runtime_mode(){return $GLOBALS['mode'];}}
$hooks=[];$options=[];$assigned=[11=>[803],12=>[],13=>[9999]];$lang='fr';$mode='presentation';$late=false;$n=0;
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
require dirname(__DIR__).'/modules/commerce/native-package-commercial-loader-v1.php';
$l=MAD4B_Native_Package_Commercial_Loader_V1::class;
ck($l::bootPolicy()===['state'=>'commerce_not_selected']&&!$hooks,'presentation mode remains unchanged');
$mode='commerce';$late=true;ck($l::bootPolicy()===['state'=>'registration_already_completed']&&!$hooks,'late policy bootstrap denied');$late=false;
$r=$l::bootPolicy();ck(count($r)===3&&!array_diff($r,['loaded','existing_owner']),'three policy owners available before priority nine');
$c=MAD4B_Company_Package_Levels_V1::class;$p=MAD4B_Company_Policy_Registry_V2::class;$a=MAD4B_Company_Adaptive_Controls::class;
ck($a::OWNER==='mad4b-platform'&&str_contains((new ReflectionClass($a))->getFileName(),'/mad4b-platform/'),'reuse original platform owner');
ck(isset($p::providers()[$c::PROVIDER]),'package level provider registered after MU lifecycle');
$before=count($hooks);ck(array_unique(array_values($l::bootPolicy()))===['existing_owner']&&count($hooks)===$before,'repeat policy boot registers no duplicate hooks');
ck($c::resolve(11)['effective_tier_ids']===[803]&&$lang==='fr','explicit local level and language preserved');
ck($c::resolve(12)['source']==='unassigned_company_policy_missing','no invented company default');
$options[$p::OPTION]=['schema'=>2,'revision'=>1,'rules'=>['fixture-levels'=>['id'=>'fixture-levels','provider_id'=>$c::PROVIDER,'policy_id'=>$c::POLICY,'scope'=>'company','scope_id'=>0,'state'=>'active','values'=>['tier_mask'=>'mask_03'],'revision'=>1,'conditions'=>[],'priority'=>0]]];
$r=$c::resolve(12);ck($r['effective_tier_ids']===[801,802]&&$r['source']==='company_default_inherited'&&!$r['checkout_authorized'],'explicit stored company policy only fills unassigned tour');
ck($c::resolve(11)['effective_tier_ids']===[803]&&$c::resolve(13)['effective_tier_ids']===[],'explicit known and unknown operator assignments override defaults');
$r=$c::operationalAssignments();ck($query['posts_per_page']===-1&&$query['tax_query'][0]['include_children']===false&&$r['published_package_tours']===3&&$lang==='fr','complete exact package census restores language');
$main_id=11;$jet=null;
ck(!$a::parent_object_context_required(),'absent JetEngine has no nested context');
$jet=(object)['listings'=>(object)['data'=>new class{public $current;function get_current_object(){return $this->current;}}]];
$jet->listings->data->current=new WP_Post(11);ck(!$a::parent_object_context_required(),'main queried post retains native rendering');
$jet->listings->data->current=new WP_Post(12);ck($a::parent_object_context_required(),'nested post context preserved for legacy consumer');
$jet->listings->data->current=new WP_Term(801,'fixture');ck($a::parent_object_context_required(),'nested term context preserved');
$jet->listings->data->current=null;ck(!$a::parent_object_context_required(),'missing current object does not invent context');
ck(count($hooks)===$before,'compatibility predicate installs no rendering hooks');
echo "PASS $n assertions\n";
