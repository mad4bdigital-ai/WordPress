<?php
/** Isolated source declaration discovery; no callbacks executed or WP state changed. */
define('ABSPATH',__DIR__.'/');
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
class MAD4B_SCP_Policy {
    public static bool $allowed=false;
    public static function can_admin(){return self::$allowed;}
    public static function can_read(){return self::$allowed;}
}
function current_user_can($cap){return $cap==='manage_options'&&MAD4B_SCP_Policy::$allowed;}
$GLOBALS['families']=[];
function apply_filters($name,$value){return $name==='mad4b_scp_resource_family_declarations'?$GLOBALS['families']:$value;}
require dirname(__DIR__).'/includes/class-mad4b-scp-progressive-operation-discovery.php';
$c=MAD4B_SCP_Progressive_Operation_Discovery::class;
ck($c::resource_operation_catalog()['state']==='SOURCE_PERMISSION_REQUIRED','original admin and read required');
MAD4B_SCP_Policy::$allowed=true;
ck($c::resource_operation_catalog()['state']==='RESOURCE_REGISTRY_UNAVAILABLE','missing original provider stays unavailable');
require dirname(__DIR__).'/includes/class-mad4b-scp-resource-registry.php';
$one=['family'=>'fixture_query','provider'=>'fixture','storage'=>'native_definition_table','reader'=>static function(){throw new RuntimeException('reader must not run');},'coverage'=>'definition_digest'];
$GLOBALS['families']=[$one];
$r=$c::resource_operation_catalog();
ck($r['state']==='RESOURCE_FAMILIES_OBSERVED'&&count($r['operations'])===1,'actual registry declaration discovered');
ck($r['unified_host_review_observed']===false&&!$r['resource_discovery_complete'],'host review not inferred');
$selected=$c::select($r,'',null,0,['resource_kind'=>'fixture_query']);
ck($selected['match_count']===1&&$selected['auto_selection']===null,'original filtering without dispatch');
ck(!$selected['results'][0]['available']&&!$selected['results'][0]['authorizing'],'no execution claim');
$GLOBALS['families'][]=array_replace($one,['family'=>'future_family','storage'=>'shared_option']);
$r=$c::resource_operation_catalog();
ck(count($r['operations'])===2,'future provider family dynamically discovered');
ck($c::select($r,'',null,0,[],'source_family')['group_count']===2,'storage grouping uses existing facets');
$GLOBALS['families'][]=$one;
$r=$c::resource_operation_catalog();
ck(count($r['operations'])===1&&$r['resource_source_coverage']['conflict_count']===1,'original registry conflict preserved');
