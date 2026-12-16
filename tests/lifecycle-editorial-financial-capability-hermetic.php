<?php
define('ABSPATH',__DIR__);
$GLOBALS['caps']=[];$GLOBALS['hooks']=[];$GLOBALS['posts']=[1=>'tours-and-activities',2=>'properties',3=>'units',4=>'transportations',5=>'tour-rates',6=>'property-rates',7=>'transport-rates',8=>'elementor_library'];
function add_filter($name,$fn,$priority=10,$args=1){$GLOBALS['hooks'][$name][]=[$fn,$priority,$args];}
function add_action(...$a){}
function current_user_can($cap,...$a){return in_array($cap,$GLOBALS['caps'],true);}
function user_can($id,$cap,...$a){return $id===1&&current_user_can($cap);}
function get_post_type($id){return $GLOBALS['posts'][$id]??false;}
function get_option($k,$d=null){return $d;}
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
require $argv[1]??dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/authority/003-mad4b-lifecycle-access.php';
$c='MAD4B_Lifecycle_Access';
function mapped($caps,$id){foreach($GLOBALS['hooks']['map_meta_cap']??[] as [$fn])$caps=$fn($caps,'edit_post',1,[$id]);return $caps;}
$GLOBALS['caps']=['manage_options','edit_posts','edit_published_posts','edit_others_posts'];
foreach([1,2,3,4] as $id){
 ck(mapped(['edit_others_posts','edit_published_posts'],$id)===['edit_others_posts','edit_published_posts'],'native editorial mapping '.$id);
 ck(mapped(['do_not_allow'],$id)===['do_not_allow'],'native denial preserved '.$id);
}
foreach(['commerce_manage_pricing','commerce_manage_policies','commerce_publish_rates','commerce_manage_advances','commerce_manage_accounting'] as $cap){
 ck(!$c::can($cap)&&!$c::can($cap,1),'admin is not financial grant '.$cap);
}
foreach([1,2,3,4] as $id)ck($c::financialMeta(null,$id,'rank_math_primary_destination')===null,'SEO metadata unaffected '.$id);
foreach(['start_price','tour_base_currency','tour_price_unit'] as $key)ck($c::financialMeta(null,1,$key)===false,'financial field denied '.$key);
foreach([5,6,7] as $id)ck($c::financialMeta(null,$id,'double_price')===false,'rate financial field denied '.$id);
ck($c::financialMeta(null,1,'_commerce_request_advance_policy')===false,'policy denied');
ck($c::financialMeta(true,1,'start_price')===false,'positive prior hook not a finance grant');
$GLOBALS['caps']=['commerce_manage_pricing'];
ck($c::can('commerce_manage_pricing')&&$c::can('commerce_manage_pricing',1),'explicit pricing capability');
ck(mapped(['edit_others_posts'],$id=1)===['edit_others_posts'],'pricing does not grant general content edit');
ck($c::financialMeta(null,1,'start_price')===null,'explicit price metadata authorization');
ck($c::financialMeta(false,1,'start_price')===false,'prior denial preserved');
ck(!$c::can('commerce_manage_policies'),'pricing does not grant policy');
$GLOBALS['caps']=['commerce_manage_policies'];
ck($c::financialMeta(null,1,'_commerce_request_advance_policy')===null,'explicit policy permission');
ck($c::financialMeta(null,1,'start_price')===false,'policy does not grant pricing');
foreach(['tour-rates','property-rates','transport-rates'] as $type){$v=$c::cpt([],$type);ck($v['capability_type']===['commerce_rate','commerce_rates']&&$v['map_meta_cap']===true,'rate CPT '.$type);}
ck($c::cpt([], 'elementor_library')['capability_type']===['commerce_template','commerce_templates'],'template capability mapping unchanged');
ck($c::roleSchemaStatus()['wordpress_role_grants_modified']===false,'URE ownership unchanged');
foreach(['add_post_metadata','update_post_metadata','delete_post_metadata'] as $hook)ck(count($GLOBALS['hooks'][$hook]??[])===1,'registered financial guard '.$hook);

// The inheritance review does not grant a role, restore a denial or elevate finance.
$GLOBALS['review_roles']=[
 'administrator'=>(object)['capabilities'=>['edit_posts'=>true,'edit_others_posts'=>true,'edit_published_posts'=>true,'edit_others_commerce_rates'=>false,'edit_commerce_templates'=>true]],
 'master_admin'=>(object)['capabilities'=>['edit_posts'=>true,'edit_published_posts'=>false]],
];
function get_role($name){return $GLOBALS['review_roles'][$name]??null;}
$before=serialize($GLOBALS['review_roles']);
$v=$c::editorialInheritanceReview();$a=$v['roles']['administrator']['capabilities'];$m=$v['roles']['master_admin']['capabilities'];
ck($a['edit_commerce_rates']['state']==='review_missing_grant','administrator rate edit review');
ck($a['edit_published_commerce_rates']['state']==='review_missing_grant','administrator published rate review');
ck($a['edit_others_commerce_rates']['state']==='explicitly_denied','explicit role denial preserved');
ck($a['edit_commerce_templates']['state']==='granted','existing template grant preserved');
ck($m['edit_published_commerce_rates']['state']==='base_capability_missing','master admin source permission required');
ck($m['edit_commerce_rates']['state']==='review_missing_grant','master admin independent review');
ck(count($a)===6&&count($m)===6,'only editorial capability mappings');
foreach(['commerce_manage_pricing','commerce_manage_policies','commerce_publish_rates','publish_commerce_rates','delete_commerce_rates','read_private_commerce_rates'] as $cap)ck(!isset($a[$cap],$m[$cap])&&!array_key_exists($cap,$a)&&!array_key_exists($cap,$m),'no inheritance of '.$cap);
ck($v['automatic_grants']===false&&$v['financial_grants']===false&&$v['write_authorized']===false,'review cannot grant capabilities');
ck($before===serialize($GLOBALS['review_roles']),'role review preserves role data');
unset($GLOBALS['review_roles']['master_admin']);
$v=$c::editorialInheritanceReview();ck($v['roles']['master_admin']===['exists'=>false,'capabilities'=>[]],'missing master admin not created');

 // Reconciliation is a review and native URE handoff, never an alternate grant API.
 class URE_Core {public static function get_plugin_file(){return 'user-role-editor.php';}}
 function is_network_admin(){return $GLOBALS['network_admin']??false;}
 $GLOBALS['caps']=['manage_options'];
 ck($c::roleReconciliationReview()['state']==='permission_denied','URE editor permission required');
 $GLOBALS['caps']=['ure_edit_roles'];
 ck($c::roleReconciliationReview()['state']==='permission_denied','site administrator permission required');
 $GLOBALS['caps']=['manage_options','ure_edit_roles'];
 $GLOBALS['network_admin']=true;
 ck($c::roleReconciliationReview()['state']==='permission_denied','network admin not site-local review');
 $GLOBALS['network_admin']=false;
 $GLOBALS['review_roles']['master_admin']=(object)['capabilities'=>['edit_posts'=>true,'commerce_manage_pricing'=>false]];
 $before=serialize($GLOBALS['review_roles']);
 $r=$c::roleReconciliationReview();
 ck($r['state']==='review_only'&&$r['write_authorized']===false,'explicit review only');
 $domain=[];foreach($c::definitions() as [$label,$definitionCaps])foreach($definitionCaps as $cap)$domain[$cap]=true;
 ck(count($r['roles']['administrator']['capabilities'])===count($domain),'all domain capabilities derived from definitions');
 ck($r['roles']['administrator']['capabilities']['commerce_manage_pricing']['action']==='explicit_financial_review','missing financial grant explicit review');
 ck($r['roles']['master_admin']['capabilities']['commerce_manage_pricing']['action']==='preserve_denial','financial denial preserved');
 ck($r['roles']['administrator']['capabilities']['edit_commerce_templates']['action']==='keep','existing grant preserved');
 ck($r['roles']['administrator']['capabilities']['edit_others_commerce_rates']['action']==='preserve_denial','editorial denial preserved');
 ck($r['explicit_denial_count']===2,'exact explicit denial count');
 ck($before===serialize($GLOBALS['review_roles']),'review never changes roles');
 $GLOBALS['review_roles']['administrator']->capabilities['commerce_manage_pricing']=true;
 $after=$c::roleReconciliationReview();
 ck($after['state']==='review_only','actor retains URE review permissions after fixture enumeration');
 ck($after['roles']['administrator']['capabilities']['commerce_manage_pricing']['state']==='granted','fresh readback observes exact grant');
 ck($after['missing_count']===$r['missing_count']-1,'fresh readback reflects external URE grant');
 unset($GLOBALS['review_roles']['master_admin']);
 ck($c::roleReconciliationReview()['roles']['master_admin']===['exists'=>false,'capabilities'=>[]],'missing role remains missing');

 
// Global Control Plane health is diagnostic, not native editor admission.
// Exercise the real local capability hook while the projection observes
// independently simulated checkpoint states. No governed writer is invoked.
class MAD4B_SCP_Staging_Write_Authority {
 public static function status(){return ['status'=>$GLOBALS['checkpoint_state']];}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-authority-health-projection.php';
foreach(['manifest_missing','identity_incomplete','ready'] as $state){
 $GLOBALS['checkpoint_state']=$state;
 $health=MAD4B_SCP_Authority_Health_Projection::authority_status();
 ck($health['nhi_mutation_required']===true&&$health['nhi_mutation_scope']==='control_plane_governed_mutations','governed mutation requirement preserved '.$state);
 ck($health['status']==='blocked'&&$health['current_write_authority_evaluated']===false&&$health['per_ability_authorization_required']===true,'read-only health does not authorize a remote write '.$state);
 ck($health['staging_write_authority']['status']===$state,'checkpoint diagnostic preserved '.$state);
 ck($health['native_wordpress_editorial_permission']==='not_evaluated_by_this_projection','local permission not inferred from global health '.$state);
 ck($health['plugin_release_provenance_scope']==='package_release_and_governed_admission_not_local_editorial_verdict','release provenance not a local verdict '.$state);
 $GLOBALS['caps']=['edit_posts','edit_published_posts','commerce_manage_pricing'];
 ck(mapped(['edit_published_posts'],1)===['edit_published_posts'],'local editor mapping remains native '.$state);
 ck($c::financialMeta(null,1,'start_price')===null,'local pricing capability remains effective '.$state);
 ck($c::financialMeta(false,1,'start_price')===false,'prior denial survives '.$state);
 $GLOBALS['caps']=['manage_options','edit_posts'];
 ck($c::financialMeta(null,1,'start_price')===false,'missing financial capability still denied '.$state);
 ck(mapped(['do_not_allow'],1)===['do_not_allow'],'native denial survives '.$state);
}
