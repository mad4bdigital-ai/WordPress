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
