<?php
define('ABSPATH',__DIR__);define('ICL_SITEPRESS_VERSION','fixture');
function add_action($h,$cb,$p=10){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_submenu_page(...$a){$GLOBALS['menus'][]=$a;}
function current_user_can($c){return false;}
function sanitize_key($s){return strtolower($s);}
function absint($s){return abs((int)$s);}
function apply_filters($h,$v,...$a){return $h==='wpml_element_language_code'?'fr':($h==='wpml_post_language_details'?['language_code'=>'es']:$v);}
class MAD4B_SCP_Content_Readiness_Alerts{const PAGE='mad4b-content-readiness-alerts';static function render(){}}
class MAD4B_SCP_Readiness_Workflow_Options{const PAGE='mad4b-content-readiness-workflow';static function render(){}}
class MAD4B_SCP_Content_Completeness{const PAGE='mad4b-content-completeness';static function render(){}}
require dirname(__DIR__).'/includes/class-mad4b-scp-admin-route-registry.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-readiness-integrations.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-readiness-scopes.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
MAD4B_SCP_Readiness_Integrations::boot();MAD4B_SCP_Readiness_Scopes::boot();
ck(empty($GLOBALS['menus']),'no eager menus');$hooks=array_values(array_filter($GLOBALS['hooks'],fn($r)=>$r[0]==='admin_menu'));
ck(count($hooks)===2&&$hooks[0][2]===34&&$hooks[1][2]===35,'parent-first schedule');
foreach($hooks as $h)call_user_func($h[1]);
ck(count($GLOBALS['menus'])===4,'four native routes');
foreach($GLOBALS['menus'] as $m)ck($m[3]==='mad4b_manage_company_operations','existing company capability preserved');
ck(!MAD4B_SCP_Readiness_Integrations::can_manage(),'no implicit permission');
$l=new ReflectionMethod('MAD4B_SCP_Readiness_Scopes','lang');
ck($l->invoke(null,['object_id'=>17,'post_type'=>'term:destination'])==='fr','taxonomy language');
ck($l->invoke(null,['object_id'=>17,'post_type'=>'post'])==='es','post language');
