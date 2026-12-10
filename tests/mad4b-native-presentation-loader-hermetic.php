<?php
namespace Elementor\Core\DynamicTags { class Tag {} class Data_Tag extends Tag {} }
namespace Elementor\Modules\DynamicTags { class Module {} }
namespace {
define('ABSPATH',__DIR__.'/');
$case=$argv[1]??'independent';
if($case==='native-tags-legacy'){
 $mu=sys_get_temp_dir().'/mad4b-tag-fixture-'.bin2hex(random_bytes(8));
 if(!mkdir($mu,0700))throw new RuntimeException('fixture directory');
 register_shutdown_function(static function()use($mu){foreach(glob($mu.'/*.php')?:[] as $file)unlink($file);rmdir($mu);});
 define('WPMU_PLUGIN_DIR',$mu);
}else define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
$GLOBALS['hooks']=[]; $GLOBALS['fired']=false;
function add_action($h,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$h][$priority][]=$cb;}
function add_filter($h,$cb,$priority=10,$args=1){add_action($h,$cb,$priority,$args);}
function did_action($h){return (int)$GLOBALS['fired'];}
if(!str_starts_with($case,'native-shared-')&&!str_starts_with($case,'shared-provider-')&&!str_starts_with($case,'shared-asset-')){
 function add_shortcode($tag,$callback){if(isset($GLOBALS['shortcodes'][$tag]))throw new RuntimeException('duplicate shortcode '.$tag);$GLOBALS['shortcodes'][$tag]=$callback;}
}
if(!in_array($case,['native-compat-no-jetengine','native-tags-no-deps','native-services-no-deps'],true)){function jet_engine(){return (object)['options_pages'=>(object)[],'listings'=>(object)['data'=>(object)[]]];}}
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
if($case==='navigation-helper-collision'){function product_navigation_native_node(array $node,string $language):array{return $node;}}
if($case==='navigation-query-collision'){function product_navigation_custom_query_items($items,$settings,$widget){return $items;}}

if(in_array($case,['late','destinations_late'],true))$GLOBALS['fired']=true;
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
if(str_starts_with($case,'native-compat-')){
 define('WP_PLUGIN_DIR',dirname($root));
 function is_admin(){return true;}
 function wp_script_is($h,$s){return in_array($h,['jquery-ui-core','wp-pointer','wp-i18n'],true)&&$s==='registered';}
 function wp_style_is($h,$s){return $h==='wp-pointer'&&$s==='registered';}
 function wp_enqueue_script($h){$GLOBALS['enqueued_scripts'][]=$h;}
 function wp_enqueue_style($h){$GLOBALS['enqueued_styles'][]=$h;}
 function did_filter($h){return (int)($GLOBALS['filter_fired']??false);}
 function is_wp_error($x){return false;}
 function esc_html($x){return htmlspecialchars($x,ENT_QUOTES);}
 class WP_Term{public function __construct(public int $term_id,public int $parent,public string $name,public string $taxonomy='destinations'){}}
 $GLOBALS['term_fixture']=[1=>new WP_Term(1,0,'Egypt'),2=>new WP_Term(2,1,'Aswan & region'),3=>new WP_Term(3,2,'Aswan')];
 function get_queried_object(){return $GLOBALS['term_fixture'][3];}
 function get_term($id,$taxonomy){return $GLOBALS['term_fixture'][$id]??null;}
 if($case==='native-compat-existing'){
  require $root.'/modules/services/fix-jquery-ui-core-admin.php';
  require $root.'/modules/presentation/jetengine-term-tree-macros.php';
 }
 if($case==='native-compat-partial'){function term_tree_get_queried_term(){return null;}}
 if($case==='native-compat-late'){$GLOBALS['fired']=true;$GLOBALS['filter_fired']=true;}
 require $root.'/mad4b-platform.php';
 $cb=[MAD4B_Native_Presentation_Loader_V1::class,'boot_compatibility_helpers'];
 if(count(array_filter($GLOBALS['hooks']['plugins_loaded'][8]??[],static fn($x)=>$x===$cb))!==1)throw new RuntimeException('bootstrap wiring');
 $cb();$status=MAD4B_Native_Presentation_Loader_V1::status();
 $expected=match($case){'native-compat-existing'=>'existing_owner','native-compat-late'=>'registration_already_completed',default=>'loaded'};
 if($status['admin_jquery_dependencies']!==$expected)throw new RuntimeException('jquery owner');
 $macroExpected=match($case){'native-compat-partial'=>'partial_existing_owner','native-compat-no-jetengine'=>'dependency_missing',default=>$expected};
 if($status['term_tree_macros']!==$macroExpected)throw new RuntimeException('macro owner');
 $admin=in_array($expected,['loaded','existing_owner'],true);$macros=in_array($macroExpected,['loaded','existing_owner'],true);
 if(count($GLOBALS['hooks']['admin_enqueue_scripts'][1]??[])!==(int)$admin||count($GLOBALS['hooks']['jet-engine/listings/macros-list'][20]??[])!==(int)$macros)throw new RuntimeException('hook ownership count');
 if($admin){tk_fix_jquery_ui_core_admin_enqueue();if($GLOBALS['enqueued_scripts']!==['jquery-ui-core','wp-i18n','wp-pointer']||$GLOBALS['enqueued_styles']!==['wp-pointer'])throw new RuntimeException('admin assets');}
 if($macros){$f=$GLOBALS['hooks']['jet-engine/listings/macros-list'][20][0];$m=$f(['existing'=>1]);if(count($m)!==5||$m['existing']!==1||queried_term_parent_id_cb()!=='2'||queried_term_root_id_cb()!=='1'||queried_term_ancestors_ids_cb()!=='2,1'||queried_term_ancestors_names_cb()!=='Aswan &amp; region > Egypt')throw new RuntimeException('term macro parity');}
 $before=$GLOBALS['hooks'];$cb();if($before!==$GLOBALS['hooks'])throw new RuntimeException('duplicate registration');
 if(defined('MAD4B_COMMERCE_RUNTIME_ENABLED')||defined('MAD4B_PRESENTATION_RUNTIME_ENABLED'))throw new RuntimeException('mode changed');
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'native-services-')){
 define('WP_PLUGIN_DIR',dirname($root));
 function is_admin(){return true;}
 function wp_script_is($h,$s){return $h==='jet-engine-blocks-views'&&!empty($GLOBALS['registered_script']);}
 function plugins_url($path){return 'https://fixture.invalid/plugins/'.$path;}
 function wp_register_script(...$args){$GLOBALS['registered_script']=$args;}
 function has_filter($h){return $h==='wpml_object_id';}
 function apply_filters($h,$v,...$a){return match($h){'wpml_default_language'=>'en','wpml_object_id'=>$v===101?1:$v,default=>$v};}
 function get_term_meta($id,$key,$single){return in_array($id,[1,2,101],true)?'country':'city';}
 function get_ancestors($id,$tax,$type){return match($id){10=>[1],11=>[101],20=>[2],default=>[]};}
 function wp_get_post_terms($id,$tax){return array_map(static fn($n)=>(object)['term_id'=>$n],match($id){100=>[10],110=>[11],200=>[20],default=>[]});}
 function is_wp_error($v){return false;}
 function get_post_meta($id,$key,$single){return $GLOBALS['flight_meta'][$id][$key]??'';}
 function get_post_type($id){return $id===99?'post':'transportations';}
 function wp_is_post_revision($id){return $id===98;}
 function update_post_meta($id,$key,$v){$GLOBALS['flight_writes'][]=['update',$id,$key,$v];}
 function delete_post_meta($id,$key){$GLOBALS['flight_writes'][]=['delete',$id,$key];}
 class Jet_Engine_Dynamic_Tags_Module{const JET_GROUP='jet';const TEXT_CATEGORY='text';}
 $GLOBALS['flight_meta']=[1=>['trans_from_station_id'=>100,'trans_to_station_id'=>110],2=>['trans_from_station_id'=>100,'trans_to_station_id'=>200],3=>['flight_scope'=>' international '],4=>['trans_from_station_id'=>100,'trans_to_station_id'=>999]];
 $GLOBALS['flight_writes']=[];
 if($case==='native-services-existing')foreach(['je-fix-missing-deps','flight-scope-helper'] as $f)require $root.'/modules/services/'.$f.'.php';
 if($case==='native-services-partial'){function tk_flight_scope_term_is_country($id){return false;}}
 if($case==='native-services-late')$GLOBALS['fired']=true;
 require $root.'/mad4b-platform.php';
 $cb=[MAD4B_Native_Presentation_Loader_V1::class,'boot_compatibility_services'];
 if(count(array_filter($GLOBALS['hooks']['plugins_loaded'][8]??[],static fn($x)=>$x===$cb))!==1)throw new RuntimeException('service bootstrap wiring');
 $cb();$status=MAD4B_Native_Presentation_Loader_V1::status();
 $expected=match($case){'native-services-existing'=>'existing_owner','native-services-late'=>'registration_already_completed','native-services-no-deps'=>'dependency_missing',default=>'loaded'};
 $flight=$case==='native-services-partial'?'partial_existing_owner':$expected;
 if($status['jetengine_missing_dependencies']!==$expected||$status['flight_scope_helper']!==$flight)throw new RuntimeException('service owner state');
 $before=$GLOBALS['hooks'];$cb();if($before!==$GLOBALS['hooks']||$GLOBALS['flight_writes']!==[])throw new RuntimeException('duplicate hooks or write during bootstrap');
 $je=in_array($expected,['loaded','existing_owner'],true);$hasFlight=in_array($flight,['loaded','existing_owner'],true);
 foreach(['init','admin_init','enqueue_block_editor_assets','elementor/editor/before_enqueue_scripts'] as $h)if(count($GLOBALS['hooks'][$h][0]??[])!==(int)$je)throw new RuntimeException('script hook count '.$h);
 if($je){$GLOBALS['registered_script']=['existing'];je_register_missing_blocks_views_handle();if($GLOBALS['registered_script']!==['existing'])throw new RuntimeException('existing script overwritten');}
 if(count($GLOBALS['hooks']['save_post'][20]??[])!==(int)$hasFlight||count($GLOBALS['hooks']['jet-engine/elementor-views/dynamic-tags/register'][20]??[])!==(int)$hasFlight)throw new RuntimeException('flight hook count');
 if($hasFlight){
  foreach([1=>'Domestic',2=>'International',3=>'International',4=>''] as $id=>$value)if(tk_get_flight_scope($id)!==$value)throw new RuntimeException('flight scope parity');
  $save=$GLOBALS['hooks']['save_post'][20][0];foreach([1,2,4,98,99] as $id)$save($id);
  if($GLOBALS['flight_writes']!==[['update',1,'trans_flight_scope_calc','Domestic'],['update',2,'trans_flight_scope_calc','International'],['delete',4,'trans_flight_scope_calc']])throw new RuntimeException('save scope parity');
  $manager=new class{public array $names=[];function register($tag){$this->names[]=$tag->get_name();}};
  ($GLOBALS['hooks']['jet-engine/elementor-views/dynamic-tags/register'][20][0])($manager,null);
  if($manager->names!==['flight-scope-auto'])throw new RuntimeException('flight tag identity');
 }
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'native-tags-')){
 define('WP_PLUGIN_DIR',dirname($root));
 if($case!=='native-tags-no-deps')define('ICL_SITEPRESS_VERSION','fixture');
 function is_admin(){return false;}
 function did_filter($h){return (int)($GLOBALS['filter_fired']??false);}
 function absint($v){return abs((int)$v);}
 $files=['diagnostics/je-meta-id-label-tag.php','diagnostics/je-query-id-label-tag.php','diagnostics/je-term-select-label-dtag.php','presentation/wpml-object-id-sanitize.php'];
 if($case==='native-tags-legacy')foreach($files as $file){$copy=WPMU_PLUGIN_DIR.'/'.basename($file);if(!copy($root.'/modules/'.$file,$copy))throw new RuntimeException('fixture copy');require $copy;}
 if($case==='native-tags-partial'){function tk_wpml_object_id_pick_first_id($v){return 77;}class JE_Meta_Id_Label_Tag {}}
 if($case==='native-tags-late'){$GLOBALS['fired']=true;$GLOBALS['filter_fired']=true;}
 require $root.'/mad4b-platform.php';
 $cb=[MAD4B_Native_Presentation_Loader_V1::class,'boot_compatibility_tags'];
 if(count(array_filter($GLOBALS['hooks']['plugins_loaded'][8]??[],static fn($x)=>$x===$cb))!==1)throw new RuntimeException('bootstrap wiring');
 $cb();$status=MAD4B_Native_Presentation_Loader_V1::status();
 $expected=match($case){'native-tags-legacy'=>'existing_owner','native-tags-late'=>'registration_already_completed','native-tags-no-deps'=>'dependency_missing',default=>'loaded'};
 foreach(['meta_id_label_tag','query_id_label_tag','term_select_label_tag','wpml_object_id_sanitizer'] as $key){
  $want=$case==='native-tags-partial'?match($key){'meta_id_label_tag'=>'existing_owner','wpml_object_id_sanitizer'=>'partial_existing_owner',default=>$expected}:$expected;
  if($status[$key]!==$want)throw new RuntimeException('wrong status '.$key.':'.$status[$key]);
 }
 $before=$GLOBALS['hooks'];$cb();if($before!==$GLOBALS['hooks'])throw new RuntimeException('duplicate compatibility hook');
 $active=in_array($expected,['loaded','existing_owner'],true);
 $expectedJet=$active?($case==='native-tags-partial'?1:2):0;
 if(count($GLOBALS['hooks']['jet-engine/elementor-views/dynamic-tags/register'][20]??[])!==$expectedJet)throw new RuntimeException('JetEngine registration count');
 if(count($GLOBALS['hooks']['elementor/dynamic_tags/register'][20]??[])!==(int)$active)throw new RuntimeException('Elementor registration count');
 $sanitize=$active&&$case!=='native-tags-partial';
 if(count($GLOBALS['hooks']['wpml_object_id'][0]??[])!==(int)$sanitize)throw new RuntimeException('WPML filter count');
 if($active){
  $manager=new class {public array $names=[];function register($tag){$name=$tag->get_name();if(in_array($name,$this->names,true))throw new RuntimeException('duplicate tag');$this->names[]=$name;}};
  foreach(['jet-engine/elementor-views/dynamic-tags/register','elementor/dynamic_tags/register'] as $h)foreach($GLOBALS['hooks'][$h][20]??[] as $fn)$fn($manager);
  $names=$case==='native-tags-partial'?['je-query-field-id-to-label','je_term_select_label']:['je-meta-id-to-label','je-query-field-id-to-label','je_term_select_label'];
  if($manager->names!==$names)throw new RuntimeException('tag identity mismatch');
 }
 if($sanitize){$fn=$GLOBALS['hooks']['wpml_object_id'][0][0];foreach([[9,9],['9','9'],[null,null],[['value'=>['ID'=>7]],7],[(object)['term_id'=>6],6],[['bad'],0]] as [$input,$output])if($fn($input)!==$output)throw new RuntimeException('sanitizer parity');}
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'native-brand-')){
 function is_admin(){return false;}
 define('WP_PLUGIN_DIR',dirname($root));
 if(!in_array($case,['native-brand-unconfigured','native-brand-commerce'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 if(in_array($case,['native-brand-conflict','native-brand-commerce'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($case!=='native-brand-missing') {function company_brand_context(){return ['name'=>'Fixture brand','media_ids'=>['logo_default'=>7],'media'=>['logo_default'=>'https://fixture.invalid/logo.png']];}}
 if($case==='native-brand-existing'){function company_brand_presentation_context(){return [];}}
 if($case==='native-brand-late')$GLOBALS['fired']=true;
 require $root.'/mad4b-platform.php';
 $before=$GLOBALS['hooks'];
 foreach($GLOBALS['hooks']['plugins_loaded'][111]??[] as $cb)$cb();
 $registered=$GLOBALS['hooks']['elementor/dynamic_tags/register'][70]??[];
 if(count($registered)!==(in_array($case,['native-brand-explicit','native-brand-commerce'],true)?1:0))throw new \RuntimeException('brand owner admission');
 if(in_array($case,['native-brand-explicit','native-brand-commerce'],true)){
  if(company_brand_presentation_context()['media_ids']['logo_default']!==7)throw new \RuntimeException('brand projection');
  $hooks=$GLOBALS['hooks']; MAD4B_Native_Presentation_Loader_V1::boot_brand_tags();
  if($hooks!==$GLOBALS['hooks']||($before['wp_enqueue_scripts']??[])!==($hooks['wp_enqueue_scripts']??[])||($before['elementor/globals/colors/items']??[])!==($hooks['elementor/globals/colors/items']??[])||($case==='native-brand-explicit'&&defined('MAD4B_COMMERCE_RUNTIME_ENABLED')))throw new \RuntimeException('duplicate or non-presentation effect');
  $manager=new class{public array $tags=[];function register_group($g,$s){}function register($t){$this->tags[]=$t->get_name();}};
  foreach($registered as $cb)$cb($manager);
  if($manager->tags!==['company-brand-text','company-brand-color','company-brand-media','company-brand-media-url'])throw new \RuntimeException('exact tag set');
 }
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'native-lifecycle-')){
 define('WP_PLUGIN_DIR',dirname($root));
 if(!in_array($case,['native-lifecycle-disabled','native-lifecycle-presentation'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if(in_array($case,['native-lifecycle-presentation','native-lifecycle-conflict'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 if($case!=='native-lifecycle-inactive-commerce'){final class MAD4B_Commerce_Modules_V1 {}}
 if($case==='native-lifecycle-router'){final class MAD4B_MU_File_Resolver_V1 {}}
 if($case==='native-lifecycle-late')$GLOBALS['fired']=true;
 $GLOBALS['caps']=[];
 function is_admin(){return false;}
 function current_user_can($cap,...$args){return in_array($cap,$GLOBALS['caps'],true);}
 function get_option($key,$default=false){return $default;}
 function get_post_type($id){return 'tour-rates';}
 require WP_PLUGIN_DIR.'/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
 $legacy=dirname(__DIR__).'/wp-content/mu-plugins/003-mad4b-lifecycle-access.php';
 $native=$root.'/modules/authority/003-mad4b-lifecycle-access.php';
 if($case==='native-lifecycle-existing')require $legacy;
 require $root.'/mad4b-platform.php';
 foreach($GLOBALS['hooks']['plugins_loaded'][6]??[] as $cb)$cb();
 $expected=in_array($case,['native-lifecycle-explicit','native-lifecycle-existing'],true);
 if(class_exists('MAD4B_Lifecycle_Access',false)!==$expected)throw new \RuntimeException('native lifecycle admission mismatch');
 if($expected){
  $c='MAD4B_Lifecycle_Access';
  if(realpath((new \ReflectionClass($c))->getFileName())!==realpath($native))throw new \RuntimeException('wrong owner');
  if(count($GLOBALS['hooks']['register_post_type_args'][100]??[])!==1||count($GLOBALS['hooks']['update_post_metadata'][9]??[])!==1)throw new \RuntimeException('duplicate or missing original guards');
  if($c::can('commerce_manage_pricing')||$c::financialMeta(null,1,'double_price')!==false||$c::financialMeta(null,1,'ordinary')!==null)throw new \RuntimeException('negative permission regression');
  $GLOBALS['caps']=['commerce_manage_pricing'];
  if(!$c::can('commerce_manage_pricing')||$c::financialMeta(null,1,'double_price')!==null)throw new \RuntimeException('original granted-capability behavior mismatch');
  $GLOBALS['caps']=[];
  if($c::roleSchemaStatus()['wordpress_role_grants_modified']!==false)throw new \RuntimeException('role mutation claim');
  $before=$GLOBALS['hooks'];
  foreach($GLOBALS['hooks']['plugins_loaded'][6]??[] as $cb)$cb();
  if($before!==$GLOBALS['hooks'])throw new \RuntimeException('duplicate registration');
 }
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'native-shared-')){
 define('WP_PLUGIN_DIR',dirname($root));
 if($case!=='native-shared-unconfigured')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',$case!=='native-shared-disabled');
 if($case==='native-shared-commerce')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($case!=='native-shared-inactive-commerce'){final class MAD4B_Commerce_Modules_V1 {}}
 if($case==='native-shared-late')$GLOBALS['fired']=true;
 function is_admin(){return false;}
 function add_shortcode($h,$cb){$GLOBALS['hooks'][$h][10][]=$cb;}
 function get_option($key,$default=false){return $default;}
 require $root.'/mad4b-platform.php';
 foreach($GLOBALS['hooks']['plugins_loaded'][8]??[] as $cb)$cb();
 $expected=$case==='native-shared-explicit';
 $loaded=function_exists('pricing_price_amount')&&class_exists('Shared_Product_Date_Service',false);
 if($loaded!==$expected)throw new \RuntimeException('native entrypoint mismatch');
 if($expected){
  if(!function_exists('service_channel_allowed')||!class_exists('Presentation_Policy_Context_v1',false)
    ||!isset($GLOBALS['hooks']['wp_loaded'][1000]))throw new \RuntimeException('native policy dependency');
  $hooks=$GLOBALS['hooks'];
  MAD4B_Native_Presentation_Loader_V1::boot_shared_providers();
  if($hooks!==$GLOBALS['hooks'])throw new \RuntimeException('duplicate shared registration');
  if(defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))throw new \RuntimeException('commercial mode changed');
 }elseif($case==='native-shared-unconfigured'&&defined('MAD4B_PRESENTATION_RUNTIME_ENABLED'))throw new \RuntimeException('implicit activation');
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'shared-provider-')){
 define('WP_PLUGIN_DIR',dirname($root));
 if($case==='shared-provider-commerce')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($case==='shared-provider-disabled')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',false);
 if($case!=='shared-provider-no-router'){
  final class MAD4B_MU_File_Resolver_V1 {
   public static function path($name){return WP_PLUGIN_DIR.'/mad4b-platform/modules/compat/'.$name;}
  }
 }
 function is_admin(){return false;}
 function add_shortcode($h,$cb){$GLOBALS['hooks'][$h][10][]=$cb;}
 function get_option($key,$default=false){return $default;}
 require $root.'/modules/compat/001-mad4b-shared-presentation-provider.php';
 $expected=$case==='shared-provider-portable';
 $loaded=function_exists('pricing_price_amount')&&class_exists('Shared_Product_Date_Service',false);
 if($loaded!==$expected)throw new \RuntimeException('shared provider group mismatch');
 if($expected){
  if(!defined('MAD4B_PRESENTATION_RUNTIME_ENABLED')||MAD4B_PRESENTATION_RUNTIME_ENABLED!==true
    ||!class_exists('Presentation_Policy_Context_v1',false)
    ||!function_exists('shared_product_mode_policies')
    ||!function_exists('shared_product_rate_locale_decision')
    ||!isset($GLOBALS['hooks']['wp_loaded'][1000]))throw new \RuntimeException('presentation group missing');
  if(!str_contains((new \ReflectionFunction('pricing_price_amount'))->getFileName(),'/mad4b-commerce/legacy-mu-tree/'))throw new \RuntimeException('provider root');
 }elseif($case==='shared-provider-no-router'&&defined('MAD4B_PRESENTATION_RUNTIME_ENABLED'))throw new \RuntimeException('mode admission changed');
 $wooHooks=array_values(array_filter(array_keys($GLOBALS['hooks']),static fn($hook)=>str_starts_with($hook,'woocommerce_')));
 sort($wooHooks);
 $expectedHooks=$expected?['woocommerce_new_product','woocommerce_product_set_stock_status','woocommerce_update_product','woocommerce_variation_set_stock_status']:[];
 if($wooHooks!==$expectedHooks)throw new \RuntimeException('unexpected commerce hook '.json_encode($wooHooks));
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'shared-asset-')){
 define('WP_PLUGIN_DIR',dirname($root));
 define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($case==='shared-asset-conflict')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 $GLOBALS['scripts']=[];
 function add_shortcode($tag,$callback){if(isset($GLOBALS['shortcodes'][$tag]))throw new RuntimeException('duplicate shortcode '.$tag);$GLOBALS['shortcodes'][$tag]=$callback;}
 function is_admin(){return false;}
 function is_feed(){return $GLOBALS['case']==='shared-asset-feed';}
 function is_singular($type){return $type==='tours-and-activities';}
 function get_queried_object_id(){return 10;}
 function get_post_type($id){return 'tours-and-activities';}
 function get_post_status($id){return 'publish';}
 function get_post($id){return (object)['ID'=>$id,'post_type'=>$id===10?'tours-and-activities':'tour-rates','post_status'=>'publish','post_password'=>$GLOBALS['case']==='shared-asset-protected'&&$id===10?'secret':''];}
 function get_post_meta($id,$key,$single=true){return $GLOBALS['case']==='shared-asset-qa'&&$id===10&&$key==='_booking_experience_qa_pricing_fixture'?'fixture':'';}
 function current_user_can($cap,...$args){return false;}
 function get_posts($args){return [];}
 function plugins_url($path,$file){return 'https://fixture.invalid/plugins/'.basename(dirname($file)).'/'.$path;}
 function wp_register_script(...$args){$GLOBALS['scripts']['registration']=$args;}
 function wp_enqueue_script(...$args){$GLOBALS['scripts'][$args[0]]=$args;}
 function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
 function wp_add_inline_script(...$args){$GLOBALS['scripts']['inline']=$args;}
 require $root.'/modules/compat/000-shared-presentation-media-v1.php';
 if($case==='shared-asset-native'){
  final class MAD4B_Commerce_Modules_V1 {}
  require WP_PLUGIN_DIR.'/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
  require $root.'/mad4b-platform.php';
  foreach($GLOBALS['hooks']['plugins_loaded'][8]??[] as $cb)$cb();
 }else require $root.'/modules/compat/local-presentation-selection-registry-v1.php';
 $selectionOwners=0;
 foreach($GLOBALS['hooks']['wp_enqueue_scripts'] as $callbacks)foreach($callbacks as $cb){
  if(!($cb instanceof \Closure))continue;
  $owner=basename((new \ReflectionFunction($cb))->getFileName());
  if($owner==='local-presentation-selection-registry-v1.php')$selectionOwners++;
  if(in_array($owner,['local-presentation-selection-registry-v1.php','000-shared-presentation-media-v1.php'],true))$cb();
 }
 if($selectionOwners!==1)throw new \RuntimeException('selection owner count');
 $media='shared-presentation-media-visibility-v1';
 $selection='shared-presentation-selection-v1';
 $base='https://fixture.invalid/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/assets/';
 $pass=($GLOBALS['scripts']['registration'][1]??'')===$base.'presentation-selection-state-v1.js'
  &&isset($GLOBALS['scripts'][$selection])
  &&str_contains($GLOBALS['scripts']['inline'][1]??'','"commercialAuthority":false')
  &&($case==='shared-asset-feed'?!isset($GLOBALS['scripts'][$media]):($GLOBALS['scripts'][$media][1]??'')===$base.'presentation-media-visibility-v1.js');
 if(in_array($case,['shared-asset-conflict','shared-asset-protected','shared-asset-qa'],true))$pass=!isset($GLOBALS['scripts'][$selection])&&!isset($GLOBALS['scripts']['inline']);
 if(!$pass)throw new \RuntimeException('asset registration mismatch');
 echo 'PASS '.$case.PHP_EOL;exit(0);
}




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
   'wpml_current_language'=>$GLOBALS['current_language']??'es',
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

 $GLOBALS['public']='1';$GLOBALS['term_public']=[];$GLOBALS['source_language']='es';
 $GLOBALS['url']='https://fixture.invalid/es/destination/asia/saudi/';
 $GLOBALS['opts']['mad4b_destination_archive_aliases_v1']=['/es/destination/saudi-old'=>912];
 function expect_archive($uri,$expected){if(mad4b_destination_archive_alias_target_v1($uri)!==$expected)throw new RuntimeException('archive alias '.$uri);}
 expect_archive('/es/destination/saudi-old/',$GLOBALS['url']);
 foreach(['/es/destination/unknown','/es/destination/saudi-old?jsf=test','/destination/saudi-old','/es/destination/a%2Fb','/es/destination/a%5Cb','/es/destination/%2e%2e','/es/destination/a%252Fb'] as $uri)expect_archive($uri,'');
 $GLOBALS['current_language']='en';expect_archive('/es/destination/saudi-old','');$GLOBALS['current_language']='es';
 $GLOBALS['public']='0';expect_archive('/es/destination/saudi-old','');$GLOBALS['public']='1';
 $GLOBALS['eligible']=false;expect_archive('/es/destination/saudi-old','');$GLOBALS['eligible']=true;
 foreach(['https://outside.invalid/es/destination/asia/saudi/','https://fixture.invalid/destination/asia/saudi/','https://fixture.invalid/es/destination/saudi-old/'] as $url){$GLOBALS['url']=$url;expect_archive('/es/destination/saudi-old','');}
 $GLOBALS['url']='https://fixture.invalid/es/destination/asia/saudi/';
 $GLOBALS['opts']['mad4b_destination_archive_aliases_v1']['/es/destination/asia/saudi']=912;
 expect_archive('/es/destination/saudi-old','');
 unset($GLOBALS['opts']['mad4b_destination_archive_aliases_v1']['/es/destination/asia/saudi']);
 expect_archive('/es/destination/saudi-old/',$GLOBALS['url']);
 if(count($GLOBALS['hooks']['template_redirect'][-11999]??[])!==1||defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))throw new RuntimeException('native archive owner');
 echo 'DESTINATION_ARCHIVE_ALIAS_PASS'.PHP_EOL;
 echo 'LEGACY_DESTINATION_REDIRECT_PLAN_PASS'.PHP_EOL;
 echo 'LEGACY_DESTINATION_REDIRECT_MAP_PASS'.PHP_EOL;exit;
}
if(str_starts_with($case,'native-lifecycle-')){
 define('WP_PLUGIN_DIR',dirname($root));
 if(!in_array($case,['native-lifecycle-disabled','native-lifecycle-presentation'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if(in_array($case,['native-lifecycle-presentation','native-lifecycle-conflict'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 if($case!=='native-lifecycle-inactive-commerce'){final class MAD4B_Commerce_Modules_V1 {}}
 if($case==='native-lifecycle-router'){final class MAD4B_MU_File_Resolver_V1 {}}
 if($case==='native-lifecycle-late')$GLOBALS['fired']=true;
 $GLOBALS['caps']=[];
 function is_admin(){return false;}
 function current_user_can($cap,...$args){return in_array($cap,$GLOBALS['caps'],true);}
 function get_option($key,$default=false){return $default;}
 function get_post_type($id){return 'tour-rates';}
 require WP_PLUGIN_DIR.'/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
 $legacy=dirname(__DIR__).'/wp-content/mu-plugins/003-mad4b-lifecycle-access.php';
 $native=$root.'/modules/authority/003-mad4b-lifecycle-access.php';
 if($case==='native-lifecycle-existing')require $legacy;
 require $root.'/mad4b-platform.php';
 foreach($GLOBALS['hooks']['plugins_loaded'][6]??[] as $cb)$cb();
 $expected=in_array($case,['native-lifecycle-explicit','native-lifecycle-existing'],true);
 if(class_exists('MAD4B_Lifecycle_Access',false)!==$expected)throw new \RuntimeException('native lifecycle admission mismatch');
 if($expected){
  $c='MAD4B_Lifecycle_Access';
  if(realpath((new \ReflectionClass($c))->getFileName())!==realpath($native))throw new \RuntimeException('wrong owner');
  if(count($GLOBALS['hooks']['register_post_type_args'][100]??[])!==1||count($GLOBALS['hooks']['update_post_metadata'][9]??[])!==1)throw new \RuntimeException('duplicate or missing original guards');
  if($c::can('commerce_manage_pricing')||$c::financialMeta(null,1,'double_price')!==false||$c::financialMeta(null,1,'ordinary')!==null)throw new \RuntimeException('negative permission regression');
  $GLOBALS['caps']=['commerce_manage_pricing'];
  if(!$c::can('commerce_manage_pricing')||$c::financialMeta(null,1,'double_price')!==null)throw new \RuntimeException('original granted-capability behavior mismatch');
  $GLOBALS['caps']=[];
  if($c::roleSchemaStatus()['wordpress_role_grants_modified']!==false)throw new \RuntimeException('role mutation claim');
  $before=$GLOBALS['hooks'];
  foreach($GLOBALS['hooks']['plugins_loaded'][6]??[] as $cb)$cb();
  if($before!==$GLOBALS['hooks'])throw new \RuntimeException('duplicate registration');
 }
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'native-shared-')){
 define('WP_PLUGIN_DIR',dirname($root));
 if($case!=='native-shared-unconfigured')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',$case!=='native-shared-disabled');
 if($case==='native-shared-commerce')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($case!=='native-shared-inactive-commerce'){final class MAD4B_Commerce_Modules_V1 {}}
 if($case==='native-shared-late')$GLOBALS['fired']=true;
 function is_admin(){return false;}
 function add_shortcode($h,$cb){$GLOBALS['hooks'][$h][10][]=$cb;}
 function get_option($key,$default=false){return $default;}
 require $root.'/mad4b-platform.php';
 foreach($GLOBALS['hooks']['plugins_loaded'][8]??[] as $cb)$cb();
 $expected=$case==='native-shared-explicit';
 $loaded=function_exists('pricing_price_amount')&&class_exists('Shared_Product_Date_Service',false);
 if($loaded!==$expected)throw new \RuntimeException('native entrypoint mismatch');
 if($expected){
  if(!function_exists('service_channel_allowed')||!class_exists('Presentation_Policy_Context_v1',false)
    ||!isset($GLOBALS['hooks']['wp_loaded'][1000]))throw new \RuntimeException('native policy dependency');
  $hooks=$GLOBALS['hooks'];
  MAD4B_Native_Presentation_Loader_V1::boot_shared_providers();
  if($hooks!==$GLOBALS['hooks'])throw new \RuntimeException('duplicate shared registration');
  if(defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))throw new \RuntimeException('commercial mode changed');
 }elseif($case==='native-shared-unconfigured'&&defined('MAD4B_PRESENTATION_RUNTIME_ENABLED'))throw new \RuntimeException('implicit activation');
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'shared-provider-')){
 define('WP_PLUGIN_DIR',dirname($root));
 if($case==='shared-provider-commerce')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($case==='shared-provider-disabled')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',false);
 if($case!=='shared-provider-no-router'){
  final class MAD4B_MU_File_Resolver_V1 {
   public static function path($name){return WP_PLUGIN_DIR.'/mad4b-platform/modules/compat/'.$name;}
  }
 }
 function is_admin(){return false;}
 function add_shortcode($h,$cb){$GLOBALS['hooks'][$h][10][]=$cb;}
 function get_option($key,$default=false){return $default;}
 require $root.'/modules/compat/001-mad4b-shared-presentation-provider.php';
 $expected=$case==='shared-provider-portable';
 $loaded=function_exists('pricing_price_amount')&&class_exists('Shared_Product_Date_Service',false);
 if($loaded!==$expected)throw new \RuntimeException('shared provider group mismatch');
 if($expected){
  if(!defined('MAD4B_PRESENTATION_RUNTIME_ENABLED')||MAD4B_PRESENTATION_RUNTIME_ENABLED!==true
    ||!class_exists('Presentation_Policy_Context_v1',false)
    ||!function_exists('shared_product_mode_policies')
    ||!function_exists('shared_product_rate_locale_decision')
    ||!isset($GLOBALS['hooks']['wp_loaded'][1000]))throw new \RuntimeException('presentation group missing');
  if(!str_contains((new \ReflectionFunction('pricing_price_amount'))->getFileName(),'/mad4b-commerce/legacy-mu-tree/'))throw new \RuntimeException('provider root');
 }elseif($case==='shared-provider-no-router'&&defined('MAD4B_PRESENTATION_RUNTIME_ENABLED'))throw new \RuntimeException('mode admission changed');
 $wooHooks=array_values(array_filter(array_keys($GLOBALS['hooks']),static fn($hook)=>str_starts_with($hook,'woocommerce_')));
 sort($wooHooks);
 $expectedHooks=$expected?['woocommerce_new_product','woocommerce_product_set_stock_status','woocommerce_update_product','woocommerce_variation_set_stock_status']:[];
 if($wooHooks!==$expectedHooks)throw new \RuntimeException('unexpected commerce hook '.json_encode($wooHooks));
 echo 'PASS '.$case.PHP_EOL;exit(0);
}
if(str_starts_with($case,'shared-asset-')){
 define('WP_PLUGIN_DIR',dirname($root));
 define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($case==='shared-asset-conflict')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 $GLOBALS['scripts']=[];
 function is_admin(){return false;}
 function is_feed(){return $GLOBALS['case']==='shared-asset-feed';}
 function is_singular($type){return $type==='tours-and-activities';}
 function get_queried_object_id(){return 10;}
 function get_post_type($id){return 'tours-and-activities';}
 function get_post_status($id){return 'publish';}
 function get_post($id){return (object)['ID'=>$id,'post_type'=>$id===10?'tours-and-activities':'tour-rates','post_status'=>'publish','post_password'=>$GLOBALS['case']==='shared-asset-protected'&&$id===10?'secret':''];}
 function get_post_meta($id,$key,$single=true){return $GLOBALS['case']==='shared-asset-qa'&&$id===10&&$key==='_booking_experience_qa_pricing_fixture'?'fixture':'';}
 function current_user_can($cap,...$args){return false;}
 function get_posts($args){return [];}
 function plugins_url($path,$file){return 'https://fixture.invalid/plugins/'.basename(dirname($file)).'/'.$path;}
 function wp_register_script(...$args){$GLOBALS['scripts']['registration']=$args;}
 function wp_enqueue_script(...$args){$GLOBALS['scripts'][$args[0]]=$args;}
 function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
 function wp_add_inline_script(...$args){$GLOBALS['scripts']['inline']=$args;}
 require $root.'/modules/compat/000-shared-presentation-media-v1.php';
 if($case==='shared-asset-native'){
  final class MAD4B_Commerce_Modules_V1 {}
  require WP_PLUGIN_DIR.'/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
  require $root.'/mad4b-platform.php';
  foreach($GLOBALS['hooks']['plugins_loaded'][8]??[] as $cb)$cb();
 }else require $root.'/modules/compat/local-presentation-selection-registry-v1.php';
 $selectionOwners=0;
 foreach($GLOBALS['hooks']['wp_enqueue_scripts'] as $callbacks)foreach($callbacks as $cb){
  if(!($cb instanceof \Closure))continue;
  $owner=basename((new \ReflectionFunction($cb))->getFileName());
  if($owner==='local-presentation-selection-registry-v1.php')$selectionOwners++;
  if(in_array($owner,['local-presentation-selection-registry-v1.php','000-shared-presentation-media-v1.php'],true))$cb();
 }
 if($selectionOwners!==1)throw new \RuntimeException('selection owner count');
 $media='shared-presentation-media-visibility-v1';
 $selection='shared-presentation-selection-v1';
 $base='https://fixture.invalid/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/assets/';
 $pass=($GLOBALS['scripts']['registration'][1]??'')===$base.'presentation-selection-state-v1.js'
  &&isset($GLOBALS['scripts'][$selection])
  &&str_contains($GLOBALS['scripts']['inline'][1]??'','"commercialAuthority":false')
  &&($case==='shared-asset-feed'?!isset($GLOBALS['scripts'][$media]):($GLOBALS['scripts'][$media][1]??'')===$base.'presentation-media-visibility-v1.js');
 if(in_array($case,['shared-asset-conflict','shared-asset-protected','shared-asset-qa'],true))$pass=!isset($GLOBALS['scripts'][$selection])&&!isset($GLOBALS['scripts']['inline']);
 if(!$pass)throw new \RuntimeException('asset registration mismatch');
 echo 'PASS '.$case.PHP_EOL;exit(0);
}

require $root.'/includes/class-mad4b-native-presentation-loader.php';
MAD4B_Native_Presentation_Loader_V1::boot();
$s=MAD4B_Native_Presentation_Loader_V1::status();
$expected=['social_rail'=>$case==='late'?'registration_already_completed':'loaded','company_text'=>$case==='partial'?'partial_existing_owner':($case==='late'?'registration_already_completed':'loaded'),'brand_options'=>$case==='late'?'registration_already_completed':'loaded','service_policy'=>$case==='navigation'?'partial_existing_owner':'loaded','policy_context'=>$case==='navigation'?'dependency_missing':'loaded','navigation'=>$case==='navigation'?'loaded':($case==='late'?'registration_already_completed':'loaded')];
if($case==='destinations_late')$expected=['social_rail'=>'registration_already_completed','company_text'=>'registration_already_completed','brand_options'=>'registration_already_completed','service_policy'=>'loaded','policy_context'=>'loaded','navigation'=>'registration_already_completed'];
$expected['native_destinations']=match($case){'independent','navigation','partial','destinations'=>'loaded','destinations_partial'=>'partial_existing_owner',default=>'dependency_missing'};
if(in_array($case,['navigation-helper-collision','navigation-query-collision'],true)){
 $expected['navigation']='partial_existing_owner';
 $expected['native_destinations']='dependency_missing';
}
if($s!==$expected)throw new \RuntimeException(json_encode($s));
$ownership=MAD4B_Native_Presentation_Loader_V1::navigation_ownership();
if($case==='independent'){
 if(count($ownership)!==3||array_filter($ownership,static fn($row)=>$row['state']!=='native'))throw new \RuntimeException('native navigation ownership incomplete');
}
if(in_array($case,['navigation-helper-collision','navigation-query-collision'],true)){
 $path=$case==='navigation-helper-collision'?'modules/compat/product-navigation.php':'modules/presentation/product-navigation-listings.php';
 $symbol=$case==='navigation-helper-collision'?'product_navigation_native_node':'product_navigation_custom_query_items';
 if($ownership[$path]['state']!=='partial'||!$ownership[$path]['symbols'][$symbol]['registered']||$ownership[$path]['symbols'][$symbol]['native_owner'])throw new \RuntimeException('partial owner evidence');
 if(function_exists('product_navigation_registry')||function_exists('product_navigation_tag_value'))throw new \RuntimeException('partial navigation group loaded');
}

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
