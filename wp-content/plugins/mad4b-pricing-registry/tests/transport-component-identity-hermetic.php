<?php
define('ABSPATH','/fixture/');define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
class WP_Term {function __construct(public int $term_id,public string $slug,public int $parent=0,public string $taxonomy='transportation-types'){}}
function wp_get_environment_type(){return 'staging';}
function add_action(...$a){} function add_filter(...$a){}
function get_post_type($id){return isset($GLOBALS['layouts'][$id])?($id===800?'jet-engine':'elementor_library'):(isset($GLOBALS['posts'][$id])?'transportations':'post');}
function get_post_status($id){return isset($GLOBALS['layouts'][$id])?'publish':($GLOBALS['posts'][$id]['status']??'draft');}
function get_post_meta($id,$key,$single=true){return $key==='_elementor_data'&&isset($GLOBALS['layouts'][$id])?json_encode($GLOBALS['layouts'][$id]):($GLOBALS['posts'][$id][$key]??'');}
function get_term($id,$tax){return $GLOBALS['terms'][$id]??null;}
function get_term_by($field,$slug,$tax){foreach($GLOBALS['terms'] as $t)if($t->slug===$slug&&$t->taxonomy===$tax)return $t;return false;}
function get_posts($a){return array_values(array_filter(array_keys($GLOBALS['layouts']??[]),static fn($id)=>$id!==800));}
function has_term($id,$tax,$post){return in_array($id,$GLOBALS['posts'][$post]['assigned']??[],true);}
function apply_filters($tag,$value,...$args){
 if($tag==='wpml_element_language_code')return $GLOBALS['posts'][$args[0]['element_id']]['lang']??'en';
 if($tag==='wpml_object_id')return $GLOBALS['map'][$args[2]][$value]??$value;
 return $value;
}
function service_channel_allowed($type,$channel){return $GLOBALS['channel']??true;}
class FixtureQueryManager {static function instance(){return new self;} function get_query_by_id($id){return $GLOBALS['queries'][$id]??null;}}
class_alias(FixtureQueryManager::class,'Jet_Engine\\Query_Builder\\Manager');
require dirname(__DIR__,2).'/mad4b-commerce/legacy-mu-tree/shared-product-core/adapters/presentation-transport-context-v1.php';
require dirname(__DIR__).'/includes/transport-tour-component-eligibility.php';
$c=Shared_Product_Presentation_Transport_Context_v1::class;
$e=MAD4B_Transport_Tour_Component_Eligibility_V1::class;
function ck($v,$label){if(!$v)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$terms=[900=>new WP_Term(900,'street-transport'),901=>new WP_Term(901,'private-car',900),910=>new WP_Term(910,'train'),911=>new WP_Term(911,'talgo',910),920=>new WP_Term(920,'air-transport'),921=>new WP_Term(921,'domestic-flight',920),950=>new WP_Term(950,'tren'),951=>new WP_Term(951,'talgo-es',950),568=>new WP_Term(568,'unrelated')];
$map=['en'=>[950=>910,951=>911],'es'=>[910=>950,911=>951]];
$common=['status'=>'publish','trans_available_status'=>'1','trans_use_in_tour_rate_generation'=>'1','lang'=>'en'];
$posts=[1=>$common+['trans_mode'=>'900','trans_type'=>'901','assigned'=>[900,901]],2=>array_replace($common,['lang'=>'es','trans_mode'=>'950','trans_type'=>'911','assigned'=>[950,951]]),3=>$common+['trans_mode'=>'568','trans_type'=>'901','assigned'=>[900,901]],4=>$common+['trans_mode'=>'','trans_type'=>'921','assigned'=>[920,921]],5=>$common+['trans_mode'=>'900','trans_type'=>'901','assigned'=>[900,901,910]]];
ck($c::categories()['vehicles']['mode_term']===900&&$c::categories()['train']['mode_term']===910,'native mode roots resolved on tenant');
ck($c::mode_identity(1,'vehicles')['ok']&&$e::eligible(1),'road component qualifies through original owner');
ck($c::mode_identity(2,'train')['ok']&&$e::eligible(2),'translated mode accepted only with canonical identity and assigned subtype');
ck(!$e::eligible(3)&&!$c::mode_identity(3,'vehicles')['ok'],'historical numeric ID cannot override native taxonomy');
ck($e::eligible(4),'original taxonomy-only identity used where saved mode absent');
$posts[5]['trans_mode']='';ck(!$e::eligible(5)&&in_array('ambiguous_transport_mode',$e::inspection(5)['reason_codes'],true),'multiple roots fail closed');
$posts[1]['trans_available_status']='0';ck(!$e::eligible(1),'availability gate preserved');$posts[1]['trans_available_status']='1';
$posts[1]['trans_use_in_tour_rate_generation']='0';ck(!$e::eligible(1),'opt-in gate preserved');$posts[1]['trans_use_in_tour_rate_generation']='1';
$channel=false;ck(!$e::eligible(1),'channel gate preserved');$channel=true;
$posts[1]['trans_mode']=['900'];ck(!$e::eligible(1),'malformed cached ID refused');$posts[1]['trans_mode']='900';
$posts[1]['assigned']=[900,911];ck(!$e::eligible(1),'wrong subtype rejected by native owner');$posts[1]['assigned']=[900,901];
$terms[900]->parent=910;ck(!$e::eligible(1),'nonroot mode refused');$terms[900]->parent=0;
$r=$e::inspection(1);ck(!$r['rate_approved']&&!$r['stock_verified']&&!$r['checkout_authorized'],'component eligibility never confers sale authority');

$scenario=$argv[1]??'valid';
$layouts=[700=>[],800=>[]];$queries=[];
foreach(['vehicles'=>[400,900],'train'=>[401,910],'air'=>[402,920]] as $category=>[$qid,$mode]){
 $layouts[700][]=['widgetType'=>'jet-listing-grid','id'=>'widget-'.$category,'settings'=>[
  '_element_id'=>'tours_related_transportations_'.$category,'_css_classes'=>'booking-component-'.$category,
  'lisitng_id'=>'800','custom_query_id'=>(string)$qid,'custom_query'=>'yes']];
 $layouts[800][]=['elType'=>'container','settings'=>['jedv_enabled'=>'yes','jedv_conditions'=>[
  ['jedv_condition'=>'post-has-terms','terms_taxonomy'=>'transportation-types','jedv_value'=>(string)$mode]]]];
 $queries[$qid]=(object)['id'=>$qid,'query_type'=>'posts','query'=>[
  'post_type'=>['transportations'],'post_status'=>['publish'],'meta_query_relation'=>'and','meta_query'=>[
   ['key'=>'trans_mode','compare'=>'=','value'=>(string)$mode],['key'=>'trans_available_status','compare'=>'=','value'=>'1']]]];
}
if($scenario==='wrong-query')$queries[400]->query['meta_query'][0]['value']='568';
if($scenario==='duplicate')$layouts[701]=[$layouts[700][0]];
if($scenario==='wrong-visibility')$layouts[800][0]['settings']['jedv_conditions'][0]['jedv_value']='568';
if($scenario==='disabled-query')$layouts[700][0]['settings']['custom_query']='';
if($scenario==='translation-conflict'){
 $layouts[701]=[$layouts[700][0]];$layouts[701][0]['settings']['custom_query_id']='999';$map['en'][701]=700;
}
if($scenario==='translation-equivalent'){$layouts[701]=[$layouts[700][0]];$map['en'][701]=700;}
$binding=$c::binding('vehicles');
if(in_array($scenario,['valid','translation-equivalent'],true)){
 ck($binding['ok']&&$binding['template_id']===700&&$binding['listing_id']===800&&$binding['query_id']===400&&$binding['widget_id']==='widget-vehicles','actual binding discovers local template, listing, widget and query IDs');
 ck($c::query_binding(400)['recognized']&&$c::query_binding(400)['category']==='vehicles','query bound to semantic slot');
 $items=[['ID'=>1],['ID'=>2]];
 ck($e::filter_tour_query_items($items,$queries[400])===[['ID'=>1]],'only eligible category returned for discovered query');
 ck($e::filter_tour_query_items($items,(object)['id'=>258,'query_type'=>'posts'])===$items,'unrelated historical query ID left alone');
}else{
 ck(!$binding['ok'],'invalid or ambiguous native binding refused: '.$scenario);
 ck($c::query_binding(400)['recognized']&&!$c::query_binding(400)['ok'],'recognized invalid binding not accepted');
 ck($e::filter_tour_query_items([['ID'=>1]],$queries[400])===[],'recognized invalid native query fails closed');
}
