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
if($case==='partial'){function company_presentation_text_fields(){return [];}}
if($case==='late')$GLOBALS['fired']=true;
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
require $root.'/includes/class-mad4b-native-presentation-loader.php';
MAD4B_Native_Presentation_Loader_V1::boot();
$s=MAD4B_Native_Presentation_Loader_V1::status();
$expected=['social_rail'=>$case==='late'?'registration_already_completed':'loaded','company_text'=>$case==='partial'?'partial_existing_owner':($case==='late'?'registration_already_completed':'loaded'),'brand_options'=>$case==='late'?'registration_already_completed':'loaded','service_policy'=>$case==='navigation'?'partial_existing_owner':($case==='late'?'registration_already_completed':'loaded'),'policy_context'=>$case==='navigation'?'dependency_missing':($case==='late'?'dependency_missing':'loaded'),'navigation'=>$case==='navigation'?'loaded':($case==='late'?'dependency_missing':'loaded')];
if($s!==$expected)throw new \RuntimeException(json_encode($s));
if($case!=='late'){
 if(!class_exists('MAD4B_Shared_Social_Rail',false))throw new \RuntimeException('social rail absent');
 if(count($GLOBALS['hooks']['init'][25]??[])!==1)throw new \RuntimeException('social rail hook count');
}else if(class_exists('MAD4B_Shared_Social_Rail',false))throw new \RuntimeException('late social rail registration');
if($case==='independent'||$case==='navigation'){
 $m=new class {public array $tags=[];function register_group($id,$a){}function register($tag){$name=$tag->get_name();if(isset($this->tags[$name]))throw new \RuntimeException('duplicate');$this->tags[$name]=true;}};
 MAD4B_Native_Presentation_Loader_V1::boot();
 if(MAD4B_Native_Presentation_Loader_V1::status()['social_rail']!=='existing_owner'||count($GLOBALS['hooks']['init'][25]??[])!==1)throw new \RuntimeException('duplicate social rail registration');
 $hooks=$GLOBALS['hooks']['elementor/dynamic_tags/register'];ksort($hooks);
 foreach($hooks as $items)foreach($items as $cb)$cb($m);
 foreach(['company-presentation-option','mad4b-jetengine-option-text','mad4b-jetengine-option-image'] as $tag)if(!isset($m->tags[$tag]))throw new \RuntimeException('missing '.$tag);
 if(!isset($m->tags['product-navigation-url'],$m->tags['product-navigation-label']))throw new \RuntimeException('navigation tags missing');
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
 require $root.'/modules/presentation/product-navigation-native-destinations.php';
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
