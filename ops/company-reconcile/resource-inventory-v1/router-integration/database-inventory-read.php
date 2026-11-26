<?php
ob_start(); (static function(){
/** Observe the current database connection without returning credentials or rows. */
global $wpdb;
$sql='SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256)';
$hash=$wpdb->get_var($sql);
if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||$wpdb->last_error!=='') WP_CLI::error('database endpoint observation unavailable');
echo wp_json_encode(['contract'=>'mad4b.database.wordpress-endpoint-observation.v1',
    'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),
    'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),
    'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
    'endpoint_sha256'=>$hash,'table_prefix'=>$wpdb->prefix,'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]);
})(); $endpoint=json_decode(ob_get_clean(),true); ob_start(); (static function(){
/** Fixed local schema metadata probe. No tenant table rows, arbitrary SQL or DDL. */
global $wpdb;
$prefix=$wpdb->prefix;
if (!is_string($prefix)||!preg_match('/^[A-Za-z0-9_]+$/D',$prefix)) WP_CLI::error('schema prefix unsupported');
$metadata = static function($sql) use ($wpdb) {
    $rows=$wpdb->get_results($sql,ARRAY_A);
    if (!is_array($rows)||$wpdb->last_error!=='') WP_CLI::error('schema metadata unavailable');
    return $rows;
};
$filter=$wpdb->prepare('TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE %s',$wpdb->esc_like($prefix).'%');
$tables=$metadata("SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE $filter ORDER BY TABLE_NAME");
$columns=$metadata("SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE $filter ORDER BY TABLE_NAME,ORDINAL_POSITION");
$indexes=$metadata("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE $filter ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX");
$constraints=$metadata("SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS WHERE $filter ORDER BY TABLE_NAME,CONSTRAINT_NAME");
$keys=$metadata("SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,POSITION_IN_UNIQUE_CONSTRAINT,REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE $filter ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION");
$database=$wpdb->get_var('SELECT DATABASE()');
if(!is_string($database)||$database===''||$wpdb->last_error!=='') WP_CLI::error('schema database identity unavailable');
$out=[];
foreach($tables as $t){
    $name=$t['TABLE_NAME'];
    if(strpos($name,$prefix)!==0||!preg_match('/^[A-Za-z0-9_]+$/D',$name)) WP_CLI::error('schema table identity invalid');
    $key=substr($name,strlen($prefix));unset($t['TABLE_NAME']);
    if(isset($out[$key])) WP_CLI::error('schema duplicate table');
    $out[$key]=['table'=>$t,'columns'=>[],'indexes'=>[],'constraints'=>[],'keys'=>[]];
}
foreach(['columns'=>$columns,'indexes'=>$indexes,'constraints'=>$constraints,'keys'=>$keys] as $family=>$rows){
    foreach($rows as $r){
        $name=$r['TABLE_NAME'];unset($r['TABLE_NAME']);
        if(strpos($name,$prefix)!==0||!isset($out[substr($name,strlen($prefix))])) WP_CLI::error('schema table set changed during read');
        if($family==='columns'){
            $r['default_sha256']=$r['COLUMN_DEFAULT']===null?null:hash('sha256',(string)$r['COLUMN_DEFAULT']);
            unset($r['COLUMN_DEFAULT']);
        }
        if($family==='keys'){
            $same=$r['REFERENCED_TABLE_SCHEMA']===$database;
            $ref=$r['REFERENCED_TABLE_NAME'];
            $r['reference_scope']=$ref===null?'none':($same&&strpos($ref,$prefix)===0?'same_site_prefix':'external_or_unresolved');
            $r['reference_table']=$r['reference_scope']==='same_site_prefix'?substr($ref,strlen($prefix)):null;
            unset($r['REFERENCED_TABLE_SCHEMA'],$r['REFERENCED_TABLE_NAME']);
        }
        $out[substr($name,strlen($prefix))][$family][]=$r;
    }
}
foreach($out as $entry)if(!$entry['columns']) WP_CLI::error('schema columns unavailable');
echo wp_json_encode(['contract'=>'mad4b.database.structural-census.v1','site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),'tables'=>(object)$out,'read_only'=>true,'authorizing'=>false,'complete_schema_verified'=>false]);
})(); $schema=json_decode(ob_get_clean(),true); echo wp_json_encode(["endpoint"=>$endpoint,"schema"=>$schema]);
