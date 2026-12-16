<?php
/** Isolated native destination projection regression, no WordPress writes. */
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
function add_action(...$args){if($args[0]==='jet-engine/query-builder/query/after-query-setup')$GLOBALS['home_hook']=$args[1];}
function wp_parse_id_list($v){return array_map('intval',(array)$v);}
function add_filter(...$args){}
function apply_filters($name,$value,...$args){return $name==='wpml_object_id'&&isset($GLOBALS['mapped_term'])?$GLOBALS['mapped_term']:$value;}
function get_current_blog_id(){return $GLOBALS['blog_id']??1;}
function get_locale(){return 'fr_FR';}
function absint($v){return abs((int)$v);}
function wp_json_encode($v){return json_encode($v);}
function get_option($key,$default=[]){return $GLOBALS['options'][$key]??$default;}
$options=['destination-activation'=>['active_countries'=>[998,901,999]],'service-activation'=>['active_services'=>['tours']]];
function get_post_type($id){return 'elementor_library';}
function get_post_status($id){return 'draft';}
function get_posts($args){return $GLOBALS['candidates'];}
function get_post_meta($id,$key,$single){return $key==='_elementor_template_type'?'section':json_encode([$GLOBALS['panel']]);}
function metadata_exists($type,$id,$key){return get_term_meta($id,$key,true)!=='';}
function get_term_meta($id,$key,$single){if($key==='is_public'&&isset($GLOBALS['visibility'][$id]))return $GLOBALS['visibility'][$id];return ['destination_type'=>in_array($id,[901,998,999],true)?'country':'city','is_public'=>'1','destination_public_status'=>'1','is_featured'=>'1','featured_image'=>'https://example.invalid/img.jpg'][$key]??'';}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function esc_url_raw($url){return $url;}
function esc_sql($v){return $v;}
if(($argv[1]??'')!=='portable'){function service_activation_enabled($owner){return $owner==='tours';}}
function service_channel_allowed($owner,$channel){return $channel==='standalone';}
if(($argv[1]??'')!=='portable'){function destinations_activation_allowed($id){return true;}}
function get_term_link($term){return 'https://example.invalid/'.$term->term_id;}
function is_wp_error($v){return false;}
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function sanitize_html_class($v){return $v;}
function product_navigation_tag_markup($name,$settings){return $name.':'.$settings['country_id'];}
class WP_Term {
 public $term_id,$parent,$name,$taxonomy='destinations';
 static function get_instance($id){global $parents;if(!array_key_exists($id,$parents))return null;$t=new self;$t->term_id=$id;$t->parent=$parents[$id];$t->name='Term '.$id;$t->taxonomy=$GLOBALS['taxonomies'][$id]??'destinations';return $t;}
}
$parents=[901=>0,998=>0,997=>998,999=>0];
for($id=902;$id<=936;$id++)$parents[$id]=$id-1;
for($id=1000;$id<1026;$id++){$parents[$id]=901;$parents[$id+100]= $id;}
$parents[2000]=2001;$parents[2001]=2000;
$wpdb=new class {
 public $posts='posts',$postmeta='postmeta',$term_relationships='rel',$term_taxonomy='tt',$terms='terms',$prefix='wp_';
 function prepare($s,...$args){return $s;}
 function get_results($sql,$mode=null){
  global $parents;
  if(str_contains($sql,'icl_translations'))throw new RuntimeException('Unexpected WPML dependency');
  if(str_contains($sql,'product_id')){
   $out=[];foreach(array_merge([936,2000,999,997],range(1100,1125)) as $id)$out[]=(object)['product_id'=>$id,'post_type'=>'tours-and-activities','term_id'=>$id];return $out;
  }
  $out=[];foreach($parents as $id=>$parent)$out[]=['term_id'=>$id,'parent'=>$parent];return $out;
 }
};
$grid=['id'=>'newgrid','widgetType'=>'jet-listing-grid','settings'=>['_css_classes'=>'navigation-editor-grid','listing_id'=>9981,'posts_num'=>17]];
$panel=['id'=>'root','elType'=>'container','elements'=>[['id'=>'tabs','widgetType'=>'nested-tabs','settings'=>['tabs'=>[['_id'=>'tab1']]],'elements'=>[['id'=>'country','settings'=>['country_source_id'=>901],'elements'=>[$grid]]]]]];
$candidates=($argv[1]??'')==='ambiguous'?[711,712]:[711];
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/presentation/product-navigation-native-destinations.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
if(count($candidates)>1){check(native_destination_source_id()===0,'ambiguous source rejected');exit;}
check(native_destination_source_language()==='fr','locale without WPML');
check(native_destination_is_menu(['id'=>'arbitrary','widgetType'=>'mega-menu','settings'=>['_css_classes'=>'other product-native-navigation']]),'dynamic widget identity');
check(!native_destination_is_menu(['widgetType'=>'mega-menu','settings'=>['_css_classes'=>'not-product-native-navigation']]),'unrelated widget excluded');
check(native_destination_source_id()===711,'unique source discovery');
check(isset(native_destination_listing_ids()[9981]),'dynamic listing identity');
check(count(native_destinations_eligible_children(901,'fr'))===27,'wide hierarchy');
check(isset(native_destinations_sale_term_index('fr')[936]),'deep sale inheritance');
check(!isset(native_destinations_sale_term_index('fr')[2000]),'cyclic sale path rejected');
$tree=native_destinations_deep_subtabs($grid,901,'fr');
check(count($tree['elements'])===27,'wide native tabs');
check($tree['elements'][0]['elements'][0]['settings']['posts_num']===17,'authored listing limit');
check(native_destinations_deep_subtabs($grid,901,'fr',1,[901=>true])===null,'render cycle guard');
$cursor=$tree;$depth=0;while(isset($cursor['elements'][0]['elements'][1])){$depth++;$cursor=$cursor['elements'][0]['elements'][1];}
check($depth>30,'deep native tabs');
check(count(native_destination_approved('fr'))===2,'two eligible countries');
check(isset(native_destinations_sale_term_index('fr')[999]),'direct country sale without children');
check(array_column(native_destination_approved('fr'),'id')===[901,998],'exclude sold but childless country and rank by service demand');
$hook=$GLOBALS['home_hook'];
$q=(object)['query_type'=>'terms','query_id'=>'mad4b_home_active_countries','final_query'=>['taxonomy'=>['destinations']]];
$hook($q);
check($q->final_query['include']===[901,998]&&$q->final_query['orderby']==='include','Home shares menu eligibility and rank');
$q->final_query=['taxonomy'=>['destinations'],'include'=>[999]];
$hook($q);check($q->final_query['include']===[0],'empty intersection remains empty');
$q->query_id='other-query';$q->final_query=['taxonomy'=>['destinations'],'include'=>[999]];
$hook($q);check($q->final_query['include']===[999],'unrelated query unchanged');

$GLOBALS['parents'][3000]=0;
$GLOBALS['taxonomies'][3000]='category';
check(native_destination_translation_id(3000,'es')===0,'reject non-destination source identity');
$GLOBALS['mapped_term']=3000;
check(native_destination_translation_id(901,'es')===0,'reject non-destination translation identity');
$GLOBALS['mapped_term']=999999;
check(native_destination_translation_id(901,'it')===0,'reject nonexistent translation identity');
unset($GLOBALS['mapped_term']);
$GLOBALS['blog_id']=2;
check(native_destination_translation_id(901,'es')===901,'translation memo isolated by blog');
$GLOBALS['blog_id']=1;

if(($argv[1]??'')==='portable'){
 check(native_destination_activation_visible(936),'portable deep ancestry');
 check(!native_destination_activation_visible(2000),'portable cycle denied');
 $GLOBALS['visibility'][910]='0';
 check(!native_destination_activation_visible(936),'portable disabled ancestor denied');
 unset($GLOBALS['visibility'][910]);
 check(native_destination_service_enabled('tours')&&!native_destination_service_enabled('properties'),'explicit local services only');
 $GLOBALS['options']['service-activation']=[];
 check(!native_destination_service_enabled('tours'),'missing service activation denied');
 $GLOBALS['options']['destination-activation']=[];
 check(!native_destination_activation_visible(936),'missing country activation denied');
 check(!function_exists('destinations_activation_allowed')&&!function_exists('service_activation_enabled'),'legacy global APIs not fabricated');
}
