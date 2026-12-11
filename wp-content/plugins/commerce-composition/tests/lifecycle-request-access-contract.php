<?php
/** Exercise the real registered callbacks with existing domain authority; never access live data. */
define('ABSPATH',__DIR__);$GLOBALS['caps']=[];$GLOBALS['routes']=[];$GLOBALS['menus']=[];$GLOBALS['enabled']=true;
function current_user_can($cap,...$a){return in_array($cap,$GLOBALS['caps'],true);}
function user_can($id,$cap,...$a){return $id===7&&current_user_can($cap);}
function add_action(...$a){}function add_filter(...$a){}
function __($text,$domain=null){return $text;}
function is_wp_error($value){return $value instanceof WP_Error;}
function get_option($key,$default=false){return match($key){'commerce_composition_request_review_enabled'=>$GLOBALS['enabled'],'commerce_request_supplier_owner_registry'=>['enabled'=>true,'capability'=>'fixture_supplier_access','readiness_class'=>'FixtureSupplier'],default=>$default};}
function apply_filters($hook,$value,...$a){return $value;}
function register_rest_route($ns,$path,$args){$GLOBALS['routes'][$path]=$args;}
function add_management_page($a,$b,$cap,$slug,$cb){$GLOBALS['menus'][$slug]=$cap;}
function add_menu_page($a,$b,$cap,$slug,$cb,...$rest){$GLOBALS['menus'][$slug]=$cap;}
class WP_REST_Server {const READABLE='GET';const CREATABLE='POST';}class WP_Error {public function __construct(public string $code,...$args){}}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__);if(($argv[1]??'')!=='missing-owner')require dirname($root).'/mad4b-platform/modules/authority/003-mad4b-lifecycle-access.php';
foreach(['ContactBridge','ContactBridgeAdmin','ContactBridgeUi','RequestContactEvidence','RequestReview','RequestReviewAdmin','RequestReviewApi','RequestSupplierReadiness','IntakeCaseApi','IntakeCaseRegistry','IntakeOrderDraft'] as $name)require $root.'/includes/'.$name.'.php';
use Commerce\Composition\{LifecycleAccess,ContactBridge,ContactBridgeAdmin,ContactBridgeUi,RequestContactEvidence,RequestReview,RequestReviewAdmin,RequestReviewApi,RequestSupplierReadiness,IntakeCaseApi,IntakeOrderDraft};
ContactBridgeUi::routes();RequestReviewApi::routes();IntakeCaseApi::routes();$r=$GLOBALS['routes'];$review='/request-reviews/(?P<request_id>[1-9][0-9]*)';$intake='/intake-cases/(?P<request_id>[1-9][0-9]*)';
$checks=static function()use($r,$review,$intake){return [$r['/contact-relations'][0]['permission_callback'](),$r['/contact-relations/(?P<contact_id>[1-9][0-9]*)']['permission_callback'](),$r['/request-reviews']['permission_callback'](),$r[$review.'/contact'][1]['permission_callback'](),$r[$review.'/task'][1]['permission_callback'](),$r[$review.'/supplier-readiness']['permission_callback'](),$r[$intake][1]['permission_callback'](),$r[$intake.'/order-draft'][1]['permission_callback']()];};
if(($argv[1]??'')==='missing-owner'){$GLOBALS['caps']=['manage_options','manage_woocommerce','commerce_manage_crm'];ck($checks()===array_fill(0,8,false),'missing authority fails closed');exit;}
foreach([[[],[false,false,false,false,false,false,false,false]],[['commerce_manage_crm'],[true,true,false,true,false,false,false,false]],[['commerce_review_requests'],[false,false,true,false,false,false,false,false]],[['commerce_review_requests','commerce_manage_request_tasks'],[false,false,true,false,true,false,false,false]],[['commerce_manage_operations'],[false,false,false,false,false,true,true,false]],[['commerce_manage_operations','manage_woocommerce'],[false,false,false,false,false,true,true,true]],[['manage_options'],[true,true,true,true,true,true,true,false]],[['manage_options','manage_woocommerce'],[true,true,true,true,true,true,true,true]],[['commerce_manage_pricing'],[false,false,false,false,false,false,false,false]]] as [$caps,$expected]){$GLOBALS['caps']=$caps;ck($checks()===$expected,'route capabilities '.json_encode($caps));}
$GLOBALS['caps']=['commerce_manage_crm'];ContactBridgeAdmin::menu();RequestReviewAdmin::menu();ck($GLOBALS['menus']['commerce-contact-relations']==='commerce_manage_crm'&&$GLOBALS['menus']['commerce-request-reviews']==='do_not_allow','CRM menu separated from review');
$GLOBALS['caps']=['commerce_review_requests'];ck(!LifecycleAccess::can('commerce_approve_request_processing'),'review alone does not approve');ck(ContactBridge::link(1,'fixture',1,'requester')->code==='contact_bridge_permission_denied','direct contact write denied');ck(ContactBridge::forContact(1)->code==='contact_bridge_permission_denied','direct contact read denied');ck(RequestContactEvidence::preview(1)->code==='request_contact_access_denied','direct contact projection denied');
$GLOBALS['caps']=['commerce_manage_operations'];ck(RequestSupplierReadiness::preview(1)->code==='request_supplier_operator_forbidden','supplier-specific capability remains required');ck(IntakeOrderDraft::preview(1)->code==='intake_order_operator_forbidden','Woo capability remains required');
$GLOBALS['caps']=['manage_options','manage_woocommerce'];$GLOBALS['enabled']=false;ck($checks()===[true,true,false,false,false,false,false,false],'disabled request workflows remain disabled');
