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
