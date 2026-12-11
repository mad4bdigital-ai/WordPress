<?php
// Isolated registration and enqueue probe: no WordPress or MU tree.
define('ABSPATH', __DIR__.'/fixture/');
$GLOBALS['hooks']=[];
$GLOBALS['styles']=[];
function add_action($h,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$h][$priority][]=$cb;}
function add_filter($h,$cb,$priority=10,$args=1){add_action($h,$cb,$priority,$args);}
function plugins_url($path,$owner){return 'https://fixture.invalid/wp-content/plugins/'.basename(dirname($owner)).'/'.$path;}
function wp_enqueue_style($handle,$url,$deps,$version){$GLOBALS['styles'][]=[$handle,$url,$deps,$version];}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__);
require $root.'/modules/compat/header-control-appearance.php';
require $root.'/modules/compat/product-navigation.php';
check(!defined('WPMU_PLUGIN_DIR'),'no_mu_directory_contract');
check(count($GLOBALS['hooks']['wp_enqueue_scripts'][10])===1,'navigation_hook_once');
check(count($GLOBALS['hooks']['wp_enqueue_scripts'][99])===1,'header_hook_priority_preserved');
foreach([10,99] as $priority)foreach($GLOBALS['hooks']['wp_enqueue_scripts'][$priority] as $cb)$cb();
check(count($GLOBALS['styles'])===2,'two_styles_enqueued');
foreach(['product-native-navigation'=>'product-navigation.css','header-control-appearance'=>'header-control-appearance.css'] as $handle=>$name){
 $rows=array_values(array_filter($GLOBALS['styles'],static fn($s)=>$s[0]===$handle));
 $file=$root.'/assets/presentation/'.$name;
 check(count($rows)===1,$handle.'_single_handle');
 check($rows[0][1]==='https://fixture.invalid/wp-content/plugins/mad4b-platform/assets/presentation/'.$name,$handle.'_canonical_url');
 check($rows[0][2]===[],$handle.'_dependencies_preserved');
 check($rows[0][3]===hash_file('sha256',$file),$handle.'_content_version');
 check(!is_file($root.'/legacy-mu-tree/top-level-assets/'.$name),$handle.'_legacy_copy_removed');
}

/* The standard plugin loader restores the same CSS owner as the MU deployment. */
define('WPMU_PLUGIN_DIR',__DIR__.'/nonexistent-mu-fixture');
define('WP_CONTENT_DIR',__DIR__.'/fixture-content');
define('ELEMENTOR_VERSION','4.3.5');define('LSCWP_V','7.1');
function did_action($hook){return $GLOBALS['fixture_init_done']&&$hook==='init'?1:0;}
function get_option($key,$default=false){return $GLOBALS['asset_options'][$key]??$default;}
function untrailingslashit($v){return rtrim($v,'/');}
function wp_parse_url($v,$part=-1){return parse_url($v,$part);}
function wp_get_environment_type(){return 'staging';}
function wp_is_uuid($v){return $v==='12345678-1234-4321-8123-123456789abc';}
$GLOBALS['fixture_init_done']=false;
$GLOBALS['asset_options']=['home'=>'https://fixture.invalid','mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>'12345678-1234-4321-8123-123456789abc'],'litespeed.conf.optm-css_comb'=>'1','litespeed.conf.cache-mobile'=>'1'];
require $root.'/includes/class-mad4b-native-presentation-loader.php';
$loader=MAD4B_Native_Presentation_Loader_V1::class;
$loader::boot_local_asset_owners();
check(class_exists('MAD4B_Autonomous_CSS_V1',false)&&class_exists('MAD4B_LSC_Local_Provider_V1',false),'ordinary_css_owners_loaded');
check(count($hooks['plugins_loaded'][30])===1&&count($hooks['wp'][109])===1,'original_css_hook_priorities');
$loader::boot_local_asset_owners();
check(count($hooks['plugins_loaded'][30])===1&&count($hooks['wp'][109])===1,'existing_owner_not_duplicated');
foreach($hooks['plugins_loaded'][30] as $cb)$cb();
check(count($hooks['wp'][104])===1,'provider_boot_before_render');
check(MAD4B_LSC_Local_Provider_V1::local_css_eligible(),'local_css_eligible_with_native_bundle_and_no_conflicting_optimizer');
$GLOBALS['asset_options']['litespeed.conf.optm-css_async']='1';
check(!MAD4B_LSC_Local_Provider_V1::local_css_eligible(),'existing_async_conflict_preserves_native_fallback');
check(str_contains(file_get_contents($root.'/mad4b-platform.php'),"'boot_local_asset_owners'],15"),'standard_entrypoint_before_provider_boot');

check(class_exists('MAD4B_Device_JS_Combine_V1',false),'ordinary_js_owner_loaded');
check(count($hooks['litespeed_conf_load_option_optm-js_comb'][99])===1,'js_combine_hook_once');
check(count($hooks['litespeed_conf_load_option_optm-js_comb_ext_inl'][99])===1,'js_inline_hook_once');
$js=MAD4B_Device_JS_Combine_V1::class;
$id=MAD4B_LSC_Local_Provider_V1::identity();
check($js::scope(),'js_owner_uses_installed_identity');
$ctx=['locale'=>'es','path'=>'/es/tours/','device'=>'mobile','epoch'=>7,'guest_mode'=>'0','litespeed'=>LSCWP_V,'elementor'=>ELEMENTOR_VERSION,'cache_provider'=>'native_litespeed_web','device_partition_available'=>true];
$key=hash('sha256',$ctx['locale'].'|'.$ctx['path']);$now=100000;
$cert=['status'=>'certified','mode'=>'files','expires'=>$now+300,'epoch'=>7,'guest_mode'=>'0','litespeed'=>LSCWP_V,'elementor'=>ELEMENTOR_VERSION,'cache_provider'=>'native_litespeed_web','device'=>'mobile','device_partition_verified'=>true];
$policy=['contract'=>'mad4b.js.route-policy.v2','site_uuid'=>$id['site_uuid'],'site_host'=>$id['host'],'environment'=>$id['environment'],'routes'=>[$key=>['path'=>$ctx['path'],'locale'=>$ctx['locale'],'devices'=>['mobile'=>$cert]]]];
check($js::certified_mode($policy,$id,$ctx,$now)==='files','native_litespeed_exact_cert');
$fastcgi=$ctx;$fastcgi['cache_provider']='path_generation';
check($js::certified_mode($policy,$id,$fastcgi,$now)==='native','cross_provider_cert_rejected');
$fastcgiPolicy=$policy;$fastcgiPolicy['routes'][$key]['devices']['mobile']['cache_provider']='path_generation';
check($js::certified_mode($fastcgiPolicy,$id,$fastcgi,$now)==='files','fastcgi_exact_cert');
foreach(['device'=>'desktop','epoch'=>8,'elementor'=>'changed','litespeed'=>'changed','locale'=>'de','path'=>'/other/','device_partition_available'=>false,'guest_mode'=>'1'] as $k=>$v){
 check($js::certified_mode($policy,$id,array_replace($ctx,[$k=>$v]),$now)==='native','js_mismatch_'.$k);
}
foreach(['site_uuid'=>'different','site_host'=>'other.invalid','environment'=>'production','contract'=>'mad4b.js.route-policy.v1'] as $k=>$v){
 check($js::certified_mode(array_replace($policy,[$k=>$v]),$id,$ctx,$now)==='native','js_manifest_mismatch_'.$k);
}
check($js::certified_mode($policy,$id,$ctx,$now+301)==='native','js_expired_certificate');
$unverified=$policy;$unverified['routes'][$key]['devices']['mobile']['device_partition_verified']=false;
check($js::certified_mode($unverified,$id,$ctx,$now)==='native','js_unverified_partition');
check($js::combine('unchanged')==='unchanged','pre_query_native_fallback');
