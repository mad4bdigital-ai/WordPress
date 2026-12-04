<?php
/** Execute the real site-scoped bootstrap without a WordPress database. */
declare(strict_types=1);
$mode=$argv[1]??'disabled';
if($mode==='provider-native-partial'){
 define('ABSPATH','/');
 $fixture=sys_get_temp_dir().'/mad4b-native-provider-'.bin2hex(random_bytes(8));
 $plugin=$fixture.'/plugin';
 $legacy=$fixture.'/mu/shared-product-core/';
 $native=$plugin.'/legacy-mu-tree/shared-product-core/';
 $contract=$plugin.'/modules/presentation/company-runtime-capability-contract-v1.php';
 $dirs=[];$files=[];
 register_shutdown_function(static function()use(&$dirs,&$files){
  foreach(array_reverse($files) as $f)if(is_file($f)||is_link($f))unlink($f);
  foreach(array_reverse($dirs) as $d)if(is_dir($d))rmdir($d);
 });
 $put=static function($path,$data)use(&$dirs,&$files){
  $pending=[];for($d=dirname($path);!is_dir($d);$d=dirname($d))$pending[]=$d;
  foreach(array_reverse($pending) as $d){if(!mkdir($d,0700))throw new RuntimeException('fixture mkdir');$dirs[]=$d;}
  if(!in_array($path,$files,true))$files[]=$path;
  if(file_put_contents($path,$data)===false)throw new RuntimeException('fixture write');
 };
 define('WPMU_PLUGIN_DIR',$fixture.'/mu');
 $put($contract,file_get_contents(dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php'));
 $group=['pricing/first.php','pricing/second.php'];
 foreach($group as $path)$put($legacy.$path,'<?php // synthetic provider');
 require $contract;
 $c=MAD4B_Company_Runtime_Capability_Contract_V1::class;
 $pass=$c::shared_provider_root($group)===$legacy;
 $put($native.$group[0],'<?php // partial native group');
 $pass=$pass&&$c::shared_provider_root($group)===null;
 $put($native.$group[1],'<?php // complete native group');
 $pass=$pass&&$c::shared_provider_root($group)===$native;
 unlink($native.$group[1]);symlink($legacy.$group[1],$native.$group[1]);
 $pass=$pass&&$c::shared_provider_root($group)===null;
 echo json_encode(['mode'=>$mode,'passed'=>$pass,'cases'=>4]).PHP_EOL;exit($pass?0:2);
}

if($mode==='form-scope-discovery'){
 define('ABSPATH','/');
 $plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
 $GLOBALS['scope_master']=801;
 $GLOBALS['scope_locale']='es';
 $GLOBALS['scope_roundtrip']=801;
 $GLOBALS['scope_type']='section';
 $GLOBALS['scope_posts']=[801=>true,902=>true];
 $widget=static fn($id,$form)=>['id'=>$id,'elType'=>'widget','widgetType'=>'fluent-form-widget','settings'=>['form_list'=>$form]];
 $GLOBALS['scope_data']=[801=>[$widget('alpha',6)],902=>[$widget('beta','6')]];
 function absint($n){return abs((int)$n);}
 function get_option($key,$default=false){return $key==='mad4b_tour_content_master_template'?$GLOBALS['scope_master']:$default;}
 function get_post($id){return isset($GLOBALS['scope_posts'][$id])?(object)['post_type'=>'elementor_library','post_status'=>'publish','post_password'=>'']:null;}
 function get_post_meta($id,$key,$single){return $key==='_elementor_template_type'?$GLOBALS['scope_type']:json_encode($GLOBALS['scope_data'][$id]??[]);}
 function apply_filters($name,$value,...$args){
  return match($name){'wpml_current_language'=>$GLOBALS['scope_locale'],'wpml_default_language'=>'en',
   'wpml_object_id'=>$value===801?902:$GLOBALS['scope_roundtrip'],default=>$value};
 }
 require $plugin.'/modules/compat/local-presentation-fluent-projection-v1.php';
 $suffix=' form.fluent_form_6:not(.elementor-popup-modal form):not(.jet-popup form)';
 $master='.elementor-801 .elementor-element-alpha'.$suffix;
 $local='.elementor-902 .elementor-element-beta'.$suffix;
 $expect=static function($expected){if(mad4b_form6_tour_scope_selector_v1()!==$expected)throw new RuntimeException('scope mismatch: '.mad4b_form6_tour_scope_selector_v1());};
 $expect($local.','.$master);
 $GLOBALS['scope_roundtrip']=999;$expect($master);
 $GLOBALS['scope_master']=0;$expect('');$GLOBALS['scope_master']=801;
 $GLOBALS['scope_type']='popup';$expect('');$GLOBALS['scope_type']='section';
 $GLOBALS['scope_data'][801]=[$widget('alpha',7)];$expect('');
 $GLOBALS['scope_data'][801]=[$widget('alpha',6),$widget('gamma',6)];$expect('');
 $GLOBALS['scope_data'][801]=[$widget('alpha',6),$widget('alpha',7)];$expect('');
 $GLOBALS['scope_data'][801]=[['id'=>'short','elType'=>'widget','widgetType'=>'shortcode','settings'=>['shortcode'=>'[fluentform id="6"]']]];
 $expect('.elementor-801 .elementor-element-short'.$suffix);
 $GLOBALS['scope_data'][801][0]['settings']['__dynamic__']['shortcode']='dynamic';$expect('');
 echo json_encode(['mode'=>'form-scope-discovery','passed'=>true,'cases'=>9]).PHP_EOL;exit(0);
}
if(str_starts_with($mode,'stay-provider-')){
 $plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
 define('ABSPATH','/');
 $portable=$plugin.'/legacy-mu-tree';
 define('WPMU_PLUGIN_DIR',$mode==='stay-provider-legacy'?$portable:__DIR__.'/missing-fixture-mu');
 if(!in_array($mode,['stay-provider-presentation','stay-provider-disabled'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if(in_array($mode,['stay-provider-presentation','stay-provider-conflict'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 $GLOBALS['callbacks']=[];$GLOBALS['hook_names']=[];
 require $plugin.'/modules/presentation/company-runtime-capability-contract-v1.php';
 $c=MAD4B_Company_Runtime_Capability_Contract_V1::class;
 $occupancy=$portable.'/shared-product-core/adapters/presentation-form6-occupancy-policy-v1.php';
 $stay=$portable.'/shared-product-core/adapters/presentation-form6-stay-options-v1.php';
 if($mode==='stay-provider-existing'){require_once $occupancy;require_once $stay;}
 if($mode==='stay-provider-partial'){function shared_form6_stay_stage(){}}
 require $plugin.'/modules/compat/local-presentation-fluent-projection-v1.php';
 $first=$GLOBALS['hook_names'];
 $endpoint=function_exists('shared_form6_stay_catalog')&&function_exists('shared_form6_review_stays');
 $expected=in_array($mode,['stay-provider-portable','stay-provider-legacy','stay-provider-existing'],true);
 $pass=$endpoint===$expected && count(array_filter($first,static fn($h)=>$h==='rest_api_init'))===($expected?1:0);
 if($expected){
  $pass=$pass&&$c::load_form6_stay_provider(true)&&$first===$GLOBALS['hook_names']
   &&$c::load_form6_stay_provider()&&function_exists('shared_form6_accommodation_policy_v1')
   &&realpath((new ReflectionFunction('shared_form6_stay_catalog'))->getFileName())===realpath($stay)
   &&realpath((new ReflectionFunction('shared_form6_accommodation_policy_v1'))->getFileName())===realpath($occupancy);
 }elseif($mode==='stay-provider-presentation'){
  $pass=$pass&&!$c::load_form6_stay_provider(true)&&$c::load_form6_stay_provider()
   &&!function_exists('shared_form6_stay_catalog')&&function_exists('shared_form6_accommodation_policy_v1');
 }else $pass=$pass&&!$c::load_form6_stay_provider(true)&&!$c::load_form6_stay_provider();
 $pass=$pass&&!array_filter($GLOBALS['hook_names'],static fn($h)=>str_starts_with($h,'woocommerce_'));
 echo json_encode(['mode'=>$mode,'passed'=>$pass]).PHP_EOL;
 exit($pass?0:2);
}
if(str_starts_with($mode,'selection-asset-')){
 $plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
 define('ABSPATH','/');
 define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
 define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 if($mode==='selection-asset-conflict')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 $GLOBALS['mode']=$mode;
 $GLOBALS['callbacks']=[];$GLOBALS['hook_names']=[];$GLOBALS['scripts']=[];
 function is_singular($type){return $type==='tours-and-activities';}
 function get_queried_object_id(){return 10;}
 function get_post_type($id){return $id===10?'tours-and-activities':'tour-rates';}
 function get_post_status($id){return $id===14?'draft':'publish';}
 function get_post($id){return (object)['ID'=>$id,'post_type'=>get_post_type($id),'post_status'=>get_post_status($id),'post_password'=>($id===12||($id===10&&$GLOBALS['mode']==='selection-asset-protected'))?'secret':''];}
 function get_post_meta($id,$key,$single=true){return $key==='_booking_experience_qa_pricing_fixture'&&($id===13||($id===10&&$GLOBALS['mode']==='selection-asset-qa'))?'fixture':'';}
 function current_user_can($cap,...$args){return false;}
 function get_posts($args){return [11,12,13,14,15];}
 function shared_product_rate_locale_decision($id,$tour){return ['allowed'=>$id!==15];}
 function plugins_url($path,$file){return 'https://fixture.invalid/plugins/'.basename(dirname($file)).'/'.$path;}
 function wp_register_script(...$args){$GLOBALS['scripts']['registration']=$args;}
 function wp_enqueue_script(...$args){$GLOBALS['scripts']['enqueue']=$args;}
 function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
 function wp_add_inline_script(...$args){$GLOBALS['scripts']['inline']=$args;}
 require $plugin.'/modules/presentation/local-presentation-selection-registry-v1.php';
 foreach($GLOBALS['callbacks']['wp_enqueue_scripts'][25]??[] as $callback)$callback();
 $handle='shared-presentation-selection-v1';
 $relative='legacy-mu-tree/shared-product-core/assets/presentation-selection-state-v1.js';
 $pass=($GLOBALS['scripts']['registration']??[])===[$handle,plugins_url($relative,$plugin.'/mad4b-commerce.php'),[],(string)filemtime($plugin.'/'.$relative),true]
   &&($GLOBALS['scripts']['enqueue']??[])===[$handle]
   &&str_contains($GLOBALS['scripts']['inline'][1]??'','"commercialAuthority":false')
   &&str_contains($GLOBALS['scripts']['inline'][1]??'','"allowedRateIds":[11]')
   &&!str_contains($GLOBALS['scripts']['inline'][1]??'','"editorPreviewOnly"');
 if(in_array($mode,['selection-asset-unadmitted','selection-asset-conflict','selection-asset-protected','selection-asset-qa'],true))$pass=$GLOBALS['scripts']===[];
 echo json_encode(['mode'=>$mode,'passed'=>$pass]).PHP_EOL;
 exit($pass?0:2);
}
if(str_starts_with($mode,'rate-asset-')){
 $plugins=dirname(__DIR__).'/wp-content/plugins';
 define('ABSPATH','/');
 define('WP_PLUGIN_DIR',$plugins);
 $fixture=sys_get_temp_dir().'/mad4b-rate-asset-'.bin2hex(random_bytes(8));
 if(!mkdir($fixture,0700))throw new RuntimeException('fixture root');
 define('WPMU_PLUGIN_DIR',$fixture);
 define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 $name='mad4b-rate-widget-lifecycle-2.4.0-20261111.js';
 $relative='mad4b-platform/legacy-mu-tree/assets/'.$name;
 if($mode==='rate-asset-legacy'){
  mkdir($fixture.'/assets',0700);
  copy($plugins.'/'.$relative,$fixture.'/assets/'.$name);
 }
 register_shutdown_function(static function()use($fixture,$name){
  if(is_file($fixture.'/assets/'.$name))unlink($fixture.'/assets/'.$name);
  if(is_dir($fixture.'/assets'))rmdir($fixture.'/assets');
  rmdir($fixture);
 });
 $GLOBALS['callbacks']=[]; $GLOBALS['hook_names']=[]; $GLOBALS['scripts']=[];
 function is_singular($type){return $GLOBALS['mode']!=='rate-asset-unrelated'&&$type==='tours-and-activities';}
 function content_url($p){return 'https://fixture.invalid/content/'.$p;}
 function plugins_url($p){return 'https://fixture.invalid/plugins/'.$p;}
 function wp_enqueue_script(...$args){$GLOBALS['scripts'][]=$args;}
 $GLOBALS['mode']=$mode;
 require $plugins.'/mad4b-commerce/legacy-mu-tree/shared-product-core/adapters/rate-actions-styles.php';
 foreach($GLOBALS['callbacks']['wp_enqueue_scripts'][99]??[] as $callback)$callback();
 $expected=$mode==='rate-asset-legacy'?content_url('mu-plugins/assets/'.$name):plugins_url($relative);
 $path=$mode==='rate-asset-legacy'?$fixture.'/assets/'.$name:$plugins.'/'.$relative;
 $pass=$mode==='rate-asset-unrelated'?!$GLOBALS['scripts']:
  $GLOBALS['scripts']===[['mad4b-source-rate-actions',$expected,[],(string)filemtime($path),true]];
 echo json_encode(['mode'=>$mode,'passed'=>$pass]).PHP_EOL;
 exit($pass?0:2);
}
if(str_starts_with($mode,'rate-parent-')){
 $plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
 define('ABSPATH','/');
 $portable=$plugin.'/legacy-mu-tree';
 define('WPMU_PLUGIN_DIR',$mode==='rate-parent-legacy'?$portable:__DIR__.'/missing-fixture-mu');
 $GLOBALS['callbacks']=[]; $GLOBALS['hook_names']=[];
 function is_admin(){return false;}
 function absint($v){return abs((int)$v);}
 function get_post_type($id){return in_array($id,[10,20,30],true)?'tours-and-activities':(in_array($id,[101,102,103,104],true)?'tour-rates':'post');}
 function get_post_status($id){return $id===104?'draft':'publish';}
 function get_post_meta($id,$key,$single=true){return [101=>10,102=>20,103=>30,104=>10][$id]??0;}
 if($mode!=='rate-parent-no-language'){
  final class MAD4B_Tour_Rate_Language_Policy_V1 {
   public static function resolve_context($tour){return ['resolved_source'=>'default_language','query_tour_id'=>20];}
   public static function eligible_rate($tour,$rate){return $rate===102&&$GLOBALS['allow_rate'];}
  }
  final class Travel_Tour_Rate_Display {
   public static function language_ids($tour){return [10,20];}
  }
 }
 $GLOBALS['allow_rate']=true;
 $bridge=$portable.'/shared-product-core/adapters/presentation-form6-occupancy-policy-v1.php';
 if($mode==='rate-parent-existing')require_once $bridge;
 require_once $plugin.'/modules/commerce/362-mad4b-booking-pickup-policy.php';
 $c=MAD4B_Booking_Pickup_Policy::class;
 $pass=$c::rateFor(10,101)===101 && $c::rateFor(10,104)===0 && $c::rateFor(10,999)===0;
 $before=function_exists('shared_form6_verified_rate_parent_v1');
 $expected=$mode==='rate-parent-no-language'?0:102;
 $pass=$pass&&$c::rateFor(10,102)===$expected&&$c::rateFor(10,103)===0;
 $GLOBALS['allow_rate']=false;
 $pass=$pass&&$c::rateFor(10,102)===0&&function_exists('shared_form6_verified_rate_parent_v1')&&
  realpath((new ReflectionFunction('shared_form6_verified_rate_parent_v1'))->getFileName())===realpath($bridge)&&
  ($before===($mode==='rate-parent-existing'))&&!$GLOBALS['hook_names'];
 echo json_encode(['mode'=>$mode,'passed'=>$pass]).PHP_EOL;
 exit($pass?0:2);
}
if(str_starts_with($mode,'pickup-')){
 $plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
 define('ABSPATH','/');
 $portable=$plugin.'/legacy-mu-tree';
 define('WPMU_PLUGIN_DIR',$mode==='pickup-legacy'?$portable:__DIR__.'/missing-fixture-mu');
 $GLOBALS['callbacks']=[]; $GLOBALS['hook_names']=[];
 function is_admin(){return false;}
 $date=$portable.'/shared-product-core/adapters/presentation-form6-date-normalization-v1.php';
 if($mode==='pickup-existing')require_once $date;
 if($mode==='pickup-partial'){function shared_form6_date_format_v1(){}}
 $fields=$plugin.'/modules/commerce/362-mad4b-booking-pickup-fields.php';
 require_once $fields;
 $first=$GLOBALS['hook_names'];
 require_once $fields;
 $expected=$mode!=='pickup-partial';
 $pass=$expected
   ? count($first)===12&&$first===$GLOBALS['hook_names']&&
     count(array_filter(['shared_form6_date_format_v1','shared_form6_date_text_v1',
      'shared_form6_date_parse_v1','shared_form6_dates_equal_v1'],'function_exists'))===4&&
      realpath((new ReflectionFunction('shared_form6_dates_equal_v1'))->getFileName())===realpath($date)
   : !$first&&!function_exists('shared_form6_dates_equal_v1');
 echo json_encode(['mode'=>$mode,'hooks'=>count($first),'passed'=>$pass]).PHP_EOL;
 exit($pass?0:2);
}

if(!in_array($mode,['commerce','presentation','presentation_unadmitted','disabled','presentation_portable','presentation_unadmitted_portable','presentation_partial_legacy','presentation_partial','presentation_native_with_unused_legacy'],true))exit(3);
define('ABSPATH','/');
$plugin=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
$portable=str_ends_with($mode,'_portable');
$legacyPartial=in_array($mode,['presentation_partial_legacy','presentation_native_with_unused_legacy'],true);
$nativePartial=$mode==='presentation_partial';
$fixture=null;
if($portable||$legacyPartial||$nativePartial){
 $fixture=sys_get_temp_dir().'/mad4b-form6-loader-'.bin2hex(random_bytes(8));
 if(!mkdir($fixture,0700))throw new RuntimeException('fixture directory');
 $cleanup=static function(string $dir):void{
  $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
  foreach($iterator as $entry){if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());else unlink($entry->getPathname());}
  rmdir($dir);
 };
 register_shutdown_function(static function()use($fixture,$cleanup){$cleanup($fixture);});
 if($legacyPartial){
  mkdir($fixture.'/shared-product-core/pricing',0700,true);
  $legacyFile=$fixture.'/shared-product-core/pricing/taxonomy-pricing-context.php';
  if($mode==='presentation_partial_legacy'){
   // Actual loaded alternate owner, not merely an unused file on disk.
   if(!copy($plugin.'/legacy-mu-tree/shared-product-core/pricing/taxonomy-pricing-context.php',$legacyFile))throw new RuntimeException('copy fixture');
   require_once $legacyFile;
  }else{
   file_put_contents($legacyFile,'<?php throw new RuntimeException("unused legacy source loaded");');
  }
 }
 if($nativePartial){
  // Keep a complete legacy tree available, but place the unmodified bootstrap
  // and resolver in a disposable incomplete native installation.
  define('WPMU_PLUGIN_DIR',$plugin.'/legacy-mu-tree');
  $original=$plugin;$plugin=$fixture.'/native';
  mkdir($plugin.'/modules/presentation',0700,true);
  mkdir($plugin.'/legacy-mu-tree/shared-product-core/pricing',0700,true);
  foreach(['company-booking-v2-readonly-bootstrap-v1.php','company-runtime-capability-contract-v1.php'] as $file){
   if(!copy($original.'/modules/presentation/'.$file,$plugin.'/modules/presentation/'.$file))throw new RuntimeException('copy fixture');
  }
  file_put_contents($plugin.'/legacy-mu-tree/shared-product-core/pricing/taxonomy-pricing-context.php','<?php throw new RuntimeException("incomplete native source loaded");');
 }else define('WPMU_PLUGIN_DIR',$fixture);
}else define('WPMU_PLUGIN_DIR',$plugin.'/legacy-mu-tree');
if($mode==='commerce')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
if(str_starts_with($mode,'presentation'))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
$GLOBALS['callbacks']=[]; $GLOBALS['hook_names']=[];
function add_action(string $name,$callback=null,int $priority=10,...$rest){$GLOBALS['callbacks'][$name][$priority][]=$callback;$GLOBALS['hook_names'][]=$name;}
function add_filter(string $name,$callback=null,int $priority=10,...$rest){$GLOBALS['callbacks'][$name][$priority][]=$callback;$GLOBALS['hook_names'][]=$name;}
final class MAD4B_SCP_Site_Profile {
 public static function status():array{
  $ok=!str_starts_with($GLOBALS['mode']??'','presentation_unadmitted') && ($GLOBALS['mode']??'')!=='selection-asset-unadmitted';
  return ['configured'=>$ok,'origin_match'=>$ok,'environment_match'=>$ok,'deployment_binding_match'=>$ok];
 }
}
$GLOBALS['mode']=$mode;
require_once $plugin.'/modules/presentation/company-booking-v2-readonly-bootstrap-v1.php';
foreach($GLOBALS['callbacks']['plugins_loaded'][20]??[] as $callback)$callback();
if($mode==='commerce'){
 require_once WPMU_PLUGIN_DIR.'/shared-product-core/pricing/booking-configuration-v2.php';
 require_once WPMU_PLUGIN_DIR.'/shared-product-core/adapters/woocommerce-booking-configuration.php';
}
$expected=in_array($mode,['commerce','presentation','presentation_portable','presentation_native_with_unused_legacy'],true);
$previewExpected=in_array($mode,['presentation','presentation_portable','presentation_native_with_unused_legacy'],true);
$declared=function_exists('shared_product_booking_v2_preview')
 &&function_exists('shared_product_booking_configuration_quote')
 &&(!$previewExpected||function_exists('shared_presentation_form6_price_quote'));
$wooHooks=array_values(array_filter($GLOBALS['hook_names'],static fn($name)=>str_starts_with($name,'woocommerce_')));
$readOnly=defined('MAD4B_BOOKING_V2_READONLY_ENABLED')&&MAD4B_BOOKING_V2_READONLY_ENABLED===true;
$pass=$declared===$expected && $readOnly===$previewExpected && ($mode==='commerce'?count($wooHooks)>=4:count($wooHooks)===0);
if(in_array($mode,['presentation_portable','presentation_native_with_unused_legacy'],true)){
 $pass=$pass && realpath((new ReflectionFunction('shared_form6_dates_equal_v1'))->getFileName())===
 realpath($plugin.'/legacy-mu-tree/shared-product-core/adapters/presentation-form6-date-normalization-v1.php');
}
echo json_encode(['mode'=>$mode,'declared'=>$declared,'expected'=>$expected,'readonly_admitted'=>$readOnly,'woocommerce_hooks'=>count($wooHooks),'passed'=>$pass]),"\n";
exit($pass?0:2);
