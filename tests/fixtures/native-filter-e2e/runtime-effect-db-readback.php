<?php
/** Synthetic temporary table only. No persistent data mutation. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require_once ABSPATH.'architecture-runtime-stack.php';
require_once ABSPATH.'architecture-runtime-effects.php';
global $wpdb;
$stack=new MAD4B_Architecture_Runtime_Stack(ABSPATH,['wp-content/plugins/jet-engine','wp-content/plugins/jet-smart-filters']);
$effects=new MAD4B_Architecture_Runtime_Effects($stack);
if(!defined('SAVEQUERIES'))define('SAVEQUERIES',true);
if(!SAVEQUERIES)throw new RuntimeException('native log unavailable');
add_filter('log_query_custom_data',static function($data,$query)use($effects,$wpdb){
    $result=$wpdb->result;
    $state=$result instanceof mysqli_result?'RESULT':($result===true?'SUCCESS_FLAG':($result===false?'FAILURE_FLAG':'UNKNOWN'));
    $effects->observeSQL($query,debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS|DEBUG_BACKTRACE_PROVIDE_OBJECT,64),$state);
    return $data;
},PHP_INT_MAX,2);
$effects->begin((array)$GLOBALS['wp_filter']);
$table='mad4b_fixture_effect_'.bin2hex(random_bytes(6));
try{
    if($wpdb->query("CREATE TEMPORARY TABLE `$table` (id INT PRIMARY KEY, value INT NOT NULL)")!==true)throw new RuntimeException('fixture create failed');
    if($wpdb->query("INSERT INTO `$table` VALUES (1,10)")!==1)throw new RuntimeException('fixture insert failed');
    if($wpdb->query("UPDATE `$table` SET value=20 WHERE id=1")!==1)throw new RuntimeException('fixture update failed');
    if((int)$wpdb->get_var("SELECT value FROM `$table` WHERE id=1")!==20)throw new RuntimeException('fixture readback failed');
    if($wpdb->query("DELETE FROM `$table` WHERE id=1")!==1)throw new RuntimeException('fixture delete failed');
}finally{$wpdb->query("DROP TEMPORARY TABLE IF EXISTS `$table`");}
$r=$effects->finish((array)$GLOBALS['wp_filter']);
$counts=[];
foreach($r['sql']['groups'] as $g){
    if($g['driver_result']==='FAILURE_FLAG')throw new RuntimeException('driver error');
    $counts[$g['kind']]=($counts[$g['kind']]??0)+$g['count'];
}
if($counts!==['SCHEMA_OR_ADMIN_VERB'=>2,'MUTATION_VERB'=>3,'READ_VERB'=>1]||$r['sql']['total']!==6||$r['sql']['certifies_commit'])throw new RuntimeException('incorrect effect accounting');
echo wp_json_encode(['temporary_table_readback'=>true,'counts'=>$counts,'persistent_data_changed'=>false]).PHP_EOL;
