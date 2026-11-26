<?php
// Hermetic contract for package ID and tier discovery from native source records.
define('ABSPATH','/fixture/');
class WP_Error {function __construct(public string $code){}}
class WP_Term {function __construct(public int $term_id,public string $name){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){} function add_filter(...$a){} function do_action(...$a){}
function get_post_type($id){return in_array((int)$id,[777,778,888,999,700,800,900],true)?'tours-and-activities':false;}
function wp_get_object_terms($id,$taxonomy,$args){return in_array((int)$id,[700,800],true)?['packages']:[];}
function apply_filters($k,$v,...$a){
 if($k==='wpml_current_language'||$k==='wpml_default_language')return 'en';
 if($k==='wpml_object_id'){
  $id=(int)$v;$type=$a[0]??'';
  if($type==='tours-and-activities')return [777=>700,778=>700,888=>800,999=>900][$id]??$id;
  if($type==='package_levels')return $id===13?10:$id;
 }
 return $v;
}
$GLOBALS['can_manage']=true;
function current_user_can($cap,$id=null){if($cap==='manage_options')return $GLOBALS['can_manage'];if($cap==='edit_post')return in_array((int)$id,[700,800],true);return false;}
function get_posts($args){$GLOBALS['query']=$args;return [777,778,888,999];}
function get_post_status($id){return in_array((int)$id,[700,800],true)?'publish':'draft';}
function get_terms($args){$GLOBALS['terms_query']=$args;return [new WP_Term(10,'Silver'),new WP_Term(11,'Gold'),new WP_Term(12,'Gold'),new WP_Term(13,'Silver')];}
function get_term($id,$taxonomy){return [10=>new WP_Term(10,'Silver'),11=>new WP_Term(11,'Gold'),12=>new WP_Term(12,'Gold'),13=>new WP_Term(13,'Silver')][$id]??null;}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php';
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-pricing-registry/includes/package-component-readiness.php';
$c=MAD4B_Package_Component_Readiness_V1::class;
function ck($ok,$name){if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;}
$x=$c::catalog();
ck($x['tours']===[700,800],'dynamic canonical tours discovered and deduplicated');
ck($x['tiers']===[10=>'Silver',11=>'Gold (#11)',12=>'Gold (#12)'],'native tier IDs and duplicate labels retained');
ck(($GLOBALS['query']['meta_key']??'')===MAD4B_Package_Stage_Rate_Guard_V1::SOURCE,'catalog anchored to native package source marker');
ck(($GLOBALS['query']['posts_per_page']??0)===-1&&($GLOBALS['query']['fields']??'')==='ids'&&($GLOBALS['query']['no_found_rows']??false)===true,'complete efficient ID-only catalogue query');
ck(($GLOBALS['terms_query']['taxonomy']??'')==='package_levels'&&($GLOBALS['terms_query']['hide_empty']??null)===false&&($GLOBALS['terms_query']['suppress_filter']??false)===true,'all native package levels considered across WPML languages');
$GLOBALS['can_manage']=false;
$denied=$c::catalog();
ck($denied===['tours'=>[],'tiers'=>[]],'unauthorized catalog returns empty');
echo "PACKAGE_CATALOG_DYNAMIC: PASS 6\n";
