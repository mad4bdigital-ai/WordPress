<?php
/** Actual native authority and Composition callback contract. No role writes. */
define('ABSPATH',__DIR__);$GLOBALS['caps']=[];$GLOBALS['routes']=[];$GLOBALS['menus']=[];
function current_user_can($c,...$a){return in_array($c,$GLOBALS['caps'],true);}
function user_can($id,$c,...$a){return $id===7&&current_user_can($c);}
function add_action(...$a){}function add_filter(...$a){}
function register_rest_route($ns,$route,$args){$GLOBALS['routes'][$route]=$args;}
function add_management_page($title,$menu,$cap,$slug,$cb){$GLOBALS['menus'][$slug]=$cap;}
class WP_REST_Server {const READABLE='GET';}class WP_Error {public function __construct(public string $code, ...$args){}}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__);require dirname($root).'/mad4b-platform/modules/authority/003-mad4b-lifecycle-access.php';
foreach(['CommerceEngineInspector','CommerceEngineDashboard','CommerceTenantBindingAudit','CommercialExecutionPreflight','CompanyManagementRest'] as $name)require $root.'/includes/'.$name.'.php';
use Commerce\Composition\{LifecycleAccess,CommerceEngineInspector,CommerceEngineDashboard,CommerceTenantBindingAudit,CommercialExecutionPreflight,CompanyManagementRest};
CommerceEngineInspector::routes();CommerceTenantBindingAudit::routes();$view=$GLOBALS['routes']['/management/engines']['permission_callback'];$bind=$GLOBALS['routes']['/management/commerce-binding-audit']['permission_callback'];
foreach([[[],false,false,false,'do_not_allow'],[['manage_options','manage_woocommerce'],true,true,false,'manage_options'],[['commerce_view_lifecycle'],true,false,false,'commerce_view_lifecycle'],[['commerce_view_lifecycle','manage_woocommerce'],true,true,false,'commerce_view_lifecycle'],[['commerce_manage_pricing'],false,false,true,'do_not_allow'],[['manage_woocommerce'],false,false,false,'do_not_allow']] as [$caps,$v,$b,$p,$menu]){$GLOBALS['caps']=$caps;CommerceEngineDashboard::menu();ck($view()===$v&&$bind()===$b&&CommercialExecutionPreflight::allowed()===$p&&$GLOBALS['menus']['commerce-engine-diagnostics']===$menu,'actor '.json_encode($caps));}
$GLOBALS['caps']=['commerce_view_lifecycle'];ck(CompanyManagementRest::inspectorContext()->code==='management_engine_admin_required','operations context still requires operations capability');ck(!LifecycleAccess::can('commerce_manage_pricing')&&!LifecycleAccess::can('commerce_manage_pricing',7),'viewer no finance grant');
