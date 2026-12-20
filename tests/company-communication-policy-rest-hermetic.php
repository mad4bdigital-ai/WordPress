<?php
/**
 * Source-owned company communication, sender and operations REST fences.
 * Exercises native WordPress route registrations, no messages sent or edits.
 */
define('ABSPATH',__DIR__.'/');
$GLOBALS['tenant_hooks']=array();
$GLOBALS['tenant_routes']=array();
$GLOBALS['tenant_perm']=false;
$GLOBALS['tenant_writes']=0;
function add_action($name,$callback,$priority=10,$argc=1){
 $GLOBALS['tenant_hooks'][$name][]=$callback;
}
function add_filter($name,$callback,$priority=10,$argc=1){
 $GLOBALS['tenant_hooks'][$name][]=$callback;
}
function register_rest_route($ns,$route,$cfg){
 $id=trim($ns,'/').'/'.ltrim($route,'/');
 $GLOBALS['tenant_routes'][$id][]=$cfg;
}
function current_user_can($cap){return $cap==='mad4b_manage_company_operations' && $GLOBALS['tenant_perm'];}
function get_option($key,$default=array()){return $default;}
function update_option($key,$value,$autoload=false){++$GLOBALS['tenant_writes'];throw new RuntimeException('Unexpected option write');}
class WP_Error {
 public function __construct($c,$message='',$data=array()){}
}
function check_company_rest($cond,$reason){
 if(!$cond)throw new RuntimeException('FAIL COMPANY COMMUNICATION REST: '.$reason);
}
$inc=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/';
$owner_core=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-company-communication.php';
$owner_compat=dirname(__DIR__).'/wp-content/plugins/mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-communication.php';
if (($argv[1]??'')==='compat-first') { require_once $owner_compat; }
else { require_once $owner_core; }
$owner_hooks_before=$GLOBALS['tenant_hooks'];
require_once $owner_core;
require_once $owner_compat;
if (realpath((new ReflectionClass('MAD4B_SCP_Company_Communication'))->getFileName())!==realpath($owner_core)
    || $owner_hooks_before!==$GLOBALS['tenant_hooks']) {
    throw new RuntimeException('Canonical owner or duplicate registration mismatch: company-communication');
}
$owner_core=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-company-communication-team.php';
$owner_compat=dirname(__DIR__).'/wp-content/plugins/mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-communication-team.php';
if (($argv[1]??'')==='compat-first') { require_once $owner_compat; }
else { require_once $owner_core; }
$owner_hooks_before=$GLOBALS['tenant_hooks'];
require_once $owner_core;
require_once $owner_compat;
if (realpath((new ReflectionClass('MAD4B_SCP_Company_Communication_Team'))->getFileName())!==realpath($owner_core)
    || $owner_hooks_before!==$GLOBALS['tenant_hooks']) {
    throw new RuntimeException('Canonical owner or duplicate registration mismatch: company-communication-team');
}
$owner_core=$inc.'class-mad4b-scp-company-sender-policy.php';
$owner_compat=dirname(__DIR__).'/wp-content/plugins/mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-sender-policy.php';
if (($argv[1]??'')==='compat-first') { require_once $owner_compat; }
else { require_once $owner_core; }
$owner_hooks_before=$GLOBALS['tenant_hooks'];
require_once $owner_core;
require_once $owner_compat;
check_company_rest(realpath((new ReflectionClass('MAD4B_SCP_Company_Sender_Policy'))->getFileName())===realpath($owner_core)
    && $owner_hooks_before===$GLOBALS['tenant_hooks'], 'Sender policy owner or registration changed');
check_company_rest(count($GLOBALS['tenant_hooks']['pre_wp_mail']??[])===1, 'Mail guard not registered exactly once');
$owner_core=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-company-operations-policy.php';
$owner_compat=dirname(__DIR__).'/wp-content/plugins/mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-operations-policy.php';
if (($argv[1]??'')==='compat-first') { require_once $owner_compat; }
else { require_once $owner_core; }
$owner_hooks_before=$GLOBALS['tenant_hooks'];
require_once $owner_core;
require_once $owner_compat;
if (realpath((new ReflectionClass('MAD4B_SCP_Company_Operations_Policy'))->getFileName())!==realpath($owner_core)
    || $owner_hooks_before!==$GLOBALS['tenant_hooks']) {
    throw new RuntimeException('Canonical owner or duplicate registration mismatch: company-operations-policy');
}
// The generic company communication class must not compete with the
// exact-feed resolver, which owns the original Fluent Forms routing hook.
check_company_rest(empty($GLOBALS['tenant_hooks']['fluentform/email_to']),
 'Generic company communication must not register a competing Fluent Forms filter');
check_company_rest(count($GLOBALS['tenant_hooks']['rest_api_init']??array())>=4,
 'Original four company source classes must register their REST handlers');
foreach($GLOBALS['tenant_hooks']['rest_api_init'] as $cb)call_user_func($cb);
$expected=array(
 'mad4b/v1/admin/company-communication'=>array('GET'),
 'mad4b/v1/admin/company-communication/preview'=>array('POST'),
 'mad4b/v1/admin/company-communication/team'=>array('GET'),
 'mad4b/v1/admin/company-communication/users'=>array('GET'),
 'mad4b/v1/admin/company-sender-policy'=>array('GET','PATCH'),
 'mad4b/v1/admin/company-sender-policy/preview'=>array('POST'),
 'mad4b/v1/admin/company-policies'=>array('GET','PATCH'),
 'mad4b/v1/admin/site-options'=>array('GET'),
 'mad4b/v1/admin/site-options/(?P<page>[a-z0-9_-]+)'=>array('GET','PATCH'),
 'mad4b/v1/admin/domain-policies'=>array('GET'),
 'mad4b/v1/admin/domain-policies/(?P<policy>[a-z0-9_-]+)'=>array('GET','PATCH'),
 'mad4b/v1/admin/options-retention'=>array('GET'),
 'mad4b/v1/admin/options-retention/prune'=>array('POST'),
 'mad4b/v1/admin/large-option-store'=>array('GET'),
 'mad4b/v1/admin/large-option-store/migrate'=>array('POST'),
);
check_company_rest(count($GLOBALS['tenant_routes'])===15,
 'Unexpected dynamic native company endpoint count');
foreach($expected as $route=>$methods){
 $roots=$GLOBALS['tenant_routes'][$route]??array();
 $rows=array();
 foreach($roots as $r) {
    if(isset($r['methods']))$rows[]=$r;
    else foreach($r as $sub)if(isset($sub['methods']))$rows[]=$sub;
 }
 check_company_rest(count($rows)===count($methods),
  'Unexpected method/route registration count at '.$route);
 $actual=array();
 foreach($rows as $row) {
    $actual[]=$row['methods'];
    check_company_rest(isset($row['callback']) && is_callable($row['callback']),
      'Missing actual WordPress provider callback on '.$route);
    check_company_rest(isset($row['permission_callback'])
      && is_callable($row['permission_callback']),
      'Missing original scoped permission callback on '.$route);
    check_company_rest(call_user_func($row['permission_callback'])===false,
      'Unenrolled user was given company settings/email/operations permission '.$route);
    $GLOBALS['tenant_perm']=true;
    check_company_rest(call_user_func($row['permission_callback'])===true,
      'Authorized company-only capability should admit scoped route '.$route);
    $GLOBALS['tenant_perm']=false;
 }
 sort($actual);sort($methods);
 check_company_rest($actual===$methods,'Unexpected HTTP methods on '.$route);
}
$policy=MAD4B_SCP_Company_Operations_Policy::get();
check_company_rest(($policy['hard_delete_policy']??'')==='disabled',
 'Hard deletion must be disabled by default without an approved tenant policy');
check_company_rest($GLOBALS['tenant_writes']===0,'Registration must never send email or change company settings');
echo "PASS: COMPANY_SETTINGS_COMMUNICATION_REST 7 endpoints and 9 scoped HTTP methods\n";
