<?php
/** Fixed native declaration observation. Never invoke installers or migrations. */
global $wpdb;
require_once ABSPATH.'wp-admin/includes/plugin.php';
$plugins=get_plugins();
$providers=[];
$register=static function($id,$component,$method,$names,$file)use(&$providers,$plugins,$wpdb){
    if(!is_array($names)||!is_string($file)||!is_file($file))return;
    $tables=[];
    foreach($names as $name){
        if(!is_string($name)||strpos($name,$wpdb->prefix)!==0||!preg_match('/^[A-Za-z0-9_]+$/D',$name))return;
        $tables[]=substr($name,strlen($wpdb->prefix));
    }
    $tables=array_values(array_unique($tables));sort($tables,SORT_STRING);
    $entries=[];
    foreach($plugins as $key=>$plugin){
        if(dirname($key)===$component)$entries[]=['plugin_file'=>$key,'version'=>$plugin['Version'],'active'=>is_plugin_active($key)];
    }
    $providers[]=['provider'=>$id,'component'=>$component,'method'=>$method,'tables'=>$tables,
        'source_sha256'=>hash_file('sha256',$file),'plugin_entries'=>$entries,
        'declaration_observed'=>true,'migration_executed'=>false];
};
if(is_callable([$wpdb,'tables'])){
    $names=array_values(array_filter($wpdb->tables('all'),static fn($t)=>is_string($t)&&strpos($t,$wpdb->prefix)===0));
    $register('wordpress-core','wordpress-core','wpdb::tables',$names,(new ReflectionClass($wpdb))->getFileName());
}
// Only reviewed, side-effect-free native name accessors. Do not discover
// arbitrary callable methods by name: a plugin callback may perform writes.
$pins=['MAD4B_SCP_Schema'=>'83eb202eff1fc6f1e79655d47b261c2c8ec97d03f7c8bded1c9ab299e884ba88','MAD4B_SCP_Local_OAuth_Store'=>'4a2be730db9f15a4a11de4f29757c04c1b1a8ddab2585dea35eacb5752d2d6cf','MAD4B_Hub_Canonical_Store'=>'0095419a31d50d9eb8a57f1492dbf65a7dc6f5ec0427545fc1e3909339d5fb19','MAD4B_Tenant_Sparse_Store'=>'a02038d453faec5a674141bb8fc714a4a5362e9f1de6dd3ff0381d6dcef38f0e'];
foreach([
    ['MAD4B_SCP_Schema','tables','mad4b-site-control-plane'],
    ['MAD4B_SCP_Local_OAuth_Store','tables','mad4b-site-control-plane'],
    ['MAD4B_Hub_Canonical_Store','tables','mad4b-content-hub'],
    ['MAD4B_Tenant_Sparse_Store','names','mad4b-tenant-sync']
] as [$class,$method,$component]){
    if(!class_exists($class,false)||!is_callable([$class,$method]))continue;
    $r=new ReflectionMethod($class,$method);
    $file=$r->getFileName();
    $root=realpath(WP_PLUGIN_DIR.'/'.$component);
    if(!$root||!is_string($file)||!str_starts_with($file,$root.'/')||!$r->isStatic()||$r->getNumberOfRequiredParameters()!==0)continue;
    // Accessors were reviewed in source; report the loaded bytes so a caller
    // can distinguish live version drift from exact source equality.
    if(hash_file('sha256',$file)!==$pins[$class]){
        $providers[]=['provider'=>$class,'component'=>$component,'method'=>$method,
            'tables'=>[],'source_sha256'=>hash_file('sha256',$file),
            'plugin_entries'=>[],'declaration_observed'=>false,'migration_executed'=>false,
            'reason'=>'LOADED_SOURCE_DIFFERS_FROM_REVIEWED_BYTES'];
        continue;
    }
    $register($class,$component,$method,$class::$method(),$file);
}
echo wp_json_encode(['contract'=>'mad4b.database.native-declarations.v1',
    'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),
    'environment'=>wp_get_environment_type(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
    'providers'=>$providers,'read_only'=>true,'authorizing'=>false]);
