<?php
if ( ! defined( 'ABSPATH' ) ) exit(1);
require_once dirname(__DIR__) . '/includes/class-mad4b-scp-resource-registry.php';
function rr_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
rr_check(current_user_can('manage_options'),'administrator read scope');
$d=MAD4B_SCP_Resource_Registry::discover();
rr_check(!is_wp_error($d)&&!$d['authorizing']&&!$d['conflicts'],'native registry discovery');
$total=0;
foreach($d['families'] as $family){
    $name=$family['family'];$offset=0;$ids=array();$sha=null;
    do {
        $r=MAD4B_SCP_Resource_Registry::inventory(array('family'=>$name,'limit'=>50,'offset'=>$offset,'snapshot_sha256'=>$sha));
        if(is_wp_error($r))throw new RuntimeException($name.':'.$r->get_error_code());
        if($sha!==null&&$sha!==$r['snapshot_sha256'])throw new RuntimeException('snapshot changed');
        $sha=$r['snapshot_sha256'];
        foreach($r['items'] as $item){
            if(isset($ids[$item['id']]))throw new RuntimeException('duplicate page item');
            $ids[$item['id']]=true;
        }
        $offset=$r['next_offset'];
    }while($offset!==null);
    rr_check(count($ids)===$r['total']&&!$r['write_qualified'],$name.' complete stable inventory '.count($ids));
    $total+=count($ids);
}
echo 'TOTAL_RESOURCES='.$total.PHP_EOL;
rr_check(is_wp_error(MAD4B_SCP_Resource_Registry::inventory(array('family'=>'query','offset'=>1,'snapshot_sha256'=>str_repeat('0',64)))),'stale cursor rejected');
$ext=static function($ds){$ds[]=array('family'=>'fixture_extension','provider'=>'fixture','storage'=>'fixture','reader'=>static function(){return array(array('id'=>'dynamic','name'=>'Dynamic','definition_sha256'=>str_repeat('a',64),'private_payload'=>'not returned'));});return $ds;};
add_filter('mad4b_scp_resource_family_declarations',$ext);
$e=MAD4B_SCP_Resource_Registry::discover();
rr_check(in_array('fixture_extension',array_column($e['families'],'family'),true)&&$e['registry_sha256']!==$d['registry_sha256'],'new family dynamically discovered');
$r=MAD4B_SCP_Resource_Registry::inventory(array('family'=>'fixture_extension'));
rr_check($r['total']===1&&!isset($r['items'][0]['private_payload']),'extension inventory contract projection');
add_filter('mad4b_scp_resource_family_declarations',$ext,11);
$e=MAD4B_SCP_Resource_Registry::discover();
rr_check(in_array('fixture_extension',$e['conflicts'],true)&&is_wp_error(MAD4B_SCP_Resource_Registry::inventory(array('family'=>'fixture_extension'))),'duplicate family quarantined');
remove_filter('mad4b_scp_resource_family_declarations',$ext,11);
remove_filter('mad4b_scp_resource_family_declarations',$ext);
rr_check(MAD4B_SCP_Resource_Registry::discover()['registry_sha256']===$d['registry_sha256'],'extension removal restores catalog');
$uid=get_current_user_id();wp_set_current_user(0);
try{rr_check(is_wp_error(MAD4B_SCP_Resource_Registry::discover())&&is_wp_error(MAD4B_SCP_Resource_Registry::inventory(array('family'=>'query'))),'anonymous access rejected');}
finally{wp_set_current_user($uid);}
