<?php
define('ABSPATH','/fixture/');
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$p=dirname(__DIR__).'/wp-content/';
require $p.'mu-plugins/000-mad4b-pricing-page-context.php';
require $p.'plugins/mad4b-pricing-registry/includes/pricing-admin-context.php';
$c=MAD4B_Pricing_Page_Context_V1::class;
$r=MAD4B_Pricing_Admin_Context_V1::class;
ck($c::matches('dynamic-pricing-controls')&&$c::matches('etg-dynamic-pricing-controls'),'legacy_compatibility');
ck(!$c::matches([])&&!$c::matches('other'),'invalid_page_rejected');
ck($r::matches('etg-dynamic-pricing-controls'),'registry_reuses_context');
if(($argv[1]??'')==='standalone')exit;
class MAD4B_JetEngine_Pricing_Controls_Access_V1 {
 const SOURCE_SLUG='fixture-pricing',PUBLIC_ALIAS='dynamic-pricing-controls';
}
require $p.'plugins/mad4b-jetengine/modules/functional-modes/class-pricing-page-navigation.php';
ck($c::matches('fixture-pricing')&&$r::matches('fixture-pricing'),'shared_owner_preferred');
ck(!$c::matches('etg-dynamic-pricing-controls')&&!$r::matches('etg-dynamic-pricing-controls'),'stale_slug_not_selected');
ck($c::matches('dynamic-pricing-controls')&&$r::matches('dynamic-pricing-controls'),'public_alias_preserved');
