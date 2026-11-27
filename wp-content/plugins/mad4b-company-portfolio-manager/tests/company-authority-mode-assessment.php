<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
require dirname(__DIR__).'/includes/class-mad4b-company-reconcile-work-plan.php';
function ck($ok,$m){if(!$ok)throw new Exception($m);echo "PASS $m\n";}
$c=MAD4B_Company_Reconcile_Work_Plan_V1::class;
$r=$c::authority_mode_assessment('example','production',null);
ck($r['central_design_review']===[]&&!$r['scope_registered'],'missing source or binding is not inferred');
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-authority-enrollment-read-interface.php';
$a=$c::authority_mode_assessment('example','staging',['site_uuid'=>'11111111-1111-4111-8111-111111111111']);
$b=$c::authority_mode_assessment('example','production',['site_uuid'=>'22222222-2222-4222-8222-222222222222']);
ck(count($a['central_design_review'])===3,'reuse source mode review');
ck($a['environment']!==$b['environment']&&$a['site_uuid']!==$b['site_uuid'],'exact scope preserved');
foreach([$a,$b] as $x){ck($x['scope_registered']&&$x['effective_policy']===null&&$x['provider_readiness']==='EXACT_TARGET_OBSERVATION_REQUIRED','no central policy inheritance inferred');ck($x['delegation_status']==='NOT_VERIFIED'&&$x['read_only']&&!$x['activation_supported']&&!$x['authorizing'],'no authority or delegation conferred');}
