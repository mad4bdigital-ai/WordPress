<?php
/** Pure callback/load-order fixture; no WordPress boot, database or network. */
define('ABSPATH','/fixture/');
$mode=$argv[1]??'';
if(!in_array($mode,['portable','legacy','coexist'],true))exit(2);
$GLOBALS['hooks']=[];$GLOBALS['routes']=[];$GLOBALS['caps']=[];
function add_filter($hook,$cb,$priority=10,$accepted=1){$GLOBALS['hooks'][$hook][]=[$cb,$priority,$accepted];}
function add_action($hook,$cb,$priority=10,$accepted=1){add_filter($hook,$cb,$priority,$accepted);}
function current_user_can($cap){return in_array($cap,$GLOBALS['caps'],true);}
function get_option($name,$default=null){return $name==='active_plugins'&&$GLOBALS['mode']==='coexist'?['mad4b-distribution-connectors/mad4b-distribution-connectors.php']:$default;}
function register_rest_route($ns,$route,$args){$GLOBALS['routes'][$ns.$route][]=$args;}
$legacy=$argv[2]??'';
if($mode!=='portable'){
    if(!is_file($legacy)||hash_file('sha256',$legacy)!=='f7ece0714c43f8ee6b9d4a35386b96b975b61d65fcbfe8c83a14488e282e476a')exit(2);
    require $legacy;
}
$checks=0;
function check($v,$name){global $checks;$checks++;if(!$v)throw new RuntimeException($name);}
if($mode==='coexist')check(!class_exists('MAD4B_Meta_Catalog_Adapter_V1',false),'legacy defers to active portable owner');
if($mode!=='legacy')require __DIR__.'/../wp-content/plugins/mad4b-distribution-connectors/includes/class-mad4b-meta-catalog-adapter.php';
$c='MAD4B_Meta_Catalog_Adapter_V1';
foreach(['mad4b/mcfm/computed_options'=>2,'mad4b/mcfm/computed_value'=>4,'mad4b/mcfm/include_row'=>5,'mad4b/mcfm/can_export_feed'=>3,'rest_api_init'=>1] as $hook=>$argc){
    check(count($GLOBALS['hooks'][$hook]??[])===1,'one callback '.$hook);
    check($GLOBALS['hooks'][$hook][0][2]===$argc,'accepted args '.$hook);
}
$c::register_rest();
check(count($GLOBALS['routes'])===3,'three REST definitions');
foreach($GLOBALS['routes'] as $rs)check(count($rs)===1,'one REST registration');
$feed=['slug'=>'mad4b-managed-fixture'];
$matrix=[];
foreach([[],['manage_options'],['manage_woocommerce'],['manage_options','manage_woocommerce']] as $caps){
    $GLOBALS['caps']=$caps;
    $required=$mode==='legacy'?'manage_woocommerce':'manage_options';
    $export=$c::can_export(true,$feed);
    check($export===in_array($required,$caps,true),'managed export permission');
    check(!$c::can_export(false,$feed),'upstream rejection preserved');
    check($c::can_export(true,['slug'=>'ordinary-fixture']),'unmanaged unchanged');
    foreach($GLOBALS['routes'] as $route=>$rs){
        $cap=str_ends_with($route,'/provision')?'manage_options':'manage_woocommerce';
        check($rs[0]['permission_callback']()===in_array($cap,$caps,true),'REST permission '.$route);
    }
    $matrix[]=[$caps,$export];
}
check(!$c::include_row(false,$feed,null,[]),'upstream row exclusion preserved');
check(!$c::include_row(true,['slug'=>'mad4b-managed-google-ttd'],null,[]),'invalid object excluded');
check($c::PROFILE_OPTION==='mad4b_distribution_catalog_profiles_v1','storage key unchanged');
echo json_encode(['mode'=>$mode,'checks_passed'=>$checks,'export_matrix'=>$matrix,'live_mutation'=>false]).PHP_EOL;
