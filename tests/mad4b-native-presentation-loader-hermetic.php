<?php
namespace Elementor\Core\DynamicTags { class Tag {} class Data_Tag extends Tag {} }
namespace Elementor\Modules\DynamicTags { class Module {} }
namespace {
define('ABSPATH',__DIR__.'/');
define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
$case=$argv[1]??'independent';
$GLOBALS['hooks']=[]; $GLOBALS['fired']=false;
function add_action($h,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$h][$priority][]=$cb;}
function add_filter($h,$cb,$priority=10,$args=1){add_action($h,$cb,$priority,$args);}
function did_action($h){return (int)$GLOBALS['fired'];}
function jet_engine(){return (object)['options_pages'=>(object)[],'listings'=>(object)['data'=>(object)[]]];}
function __($s,$d=''){return $s;}
if($case==='navigation'){
 function service_channel_allowed($a,$b){return false;}
 class Presentation_Policy_Context_v1 {}
}
if(in_array($case,['destinations','destinations_partial','destinations_late'],true)){
 function service_activation_enabled($owner){return false;}
 function destinations_activation_allowed($id){return false;}
}
if($case==='destinations_partial'){function native_destination_source_language(){return 'en';}}
if($case==='partial'){function company_presentation_text_fields(){return [];}}
if(in_array($case,['late','destinations_late'],true))$GLOBALS['fired']=true;
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
if($case==='semantic_activity_style'){
 define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 function get_option($name,$default=[]){return $GLOBALS['style_option']??$default;}
 $GLOBALS['fixture_slugs']=[91=>'destination-activity-hero-image-card-en',92=>'destination-activity-image-description-list-card-en',93=>'destination-activity-hero-image-card-ar',94=>'destination-activity-image-description-list-card-ar',95=>'destination-explore-activities-masonry-en',96=>'unrelated-template',97=>'destination-activity-hero-image-card-fr'];
 define('ICL_SITEPRESS_VERSION','fixture');
 function get_posts($args){
  if(!isset($args['name']))return [95,96];
  $ids=array_keys($GLOBALS['fixture_slugs'],$args['name'],true);
  return !empty($GLOBALS['ambiguous'])&&$ids?[$ids[0],999]:$ids;
 }
 function get_post($id){
  if(!isset($GLOBALS['fixture_slugs'][$id])||in_array($id,$GLOBALS['missing']??[],true))return null;
  return (object)['post_name'=>$GLOBALS['fixture_slugs'][$id],'post_type'=>in_array($id,[95,96],true)?'elementor_library':'jet-engine','post_status'=>in_array($id,$GLOBALS['draft']??[],true)?'draft':'publish'];
 }
 function apply_filters($tag,$value,...$args){
  $id=$args[0]['element_id']??0;
  if($tag==='wpml_element_language_code')return ($GLOBALS['wrong_lang']??0)===$id?'de':substr($GLOBALS['fixture_slugs'][$id]??'',-2);
  return $value;
 }
 function get_post_meta($id,$key,$single){return ['source'=>'posts','post_type'=>in_array($id,$GLOBALS['legacy']??[],true)?'locations':'tours-and-activities'];}
 require $root.'/modules/operations/registry-destination-card-style.php';
 foreach(['15666'=>'hero-image','15672'=>'image-description','hero-image'=>'hero-image','image-description'=>'image-description','bad'=>'hero-image'] as $old=>$name){
  $GLOBALS['style_option']=['destination_activity_card_primary'=>$old,'destination_activity_card_alternate'=>'15666'];
  if(registry_destination_card_style()!==['primary'=>$name,'alternate'=>'none'])throw new RuntimeException('semantic style');
 }
 foreach(['en'=>[91,92],'ar'=>[93,94],'fr'=>[97]] as $lang=>$ids){
  foreach(['hero-image','image-description'] as $i=>$style){
   if(!isset($ids[$i]))continue;
   if(registry_destination_card_listing_map($lang,['primary'=>$style])!==['primary'=>$ids[$i],'alternate'=>0,'list'=>$ids[$i]])throw new RuntimeException('style listing mapping');
  }
 }
 foreach(['missing','draft','legacy'] as $key){
  $GLOBALS[$key]=[91];
  if(registry_destination_card_listing_map('en',['primary'=>'hero-image'])['primary']!==0)throw new RuntimeException('invalid listing selected');
  $GLOBALS[$key]=[];
 }
 if(registry_destination_card_document_language(95)!=='en'||registry_destination_card_document_language(96)!=='')throw new RuntimeException('document identity');
 if(registry_destination_card_listing_map('it',['primary'=>'hero-image'])['primary']!==0)throw new RuntimeException('fabricated translation');
 $GLOBALS['wrong_lang']=91;
 if(registry_destination_card_listing_map('en',['primary'=>'hero-image'])['primary']!==0)throw new RuntimeException('wrong listing language');
 $GLOBALS['wrong_lang']=95;
 if(registry_destination_card_document_language(95)!=='')throw new RuntimeException('wrong document language');
 $GLOBALS['wrong_lang']=0;$GLOBALS['ambiguous']=true;
 if(registry_destination_card_listing_map('en',['primary'=>'hero-image'])['primary']!==0)throw new RuntimeException('ambiguous listing');
 echo 'SEMANTIC_ACTIVITY_STYLE_PASS'.PHP_EOL;exit;
}
if($case==='canonical_hub_geography'){
 class WP_Error {
  public function __construct(public string $code,public string $message='',public array $data=[]){}
 }
 function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
 function sanitize_text_field($s){return $s;}
 function sanitize_textarea_field($s){return $s;}
 require $root.'/modules/authority/260-mad4b-hub-source-import.php';
 require $root.'/modules/services/272-mad4b-hub-dedup-typed.php';
 $company='tourism-almallahgroup';
 $term=['id'=>789,'slug'=>'fixture-city','parent'=>1];
 foreach(['tours-and-activities'=>'tour','properties'=>'property','transportations'=>'transportation'] as $type=>$kind){
  $row=['source_company'=>$company,'source_post_type'=>$type,'kind'=>$kind,
   'source_id'=>123,'language'=>'en','title'=>'Fixture','summary'=>'','body'=>'',
   'modified_gmt'=>'2026-11-01 00:00:00','reference_only'=>true,'may_publish'=>false,'may_checkout'=>false,
   'source_slug'=>'fixture','source_url'=>'https://tourism.almallahgroup-mg.com/fixture/',
   'source_wpml_trid'=>10,'source_text_origin'=>'post_content','source_taxonomy_refs'=>['destinations'=>[$term]],
   'source_identity_facts'=>[],'source_metadata'=>[]];
  $result=MAD4B_Hub_Source_Import_V1::validate_item($row,$company,$type);
  if(!is_array($result)||$result['source_taxonomy_refs']!==['destinations'=>[$term]])throw new RuntimeException('canonical source evidence rejected');
  $row['source_taxonomy_refs']=['location_jet'=>[$term]];
  $result=MAD4B_Hub_Source_Import_V1::validate_item($row,$company,$type);
  if(!$result instanceof WP_Error||$result->code!=='mad4b_hub_pull_extended_taxonomy_invalid')throw new RuntimeException('retired source taxonomy accepted');
 }
 $m=new ReflectionMethod(MAD4B_Hub_Dedup_Typed_V1::class,'taxIntersection');
 $canonical=['destinations'=>[$term]];
 $legacy=['location_jet'=>[$term]];
 if($m->invoke(null,$canonical,$canonical,'destinations')!==[789]||
    $m->invoke(null,$canonical,$legacy,'destinations')!==[]||
    $m->invoke(null,$legacy,$legacy,'destinations')!==[]||
    $m->invoke(null,['destinations'=>[['id'=>0],['id'=>'bad']]],['destinations'=>[['id'=>0],['id'=>'bad']]],'destinations')!==[])
    throw new RuntimeException('invalid geography evidence');
 $mixed=['location_jet'=>[$term],'destinations'=>[['id'=>901,'slug'=>'canonical','parent'=>0]],'property-types'=>[$term],'unknown'=>[$term]];
 $project=MAD4B_Hub_Source_Import_V1::canonical_taxonomy_refs($mixed,'properties');
 if($project!==['property-types'=>[$term],'destinations'=>$mixed['destinations']])throw new RuntimeException('canonical operational projection');
 if(!isset($mixed['location_jet']))throw new RuntimeException('source evidence changed');
 if(MAD4B_Hub_Source_Import_V1::canonical_taxonomy_refs($legacy,'properties')!==[])throw new RuntimeException('legacy relabel');
 if(MAD4B_Hub_Source_Import_V1::canonical_taxonomy_refs(['destinations'=>[$term,$term]],'properties')!==[])throw new RuntimeException('ambiguous duplicate terms');
 if(MAD4B_Hub_Source_Import_V1::canonical_taxonomy_refs(['destinations'=>[]],'properties')!==[])throw new RuntimeException('empty set evidence');
 if(MAD4B_Hub_Source_Import_V1::canonical_taxonomy_refs($mixed,'unknown')!==[])throw new RuntimeException('unknown type');
 if(MAD4B_Hub_Source_Import_V1::canonical_taxonomy_refs(['destinations'=>[['id'=>'789','slug'=>'bad','parent'=>0]]],'properties')!==[])throw new RuntimeException('invalid IDs');
 echo 'CANONICAL_HUB_GEOGRAPHY_PASS'.PHP_EOL;exit;
}
if($case==='canonical_rate_origin'){
 class WP_Term {
  public function __construct(public int $term_id,public string $taxonomy,public int $parent,public string $name){}
 }
 $GLOBALS['terms']=[11=>new WP_Term(11,'destinations',1,'Cairo'),
   12=>new WP_Term(12,'location_jet',1,'Legacy Cairo'),
   13=>new WP_Term(13,'category',1,'Unrelated'),
   14=>new WP_Term(14,'destinations',0,'Egypt'),
   15=>new WP_Term(15,'destinations',1,'Country'),
   16=>new WP_Term(16,'destinations',1,'Le Caire')];
 function get_term($id,$taxonomy=''){
  if($taxonomy!=='destinations')throw new RuntimeException('unscoped term lookup');
  return $GLOBALS['terms'][$id]??null;
 }
 function get_term_meta($id,$key,$single){return $id===15?'country':'city';}
 function get_post_meta($id,$key,$single){
  return match($key){
   'related_tour_id'=>100,
   'tour_origin_location_term'=>$GLOBALS['origin']??11,
   'tour_origin_address'=>$GLOBALS['address']??0,
   default=>'',
  };
 }
 function get_post_type($id){return $id===100?'tours-and-activities':'';}
 function get_post_status($id){return 'publish';}
 function apply_filters($tag,$value,...$args){
  return match($tag){
   'wpml_current_language'=>$GLOBALS['language']??null,
   'wpml_object_id'=>$GLOBALS['translated']??0,
   default=>$value,
  };
 }
 require dirname($root).'/mad4b-commerce/modules/commerce/313-mad4b-rate-departure-governance.php';
 $c='MAD4B_Rate_Departure_Details_V1';
 if($c::valid_origin_term(11)->term_id!==11)throw new RuntimeException('canonical origin');
 foreach([0,12,13,14,15,999] as $id)if($c::valid_origin_term($id)!==null)throw new RuntimeException('invalid origin '.$id);
 if($c::origin(101)!=='Cairo')throw new RuntimeException('native rate origin');
 $GLOBALS['origin']=12;
 if($c::origin(101)!=='')throw new RuntimeException('legacy origin rendered');
 $GLOBALS['address']=11;
 if($c::origin(101)!=='Cairo')throw new RuntimeException('canonical fallback');
 $GLOBALS['language']='fr';$GLOBALS['translated']=16;
 if($c::origin(101)!=='Le Caire')throw new RuntimeException('canonical translation');
 $GLOBALS['translated']=12;
 if($c::origin(101)!=='Cairo')throw new RuntimeException('legacy translation accepted');
 echo 'CANONICAL_RATE_ORIGIN_PASS'.PHP_EOL;exit;
}
if($case==='legacy_redirect'){
 class WP_Term {
  public function __construct(public int $term_id, public string $taxonomy='destinations', public int $term_taxonomy_id=900){}
  public static function get_instance($id,$taxonomy){return $GLOBALS['terms'][$id]??null;}
 }
 $GLOBALS['terms']=[912=>new WP_Term(912),913=>new WP_Term(913,'category')];
 $GLOBALS['opts']=['home'=>'https://fixture.invalid'];
 $GLOBALS['public']='1';$GLOBALS['eligible']=true;$GLOBALS['url']='https://fixture.invalid/destination/fixture/';
 function get_option($key,$default=null){return $GLOBALS['opts'][$key]??$default;}
 function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
 function get_term_meta($id,$key,$single){return $GLOBALS['term_public'][$id]??$GLOBALS['public'];}
 function apply_filters($tag,$value,...$args){
  return match($tag){
   'wpml_default_language'=>'es',
   'wpml_object_id'=>$GLOBALS['canonical']??0,
   'wpml_element_language_code'=>$GLOBALS['source_language']??'es',
   default=>$value,
  };
 }
 function native_destination_activation_visible(int $id):bool{return $GLOBALS['eligible']&&!in_array($id,$GLOBALS['denied_terms']??[],true);}
 function get_term_link($term){return $GLOBALS['url'];}
 require $root.'/modules/compat/destination-compatibility-runtime.php';
 function expect_target($uri,$expected){if(mad4b_legacy_destination_redirect_target_v1($uri)!==$expected)throw new RuntimeException('redirect target '.$uri);}
 if(mad4b_legacy_destination_redirect_map_v1()!==null)throw new RuntimeException('unexpected alias map');
 // No implicit historical target or language handler remains.
 foreach(['/locations','/locations/east-bank-of-the-nile-river-in-luxor',
   '/fr/locations/rive-est-du-nil-a-louxor','/ar/locations/مدينة'] as $uri)expect_target($uri,'');
 if(isset($GLOBALS['hooks']['template_redirect'][0])||
    isset($GLOBALS['hooks']['template_redirect'][-11000])||
    isset($GLOBALS['hooks']['init'][50]))throw new RuntimeException('historical fixed redirect still registered');
 if(count($GLOBALS['hooks']['template_redirect'][-12000]??[])!==1)throw new RuntimeException('optional explicit alias handler absent');
 $GLOBALS['opts']['mad4b_legacy_location_redirects_v1']=['/locations'=>912,'/es/locations/ciudad'=>912,'/locations/مدينة'=>912,'/locations/wrong'=>913];
 expect_target('/locations/','https://fixture.invalid/destination/fixture/');
 expect_target('/es/locations/ciudad?x=1','https://fixture.invalid/destination/fixture/');
 expect_target('/locations/%D9%85%D8%AF%D9%8A%D9%86%D8%A9/','https://fixture.invalid/destination/fixture/');
 foreach(['/locations/unknown','/locations/wrong','/locations/a%2Fb','/locations/%2e%2e','/unrelated/ciudad','/locations/a%5Cb'] as $uri)expect_target($uri,'');
 $GLOBALS['eligible']=false;expect_target('/locations','');$GLOBALS['eligible']=true;
 $GLOBALS['public']='0';expect_target('/locations','');$GLOBALS['public']='1';
 foreach(['https://elsewhere.invalid/destination/','http://fixture.invalid/destination/','https://fixture.invalid/locations/','https://fixture.invalid:8443/destination/'] as $url){
  $GLOBALS['url']=$url;expect_target('/locations','');
 }
 $GLOBALS['url']='https://fixture.invalid/destination/fixture/';
 $GLOBALS['public']='';expect_target('/locations','');
 define('ICL_SITEPRESS_VERSION','fixture');
 $GLOBALS['terms'][914]=new WP_Term(914,'destinations',914);
 $GLOBALS['canonical']=914;
 $GLOBALS['term_public']=[914=>'1'];
 expect_target('/locations','https://fixture.invalid/destination/fixture/');
 foreach(['0','false','no','disabled'] as $denial){
  $GLOBALS['term_public'][912]=$denial;expect_target('/locations','');
 }
 unset($GLOBALS['term_public'][912]);
 $GLOBALS['denied_terms']=[914];expect_target('/locations','');$GLOBALS['denied_terms']=[];
 $GLOBALS['term_public'][914]='0';expect_target('/locations','');$GLOBALS['term_public'][914]='1';
 $GLOBALS['source_language']='en';expect_target('/locations','');$GLOBALS['source_language']='es';
 foreach([0,912,913,99999] as $bad){$GLOBALS['canonical']=$bad;expect_target('/locations','');}
 $GLOBALS['opts']['mad4b_legacy_location_redirects_v1']=[];
 if(mad4b_legacy_destination_redirect_map_v1()!==[])throw new RuntimeException('explicit empty mapping');
 expect_target('/locations','');
 $GLOBALS['canonical']=914;
 $GLOBALS['opts']['mad4b_legacy_location_redirects_v1']=['/locations/existing'=>914];
 $before=$GLOBALS['opts'];
 $plan=mad4b_legacy_destination_redirect_plan_v1([
  ['alias'=>'/locations/new','term_id'=>912],
  ['alias'=>'/locations/new/','term_id'=>912],
  ['alias'=>'/locations/ambiguous','term_id'=>912],
  ['alias'=>'/locations/ambiguous/','term_id'=>914],
  ['alias'=>'/locations/existing','term_id'=>912],
  ['alias'=>'/locations/missing','term_id'=>99999],
  ['alias'=>'/other/invalid','term_id'=>912],
 ]);
 if($plan['proposed_map']!==['/locations/existing'=>914,'/locations/new'=>912]||
    count($plan['verified'])!==1||count($plan['issues'])!==4||
    $plan['mutation_performed']!==false||$plan['authorizing']!==false||
    $GLOBALS['opts']!==$before)throw new RuntimeException('read-only alias plan '.json_encode($plan));
 echo 'LEGACY_DESTINATION_REDIRECT_PLAN_PASS'.PHP_EOL;
 echo 'LEGACY_DESTINATION_REDIRECT_MAP_PASS'.PHP_EOL;exit;
}
require $root.'/includes/class-mad4b-native-presentation-loader.php';
MAD4B_Native_Presentation_Loader_V1::boot();
$s=MAD4B_Native_Presentation_Loader_V1::status();
$expected=['social_rail'=>$case==='late'?'registration_already_completed':'loaded','company_text'=>$case==='partial'?'partial_existing_owner':($case==='late'?'registration_already_completed':'loaded'),'brand_options'=>$case==='late'?'registration_already_completed':'loaded','service_policy'=>$case==='navigation'?'partial_existing_owner':($case==='late'?'registration_already_completed':'loaded'),'policy_context'=>$case==='navigation'?'dependency_missing':($case==='late'?'dependency_missing':'loaded'),'navigation'=>$case==='navigation'?'loaded':($case==='late'?'dependency_missing':'loaded')];
if($case==='destinations_late')$expected=['social_rail'=>'registration_already_completed','company_text'=>'registration_already_completed','brand_options'=>'registration_already_completed','service_policy'=>'registration_already_completed','policy_context'=>'dependency_missing','navigation'=>'dependency_missing'];
$expected['native_destinations']=match($case){'independent','navigation','partial','destinations'=>'loaded','destinations_partial'=>'partial_existing_owner',default=>'dependency_missing'};
if($s!==$expected)throw new \RuntimeException(json_encode($s));
if(!in_array($case,['late','destinations_late'],true)){
 if(!class_exists('MAD4B_Shared_Social_Rail',false))throw new \RuntimeException('social rail absent');
 if(count($GLOBALS['hooks']['init'][25]??[])!==1)throw new \RuntimeException('social rail hook count');
}else if(class_exists('MAD4B_Shared_Social_Rail',false))throw new \RuntimeException('late social rail registration');
if(in_array($case,['independent','navigation','destinations'],true)){
 $m=new class {public array $tags=[];function register_group($id,$a){}function register($tag){$name=$tag->get_name();if(isset($this->tags[$name]))throw new \RuntimeException('duplicate');$this->tags[$name]=true;}};
 MAD4B_Native_Presentation_Loader_V1::boot();
 if(MAD4B_Native_Presentation_Loader_V1::status()['social_rail']!=='existing_owner'||count($GLOBALS['hooks']['init'][25]??[])!==1)throw new \RuntimeException('duplicate social rail registration');
 $hooks=$GLOBALS['hooks']['elementor/dynamic_tags/register'];ksort($hooks);
 foreach($hooks as $items)foreach($items as $cb)$cb($m);
 foreach(['company-presentation-option','mad4b-jetengine-option-text','mad4b-jetengine-option-image'] as $tag)if(!isset($m->tags[$tag]))throw new \RuntimeException('missing '.$tag);
 if(!isset($m->tags['product-navigation-url'],$m->tags['product-navigation-label']))throw new \RuntimeException('navigation tags missing');
 if(in_array($case,['independent','navigation','destinations'],true)){
  if(!isset($m->tags['native-selling-destinations-label'],$m->tags['native-selling-destinations-url']))throw new RuntimeException('destination tags missing');
  if(MAD4B_Native_Presentation_Loader_V1::status()['native_destinations']!=='existing_owner')throw new RuntimeException('duplicate destination owner');
 }
 if(defined('MAD4B_COMMERCE_RUNTIME_ENABLED')||defined('MAD4B_PRESENTATION_RUNTIME_ENABLED'))throw new \RuntimeException('mode changed');
}
if($case==='independent'){
 class WP_Post {
  public function __construct(public int $ID,public string $post_status='publish',
    public string $post_type='page',public string $post_password=''){}
 }
 define('OBJECT','OBJECT');
 $GLOBALS['source_page']=new WP_Post(1);
 $GLOBALS['translated_page']=new WP_Post(2);
 $GLOBALS['translation_id']=2;
 function get_page_by_path($path,$output,$type){return $path==='destinations'?$GLOBALS['source_page']:null;}
 function get_post($id){return $id===2?$GLOBALS['translated_page']:null;}
 function is_post_publicly_viewable($p){return $p->post_status==='publish'&&$p->post_type==='page';}
 function apply_filters($tag,$value,...$args){return $tag==='wpml_object_id'?$GLOBALS['translation_id']:$value;}
 function home_url($path='/'){return 'https://fixture.invalid/';}
 function trailingslashit($s){return rtrim($s,'/').'/';}
 function get_permalink($p){return 'https://fixture.invalid/es/destinos/';}
 require_once $root.'/modules/presentation/product-navigation-native-destinations.php';
 $fallback='https://fixture.invalid/?s=&from=destinations';
 if(native_destinations_general_archive_url('es')!=='https://fixture.invalid/es/destinos/')throw new RuntimeException('published translated archive');
 foreach([new WP_Post(2,'draft'),new WP_Post(2,'private'),new WP_Post(2,'publish','page','secret'),new WP_Post(2,'publish','post'),null] as $p){
  $GLOBALS['translated_page']=$p;
  if(native_destinations_general_archive_url('es')!==$fallback)throw new RuntimeException('nonpublic translated archive');
 }
 $GLOBALS['translated_page']=new WP_Post(2);
 $GLOBALS['source_page']->post_password='secret';
 if(native_destinations_general_archive_url('es')!==$fallback)throw new RuntimeException('protected source archive');
 $GLOBALS['source_page']->post_password='';
 $GLOBALS['translation_id']=0;
 if(native_destinations_general_archive_url('es')!==$fallback)throw new RuntimeException('missing translation');
 echo 'DESTINATION_ARCHIVE_VISIBILITY_PASS'.PHP_EOL;
}
echo 'PASS '.$case.PHP_EOL;
}
