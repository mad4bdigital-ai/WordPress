<?php
/** Original Central catalog acceptance. Requires the full source checkout. */
require __DIR__.'/test-google-sector.php';
$fixtureWooSettings['mad4b_rate_authoring_enabled']=true;
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-remote-operation-parity.php';
ck(is_callable($fixtureRatePlanCatalogFilter??null),'original Rate Planner boot registers central catalog filter');
$central=MAD4B_SCP_Remote_Operation_Parity::catalog();
foreach(['rate-plan-preview','rate-plan-generate'] as $key){
 ck(($central[$key]['remote_registered']??null)===true&&($central[$key]['execution_eligible']??null)===false&&($central[$key]['operational_state']??null)==='registration_ineligible','actual central catalog discovers registered native '.$key.' without remote grant');
}
$fixtureWooSettings['mad4b_rate_authoring_enabled']=false;
$central=MAD4B_SCP_Remote_Operation_Parity::catalog();
ck(!isset($central['rate-plan-preview'])&&!isset($central['rate-plan-generate']),'disabled native owner removed from actual central catalog');
