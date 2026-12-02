<?php
/** Transitional packaging contract: legacy and ordinary owners must not diverge. */
define('ABSPATH',__DIR__.'/');
$root=dirname(__DIR__);
$legacy=$root.'/wp-content/mu-plugins/mad4b-page-dependency-cache.php';
$ordinary=$root.'/wp-content/plugins/mad4b-cache-lifecycle/includes/page-dependency-cache.php';
$bootstrap=$root.'/wp-content/plugins/mad4b-cache-lifecycle/mad4b-cache-lifecycle.php';
function pd_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function add_action(...$args){$GLOBALS['pd_hooks'][]=$args[0];}
function add_filter(...$args){$GLOBALS['pd_hooks'][]=$args[0];}
pd_check(is_file($legacy)&&is_file($ordinary),'both transition packages available');
pd_check(hash_file('sha256',$legacy)===hash_file('sha256',$ordinary),'legacy and ordinary source parity');
pd_check(str_contains(file_get_contents($bootstrap),"if(!class_exists('MAD4B_Page_Dependency_Cache',false))"),'ordinary ownership guard');
require $ordinary;
pd_check(class_exists('MAD4B_Page_Dependency_Cache',false),'ordinary runtime loaded');
pd_check(count(array_keys($GLOBALS['pd_hooks'],'wp',true))===1,'one collector hook');
$hooks=$GLOBALS['pd_hooks'];
if(!class_exists('MAD4B_Page_Dependency_Cache',false))require $legacy;
pd_check($GLOBALS['pd_hooks']===$hooks,'legacy not loaded twice');
echo "PAGE_DEPENDENCY_ORDINARY_OWNER: PASS\n";
