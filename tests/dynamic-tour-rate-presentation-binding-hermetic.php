<?php
namespace Jet_Engine\Query_Builder {
 class Manager {
  static function instance(){return new self();}
  function get_query_by_id($id){
   if($id==='tour_rate_single_tour')return $GLOBALS['visibility']??null;
   return in_array((int)$id,[310,311,912],true)?(object)['id'=>(int)$id,'query_id'=>'tour_rates','query_type'=>'posts']:null;
  }
 }
}
namespace BookingExperience {
 function tour_stay_rate_plan($id){return $GLOBALS['stay_plans'][$id]??[];}
}
namespace {
define('ABSPATH',__DIR__.'/');
define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
define('SHARED_PRODUCT_LAB_ONLY',true);
class WP_Post {public $ID=19,$post_status='publish',$post_type='tours-and-activities';}
function wp_get_environment_type(){return 'local';}
function add_filter($name,$fn,$priority=10,$args=1){$GLOBALS['hooks'][$name][$priority]=$fn;}
function add_action(...$args){}
function add_shortcode($tag,$cb){$GLOBALS["shortcodes"][$tag]=$cb;}
function esc_html__($s,$d){return esc_html($s);}
function get_post_type($id){return $GLOBALS['types'][$id]??false;}
function get_post_status($id){return $GLOBALS['statuses'][$id]??'publish';}
function get_post_meta($id,$key,$single){
 if(isset($GLOBALS['rate_meta'][$id][$key]))return $GLOBALS['rate_meta'][$id][$key];
 return $key==='_elementor_data'?json_encode($GLOBALS['trees'][$id]??[]):'Accordion';
}
define('DAY_IN_SECONDS',86400);
function wp_doing_ajax(){return $GLOBALS['ajax']??true;}
function wp_parse_url($v){return parse_url($v);}
function home_url($p='/'){return 'https://example.test'.$p;}
function url_to_postid($v){return $v==='https://example.test/tour/'?19:0;}
function wp_get_referer(){return 'https://example.test/tour/';}
function get_queried_object_id(){return 19;}
function shared_product_rate_facet_tour_id(){return 19;}
function term_exists($id,$taxonomy){return $id===77&&in_array($taxonomy,['package_levels','season'],true);}
function do_action(...$args){}
function jet_smart_filters(){
 return (object)['data'=>new class {function get_request(){return $GLOBALS['signed_request'];}},
 'render'=>new class {
  function prepare_provider_settings_for_signature($s,$provider){return $s;}
  function create_signature($s){return hash('sha256',json_encode($s));}
 }];
}
function wp_unslash($v){return $v;}
function absint($v){return abs((int)$v);}

function get_posts($args){$GLOBALS['discovery_calls']=($GLOBALS['discovery_calls']??0)+1;return ($args['post_type']??'')==='tour-rates'?[99]:array_keys($GLOBALS['trees']);}
function apply_filters($name,$value,...$args){return $name==='wpml_post_language_details'?['language_code'=>$GLOBALS['languages'][$args[0]]??'en']:($name==='wpml_current_language'?($GLOBALS['current_language']??'en'):$value);}
function get_woocommerce_currency(){return 'USD';}
function sanitize_text_field($s){return $s;}
function get_option($name,$default=[]){return $GLOBALS['named_options'][$name]??($GLOBALS['options']??$default);}
function mad4b_is_main_tour_singular(){return true;}
function get_the_ID(){return $GLOBALS['current_rate']??99;}
function shared_product_eligible_tour_rate_ids($parent){return $parent===19?($GLOBALS['eligible_ids']??[99]):[];}
function esc_attr($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function get_term($id,$tax){return null;}
function sanitize_title($v){return strtolower($v);}

function add_submenu_page(...$args){}
function did_action($hook){return $hook==='wp'&&($GLOBALS['wp_ready']??false)?1:0;}
function is_user_logged_in(){return $GLOBALS['logged_in']??false;}
function is_preview(){return $GLOBALS['preview']??false;}
function is_customize_preview(){return false;}
function get_current_blog_id(){return $GLOBALS['blog_id']??1;}
function is_admin(){return $GLOBALS['admin']??false;}
function shared_presentation_primary_tour_post_v1(){return new WP_Post;}
function shared_lab_tour_price_resolve($id){return ['status'=>'available','source'=>$GLOBALS['source']??'tour-rates','period'=>$GLOBALS['period']??'current','best'=>['rate_id'=>$GLOBALS['best_id']??99]];}
function is_wp_error($x){return false;}
function grid($provider,$listing,$query,$id){return ['id'=>$id,'elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>$provider,'lisitng_id'=>$listing,'custom_query_id'=>$query,'custom_query'=>'yes'],'elements'=>[]];}
function tree($container,$a,$g,$q){return [['id'=>'outer','elType'=>'container','elements'=>[['id'=>$container,'elType'=>'container','elements'=>[grid('tour_rates_accordion',$a,$q,'acc'),grid('tour_rates',$g,$q,'grid')]]]]];}
function check($condition,$label){if(!$condition)throw new \RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__);
$base=$root.'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/adapters';
if(($argv[1]??'')==='package')$base=$root.'/packages/mad4b-shared-product-core/mu-plugins/shared-product-core/adapters';
require $base.'/presentation-compatibility-manifest-v1.php';
require $base.'/presentation-context-v1.php';
$GLOBALS['types']=[19=>'tours-and-activities',43610=>'elementor_library',48317=>'elementor_library',783=>'elementor_library',43976=>'jet-engine',43582=>'jet-engine',56197=>'jet-engine',46193=>'jet-engine'];
$GLOBALS['trees']=[43610=>tree('local-container',43976,43582,311)];
$c='Shared_Tour_Rate_Presentation_Binding_v1';
$b=$c::template(43610);
check($b['container_id']==='local-container'&&$b['bindings']['accordion']['listing_id']===43976&&$b['bindings']['grid']['query_id']===311,'local IDs and container discovered');
check(Shared_Product_Presentation_Context_v1::inspect(19)['binding']['template_id']===43610,'inspect uses native local descriptor');
$hook=$GLOBALS['hooks']['elementor/frontend/builder_content_data'][185];
$raw=$GLOBALS['trees'][43610];$nodes=$hook($raw,43610);
check(count($nodes[0]['elements'][0]['elements'])===3&&$nodes[0]['elements'][0]['elements'][2]['settings']['shortcode']==='[shared_tour_included_bundle_label]','rates preserves native grids and adds bundle label');
$GLOBALS['source']='simple';$nodes=$hook($raw,43610);
check(count($nodes[0]['elements'][0]['elements'])===1&&$nodes[0]['elements'][0]['elements'][0]['settings']['shortcode']==='[etg_dynamic_tour_price]','direct projects into discovered container');
check($GLOBALS['trees'][43610]===$raw,'saved tree unchanged');
$GLOBALS['trees'][48317]=tree('central-container',56197,46193,310);
check($c::for_tour(19,'grid')===null,'ambiguous locale refuses binding');
$GLOBALS['languages'][48317]='fr';
check($c::for_tour(19,'grid')['template_id']===43610,'locale selection is local');
$GLOBALS['languages'][19]='de';
check($c::for_tour(19,'grid')===null,'missing locale not guessed');
$GLOBALS['languages'][19]='en';
$bad=$raw;$bad[0]['elements'][0]['elements'][0]['settings']['_element_id']='tour_rates';
$GLOBALS['trees'][43610]=$bad;
check($c::template(43610)===null&&$hook($bad,43610)===$bad,'duplicate provider remains unchanged');
$GLOBALS['trees'][43610]=$raw;
$GLOBALS['statuses'][43976]='draft';
check($c::template(43610)===null,'unpublished listing rejected');
unset($GLOBALS['statuses'][43976]);
$bad=$raw;$bad[0]['elements'][0]['elements'][0]['settings']['custom_query_id']='9999';$GLOBALS['trees'][43610]=$bad;
check($c::template(43610)===null,'unknown query rejected');
$GLOBALS['trees'][43610]=$raw;
$ambiguous=$raw;$ambiguous[]=$raw[0];
check($hook($ambiguous,43610)===$ambiguous,'duplicate rendered container unchanged');
$GLOBALS['options']=['shared_tour_presentation_mode'=>'native'];
check($hook($raw,43610)===$raw,'native mode untouched');
unset($GLOBALS['options']);$GLOBALS['admin']=true;
check($hook($raw,43610)===$raw,'admin mode untouched');
unset($GLOBALS['admin']);
require $base.'/presentation-query-consumer-registry-v1.php';
$registry=$GLOBALS['hooks']['shared_presentation_registry_v2'][20];
$GLOBALS['visibility']=(object)['id'=>913,'query_id'=>'tour_rate_single_tour','query_type'=>'posts','query'=>['post_type'=>['tour-rates']]];
$r=$registry([]);
check($r['tours.rates.options']['query_id']===311&&$r['tours.rates.options']['listing_id']===43582,'registry uses native grid binding');
check($r['tours.rates.accordion']['listing_id']===43976&&$r['tours.rates.accordion']['query_id']===311,'registry uses native accordion binding');
check($r['tours.rates.availability']['query_id']===913,'availability retains independent query');
check($registry(['tours.rates.options'=>['owned'=>true]])['tours.rates.options']===['owned'=>true],'registry retains existing owner');
$GLOBALS['visibility']->query=['post_type'=>['post']];
check(!isset($registry([])['tours.rates.availability']),'foreign visibility query rejected');
check($c::matches_listing_query((object)['id'=>311,'query_id'=>'tour_rates','query_type'=>'posts'],'en'),'date facet accepts local query');
check(!$c::matches_listing_query((object)['id'=>310,'query_id'=>'tour_rates','query_type'=>'posts'],'en'),'date facet rejects foreign ID');
check(!$c::matches_listing_query((object)['id'=>311,'query_id'=>'other','query_type'=>'posts'],'en'),'date facet rejects foreign query slug');
$GLOBALS['trees'][43610][0]['elements'][0]['elements'][0]['settings']['_element_id']='tour_rates';
check(!isset($registry([])['tours.rates.options'])&&!$c::matches_listing_query((object)['id'=>311,'query_id'=>'tour_rates','query_type'=>'posts'],'en'),'duplicate provider cannot advertise or qualify query');
$GLOBALS['trees'][43610]=$raw;
$GLOBALS['types'][99]='tour-rates';$GLOBALS['types'][100]='tour-rates';
$GLOBALS['rate_meta']=[
 99=>['related_tour_id'=>19,'tour_rate_start_date'=>strtotime('2026-10-01 UTC'),'tour_rate_end_date'=>strtotime('2027-04-30 UTC')],
 100=>['related_tour_id'=>19,'tour_rate_start_date'=>strtotime('2026-05-01 UTC'),'tour_rate_end_date'=>strtotime('2026-09-30 UTC')]
];
require $base.'/presentation-tour-rate-date-facet-v1.php';
$date_hook=$GLOBALS['hooks']['jet-engine/query-builder/types/posts-query/args'][55];
$_POST=['action'=>'jet_smart_filters','provider'=>'jet-engine/tour_rates_accordion','query'=>['_meta_query_advanced_date__any__tour_rate_start_date__tour_rate_end_date|date'=>'2026.12.14-2026.12.15']];
$args=['post__in'=>[99,100]];
check($date_hook($args,(object)['id'=>311,'query_id'=>'tour_rates','query_type'=>'posts'])['post__in']===[99],'date hook intersects eligible local Rates');
check($date_hook($args,(object)['id'=>310,'query_id'=>'tour_rates','query_type'=>'posts'])===$args,'date hook leaves foreign query unchanged');
$signed=['queried_id'=>19,'custom_query_id'=>311,'lisitng_id'=>43976,'_element_id'=>'tour_rates_accordion'];
$make_request=static function($s){$s['jsf_signature']=hash('sha256',json_encode($s));return ['action'=>'jet_smart_filters','provider'=>'jet-engine/tour_rates_accordion','settings'=>$s];};
$ref='https://example.test/tour/';
$ctx=Shared_Product_Presentation_Context_v1::resolve_referer(19,$ref,'example.test');
check($ctx['ok']&&$ctx['query_id']===311,'referer returns local query identity');
check(!Shared_Product_Presentation_Context_v1::resolve_referer(19,'https://foreign.test/tour/','example.test')['ok'],'foreign referer rejected');
$GLOBALS['signed_request']=$make_request($signed);
$_REQUEST=['action'=>'jet_smart_filters'];$_SERVER['HTTP_HOST']='example.test';
require $base.'/tour-rate-ajax-context.php';
$ajax=$GLOBALS['hooks']['jet-engine/query-builder/types/posts-query/args'][25];
$q=(object)['id'=>311,'query_id'=>'tour_rates','query_type'=>'posts'];
$original=['meta_query'=>[['key'=>'related_tour_id','value'=>'0']]];
check($ajax($original,$q)['queried_object_id']===19,'signed AJAX restores verified parent for local query');
check($ajax($original,(object)['id'=>310,'query_id'=>'tour_rates'])===$original,'AJAX rejects foreign executed query');
$GLOBALS['signed_request']=$make_request(array_replace($signed,['custom_query_id'=>310]));
check($ajax($original,$q)===$original,'AJAX rejects foreign signed query identity');
$GLOBALS['signed_request']=$make_request($signed);$GLOBALS['signed_request']['settings']['jsf_signature']='invalid';
check($ajax($original,$q)===$original,'AJAX rejects invalid signature');
if(($argv[1]??'')!=='package'){
 require $root.'/wp-content/plugins/mad4b-commerce/modules/commerce/096-verified-tour-render-context.php';
 $cls='Shared_Product_Verified_Tour_Render_Context_v1';
 check($cls::resolve($make_request($signed),$ref,'example.test')['query_id']===311,'native signed renderer accepts local query');
 check($cls::resolve($make_request(array_replace($signed,['custom_query_id'=>310])),$ref,'example.test')===null,'native signed renderer rejects foreign query');
}
$GLOBALS['ajax']=false;
$_GET=['jsf'=>'jet-engine:tour_rates'];$_REQUEST=$_GET+['_meta_query_related_package_term_id'=>'77','_tax_query_season'=>'77'];
require $base.'/tour-rate-filter-url-context.php';
$package=$GLOBALS['hooks']['jet-engine/query-builder/types/posts-query/args'][25];
check(($package([],$q)['meta_query'][0]['value']??null)==='77','package URL uses native local query');
check($package([],(object)['id'=>310,'query_id'=>'tour_rates','query_type'=>'posts'])===[],'package URL rejects foreign query');
require $base.'/tour-rate-season-url-context.php';
$season=$GLOBALS['hooks']['jet-engine/query-builder/types/posts-query/args'][25];
check(($season([],$q)['tax_query'][0]['terms']??null)===[77],'season URL uses native local query');
check($season([],(object)['id'=>310,'query_id'=>'tour_rates','query_type'=>'posts'])===[],'season URL rejects foreign query');
if(($argv[1]??'')!=='package'){
 require $root.'/wp-content/plugins/mad4b-commerce/modules/compat/tour-rate-language-policy.php';
 $policy='MAD4B_Tour_Rate_Language_Policy_V1';
 $GLOBALS['named_options']=['icl_sitepress_settings'=>['custom_posts_sync_option'=>['tour-rates'=>0]]];
 $GLOBALS['visibility']=(object)['id'=>913,'query_id'=>'tour_rate_single_tour','query_type'=>'posts','query'=>['post_type'=>['tour-rates']]];
 $args=['post_type'=>'tour-rates','meta_query'=>[['key'=>'related_tour_id','value'=>'0']],'post__in'=>[99]];
 check($policy::restrict_query($args,$q)['meta_query'][0]['value']==='19','language policy uses local query');
 check($policy::restrict_query($args,(object)['id'=>310,'query_id'=>'tour_rates','query_type'=>'posts'])===$args,'language policy ignores foreign query');
 check($policy::restrict_query($args,$GLOBALS['visibility'])['meta_query'][0]['value']==='19','language policy recognizes independent local availability query');
 check($policy::restrict_query($args,(object)['id'=>313,'query_id'=>'tour_rate_single_tour','query_type'=>'posts'])===$args,'language policy rejects foreign availability query');
 $marked=$raw;
 foreach($marked[0]['elements'][0]['elements'] as &$widget){
  $widget['settings']['_css_classes']='keep mad4b-wpml-needs-translation';
  $widget['settings']['jedv_enabled']='yes';
  $widget['settings']['jedv_conditions']=[['example'=>'original']];
 }unset($widget);
 $visible=$policy::rate_archive_visibility($marked,43610);
 $acc=$visible[0]['elements'][0]['elements'][0];
 check($acc['settings']['_css_classes']==='keep'&&$acc['settings']['jedv_enabled']==='','language fallback recognizes local accordion widget');
 check($visible[0]['elements'][0]['elements'][1]===$marked[0]['elements'][0]['elements'][1],'language policy preserves non-selected grid');
 check($policy::rate_archive_visibility($marked,783)===$marked,'language policy preserves unrelated template');
 $dup=$marked;$dup[0]['elements'][0]['elements'][]=$dup[0]['elements'][0]['elements'][0];
 check($policy::rate_archive_visibility($dup,43610)===$dup,'language policy rejects duplicate rendered consumer');
 check($GLOBALS['trees'][43610]===$raw,'language policy leaves authored data unchanged');
}
$GLOBALS['ajax']=true;
$_REQUEST=['action'=>'jet_smart_filters'];
$GLOBALS['signed_request']=$make_request($signed);
require $base.'/rate-selection-actions.php';
check(str_contains(shared_product_rate_selection_actions_markup(),'data-rate-booking-rate-id="99"'),'local signed accordion rate renders selection');
$GLOBALS['signed_request']=$make_request(array_replace($signed,['custom_query_id'=>310]));
check(shared_product_rate_selection_actions_markup()==='','selection rejects foreign signed query');
$GLOBALS['signed_request']=$make_request($signed);
$GLOBALS['eligible_ids']=[];
check(shared_product_rate_selection_actions_markup()==='','selection rejects ineligible rate');
$GLOBALS['eligible_ids']=[99];
$GLOBALS['rate_meta'][99]['related_tour_id']=71;
check(shared_product_rate_selection_actions_markup()==='','selection rejects foreign parent');
$GLOBALS['rate_meta'][99]['related_tour_id']=19;
$GLOBALS['signed_request']['settings']['jsf_signature']='invalid';
check(shared_product_rate_selection_actions_markup()==='','selection rejects invalid signature');
$css=file_get_contents($base.'/rate-actions-styles.php');
check(!preg_match('/\.elementor-(?:46193|57381)\b|\.elementor-element-f4afb2e\b/',$css),'rate CSS has no reference listing or date element IDs');
check(str_contains($css,':where(#tour_rates,#tour_rates_accordion)')&&str_contains($css,'.tour-rate-period-row'),'rate CSS uses authored provider and date identities');
$GLOBALS['source']='tour-rates';$GLOBALS['eligible_ids']=[99];
$GLOBALS['rate_meta'][99]['related_tour_id']=19;
$GLOBALS['rate_meta'][99]['stop_sale']='';
$GLOBALS['stay_plans'][99]=['mode'=>'simple_or','price_policy'=>'included','properties'=>[7]];
$bundle=$GLOBALS['shortcodes']['shared_tour_included_bundle_label'];
check(str_contains($bundle(),'Accommodation included'),'bundle uses unified current eligible rate');
$GLOBALS['period']='upcoming';
check($bundle()==='','upcoming price cannot promise current inclusions');
$GLOBALS['period']='current';$GLOBALS['best_id']=100;
check($bundle()==='','foreign best rate cannot promise inclusions');
$GLOBALS['best_id']=99;$GLOBALS['eligible_ids']=[99,100];
$GLOBALS['rate_meta'][100]['related_tour_id']=19;
$GLOBALS['rate_meta'][100]['stop_sale']='';
check($bundle()==='','multiple commercial alternatives suppress global inclusions');
$GLOBALS['eligible_ids']=[99];$GLOBALS['source']='simple';
check($bundle()==='','direct price cannot promise rate inclusions');
$GLOBALS['source']='tour-rates';$GLOBALS['rate_meta'][99]['stop_sale']='1';
check($bundle()==='','stopped rate suppresses inclusion claim');
if(($argv[1]??'')!=='package'){
// Public render discovery scans once for both presentations, never across
// a different site/language context or admin/POST/AJAX execution.
$GLOBALS['ajax']=false;$GLOBALS['wp_ready']=true;$_SERVER['REQUEST_METHOD']='GET';
$GLOBALS['discovery_calls']=0;
check($c::for_language('en','grid')['template_id']===43610,'public grid binding');
check($c::for_language('en','accordion')['listing_id']===43976,'public accordion binding');
check($GLOBALS['discovery_calls']===1,'public GET shares discovery across modes');
check($c::for_language('fr','grid')['template_id']===48317&&$GLOBALS['discovery_calls']===2,'locale partition');
$GLOBALS['current_language']='fr';
check($c::for_language('en','grid')['template_id']===43610&&$GLOBALS['discovery_calls']===3,'active WPML context partition');
$GLOBALS['blog_id']=2;
check($c::for_language('en','grid')['template_id']===43610&&$GLOBALS['discovery_calls']===4,'blog partition');
$GLOBALS['admin']=true;
$c::for_language('en','grid');$c::for_language('en','accordion');
check($GLOBALS['discovery_calls']===6,'admin bypasses render memo');
$GLOBALS['admin']=false;$_SERVER['REQUEST_METHOD']='POST';
$c::for_language('en','grid');$c::for_language('en','accordion');
check($GLOBALS['discovery_calls']===8,'POST bypasses render memo');
$_SERVER['REQUEST_METHOD']='GET';$GLOBALS['ajax']=true;
$c::for_language('en','grid');$c::for_language('en','accordion');
check($GLOBALS['discovery_calls']===10,'AJAX bypasses render memo');
$GLOBALS['ajax']=false;$GLOBALS['preview']=true;
$c::for_language('en','grid');$c::for_language('en','accordion');
check($GLOBALS['discovery_calls']===12,'preview bypasses render memo');
$GLOBALS['preview']=false;
}
echo "DYNAMIC_RATE_PRESENTATION: PASS\n";
}
