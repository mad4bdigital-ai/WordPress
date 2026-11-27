<?php
// Isolated read-model test. No real WordPress or host mutations.
define('ABSPATH',__DIR__);
function add_action(...$args){}
function esc_html($v){return htmlspecialchars($v,ENT_QUOTES);}
class MAD4B_SCP_Delegation_Mode{static $mode='delegated_user';static function selected_mode(){return self::$mode;}}
require dirname(__DIR__).'/includes/class-mad4b-authority-enrollment-read-interface.php';
function ck($ok,$label){if(!$ok)throw new Exception($label);echo "PASS $label\n";}
$c=MAD4B_Authority_Enrollment_Read_Interface::class;
foreach(array('delegated_user','independent_nhi') as $mode){
    MAD4B_SCP_Delegation_Mode::$mode=$mode;$r=$c::authority_mode_review();
    ck($r['observed_mcp_principal_mode']===$mode,'native principal observation '.$mode);
    ck(array_column($r['modes'],'id')===array('independent','wordpress_native','hybrid'),'three modes');
    ck($r['current_host_policy_unchanged']&&$r['protected_host_operations_use_original_policy'],'host policy preserved');
    foreach(array('automatic_fallback','activation_supported','authorization_conferred','dispatch_attempted') as $key)ck($r[$key]===false,$key);
    ck($r['modes'][1]['state']==='DESIGN_REVIEW_ONLY'&&$r['modes'][2]['state']==='DESIGN_REVIEW_ONLY','no false readiness');
}
$m=new ReflectionMethod($c,'mode_review_panel');$m->setAccessible(true);ob_start();$m->invoke(null,$r);$html=ob_get_clean();
ck(strpos($html,'Authority Mode')!==false&&strpos($html,'wordpress_native')!==false&&strpos($html,'hybrid')!==false,'render modes');
ck(strpos($html,'<form')===false&&strpos($html,'No mode activation')!==false,'read-only panel');

class WP_Error{public function __construct(public $code,public $message){}}
$proposal=['central'=>'independent','companies'=>['exampleco'=>'hybrid'],'environments'=>['exampleco:staging'=>'wordpress_native']];
foreach([['exampleco','staging','wordpress_native','environment'],['exampleco','production','hybrid','company'],['anotherco','production','independent','central']] as [$co,$env,$mode,$level]){
    $plan=$c::proposed_mode($proposal,$co,$env);
    ck($plan['proposed_mode']===$mode&&$plan['proposed_source']===$level,'proposal precedence '.$level);
    ck($plan['original_checks_preserved']&&!$plan['effective_policy_changed']&&!$plan['activation_supported']&&!$plan['authorization_conferred']&&!$plan['automatic_fallback'],'proposal cannot authorize '.$level);
}
ck($c::proposed_mode(['central'=>'unknown'],'exampleco','staging') instanceof WP_Error,'reject unknown mode');
ck($c::proposed_mode($proposal,'exampleco','unknown') instanceof WP_Error,'reject unknown environment');
ck($c::proposed_mode(['central'=>'independent','environments'=>['*:staging'=>'hybrid']],'exampleco','staging') instanceof WP_Error,'reject wildcard');
ck($c::proposed_mode(['central'=>'independent','activate'=>true],'exampleco','staging') instanceof WP_Error,'reject activation input');
