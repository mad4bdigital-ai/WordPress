<?php
define('ABSPATH','/fixture/');
function wp_strip_all_tags($s){return strip_tags($s);}
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$root=dirname(__DIR__,2);
require $root.'/mad4b-pricing-registry/includes/pricing-admin-context.php';
$c=MAD4B_Pricing_Admin_Context_V1::class;
ck($c::matches('dynamic-pricing-controls')&&$c::matches('etg-dynamic-pricing-controls')&&!$c::matches('other'),'independent_legacy_compatibility');
if(($argv[1]??'')==='standalone')exit;
class MAD4B_JetEngine_Pricing_Controls_Access_V1 {
 const SOURCE_SLUG='fixture-pricing',PUBLIC_ALIAS='dynamic-pricing-controls';
}
require dirname(__DIR__).'/modules/functional-modes/class-pricing-page-navigation.php';
require dirname(__DIR__).'/modules/functional-modes/class-native-wp-screen-coverage.php';
ck($c::matches('fixture-pricing')&&$c::matches('dynamic-pricing-controls'),'shared_owner_context');
ck(!$c::matches('etg-dynamic-pricing-controls')&&!$c::matches('other'),'no_stale_context_when_owner_available');
$submenu=['other'=>[['Native','read','fixture-pricing'],['Other','read','other'],['Alias','read','dynamic-pricing-controls']]];
$r=MAD4B_Native_WP_Screen_Coverage_V1::scan();
ck($r['total']===2&&$r['groups']===['JetEngine / Recipe'=>2],'native_and_alias_discovered');
ck(count(array_filter($r['screens'],static fn($s)=>$s['accepted']!==false))===0,'no_false_screen_acceptance');
