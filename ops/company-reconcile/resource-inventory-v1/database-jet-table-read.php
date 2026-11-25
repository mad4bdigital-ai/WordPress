<?php
/** Fixed JetEngine configuration and table metadata reader; never instantiate DB objects. */
function mad4b_jet_storage_candidate(array $row): ?array {
    $id=filter_var($row['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$id||!is_array($row['args']??null))return null;
    $args=$row['args'];
    if(($row['status']??'')==='content-type'){
        $slug=$args['slug']??null;
        if(!is_string($slug)||!preg_match('/^[A-Za-z0-9_]{1,48}$/D',$slug)||$slug!==($row['slug']??null))return null;
        return ['family'=>'content_type','local_definition_id'=>$id,'identity'=>$slug,
            'identity_kind'=>'slug','tables'=>['jet_cct_'.$slug]];
    }
    if(($row['status']??'')==='relation'){
        if(!empty($args['is_legacy'])||!is_bool($args['db_table']??null))return null;
        $name=$args['name']??null;
        if(!is_string($name)||trim($name)==='')return null;
        $base='jet_rel_'.($args['db_table']?(string)$id:'default');
        return ['family'=>'relation','local_definition_id'=>$id,'identity_sha256'=>hash('sha256',$name),
            'identity_kind'=>'local_id_only','shared_storage'=>!$args['db_table'],'tables'=>[$base,$base.'_meta']];
    }
    return null;
}
// END STORAGE HELPERS
global $wpdb;
require_once ABSPATH.'wp-admin/includes/plugin.php';
$root=realpath(WP_PLUGIN_DIR.'/jet-engine');
$pins=['includes/base/base-db.php'=>'871b2693b0a48d32c686f23d12cdd96178eac91d6ff983391fe674e6174a7c8a','includes/core/db.php'=>'492b7de72bcddc086d9ba746a155ba5a988bb8723e93bb02814d22dfe32cd3ac','includes/modules/custom-content-types/inc/db.php'=>'b5c8872662b10442b2aebc4c00d3f01d5dbd8e30d0e65c6e99b6d3271eae9ba5','includes/modules/custom-content-types/inc/factory.php'=>'ae30f45444889bd1f5d3075eb0afedb36dd34448fc4bd6d749fc9a8a3e2892b4','includes/modules/custom-content-types/inc/manager.php'=>'f2b17b83bac2164dc8c90aa5e86c68a0335c92226960af5f9e5c46c0f9461237','includes/modules/custom-content-types/inc/data.php'=>'0aa1769430f810a6e12533e944223abf9989b1a42a34565a05fd3e89ff797e9f','includes/components/relations/relation.php'=>'ccb82e85d360072b614799c62943af6f7ee08449e33b53ece1fdc23296955336','includes/components/relations/manager.php'=>'27498b3ae3c727994cd9b0789ced38384e1d0a5ad6c69db8fd24cd14e51ee4ff','includes/components/relations/data.php'=>'bb6581dca6804fa38872cda5cdea05a64afc8355b3d53b95086fe64dead992cd','includes/components/relations/storage/db.php'=>'99ceeff092c0af655e7bb57b93d4745e3d8acca129670bc4d199cd48ce6c77b8','includes/components/relations/storage/manager.php'=>'5bef02503786e6c8961b3e4d601c9c04037fae1cbdc9af50291714b9aa19b75b'];
$matched=is_string($root);
foreach($pins as $path=>$sha){
    $file=$root.'/'.$path;
    if(!$matched||!is_file($file)||is_link($file)||hash_file('sha256',$file)!==$sha){$matched=false;break;}
}
$state='REVIEWED_STORAGE_RULES_NOT_MATCHED';$out=[];$unresolved=0;
$active=is_plugin_active('jet-engine/jet-engine.php');
if($matched&&$active){
    $prefix=$wpdb->prefix;
    if(!is_string($prefix)||!preg_match('/^[A-Za-z0-9_]+$/D',$prefix))WP_CLI::error('invalid table prefix');
    $name=$prefix.'jet_post_types';
    $rows=$wpdb->get_results("SELECT id,slug,status,args,meta_fields FROM \x60".$name."\x60 WHERE status IN ('content-type','relation') ORDER BY id LIMIT 501",ARRAY_A);
    if(!is_array($rows)||$wpdb->last_error!==''||count($rows)>500)WP_CLI::error('definition reader incomplete');
    $physical=$wpdb->get_col($wpdb->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE %s',$wpdb->esc_like($prefix).'%'));
    if(!is_array($physical)||$wpdb->last_error!=='')WP_CLI::error('physical table reader incomplete');
    $physical=array_fill_keys($physical,true);
    foreach($rows as $row){
        $raw=$row['args'];
        $row['args']=is_string($raw)&&is_serialized($raw)?@unserialize($raw,['allowed_classes'=>false]):null;
        $entry=mad4b_jet_storage_candidate($row);
        if($entry===null){$unresolved++;continue;}
        $entry['definition_sha256']=hash('sha256',wp_json_encode([$row['id'],$row['slug'],$row['status'],$raw,$row['meta_fields']]));
        $entry['physical_tables']=array_values(array_filter($entry['tables'],static fn($t)=>isset($physical[$prefix.$t])));
        $out[]=$entry;
    }
    $state='CONFIGURATION_STORAGE_RULES_OBSERVED';
}
echo wp_json_encode(['contract'=>'mad4b.database.jet-storage-observation.v1','site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),
    'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
    'state'=>$state,'plugin_active'=>$active,'reviewed_source_rules_match'=>$matched,'definitions'=>$out,'unresolved_definition_count'=>$unresolved,
    'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]);
