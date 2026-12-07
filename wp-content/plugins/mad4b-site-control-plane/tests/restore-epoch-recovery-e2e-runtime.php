<?php
error_reporting(E_ALL & ~E_DEPRECATED);
define('ABSPATH','/tmp/isolated-wordpress/');
define('MAD4B_SCP_RESTORE_EPOCH_PATH','/tmp/mad4b-recovery-e2e-'.getmypid().'/epoch.json');
class WP_Error {private $c;function __construct($c,$m,$d=[]){$this->c=$c;}function get_error_code(){return $this->c;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function current_user_can($x){return $x==='manage_options' && ($GLOBALS['fixture_admin']??true);}
define('ARRAY_A','ARRAY_A');
function get_option($k,$default=[]){global $options;return $options[$k]??$default;}
function update_option($k,$v,$autoload=false){global $options;$options[$k]=$v;return true;}
function sanitize_key($s){return strtolower(preg_replace('/[^a-z0-9_\-]/','',(string)$s));}
function wp_get_environment_type(){return 'local';}
class MAD4B_SCP_Site_Profile {static function write_enabled(){return false;}static function origin_enrolled(){return true;}static function site_uuid(){return '22222222-2222-4222-8222-222222222222';}}
class MAD4B_SCP_Time_Policy {static function now_epoch(){return time();}}
class MAD4B_SCP_Entropy {static function hex($s,$n){return bin2hex(random_bytes($n));}}
class MAD4B_SCP_Schema {static function tables(){return ['approvals'=>'qa_approvals','idempotency'=>'qa_idempotency','work_leases'=>'qa_work_leases'];}}
class MAD4B_SCP_Database_Transaction_Guard {static $log=[];static $checks=[];static function assert_no_external_transaction(){return self::$checks?array_shift(self::$checks):true;}static function begin($s,$t,$w){self::$log[]='begin';return ['test'=>true];}static function commit($tx){self::$log[]='commit';return true;}static function rollback($tx){self::$log[]='rollback';return true;}}
class MAD4B_SCP_Database_Topology {static $ready=true;static $same=true;static function assert_write_ready($refresh){return self::$ready?['writer'=>'fixture']:new WP_Error('writer','Unavailable');}static function assert_same_writer($writer){return self::$same?true:new WP_Error('writer','Changed');}}
class FakeDB {public $last_error='';public $queries=[];public $prefix='qa_';public $options='qa_options';public $samples=[];public $reads=0;function get_results($q,$format){if(strpos($q,'SELECT option_name,CASE WHEN OCTET_LENGTH(option_value)<=16384')!==0||strpos($q,'FROM qa_options WHERE option_name=')===false||$format!==ARRAY_A)throw new RuntimeException('Unexpected observation query');++$this->reads;return array_shift($this->samples);}function prepare($q,...$vals){foreach($vals as $v)$q=preg_replace('/%s/',"'".addslashes($v)."'",$q,1);return $q;}function query($q){$this->queries[]=$q;return 1;}}
$wpdb=new FakeDB();
$options=['mad4b_scp_restore_authority_epoch_binding_v1'=>['contract'=>'mad4b.restore-authority-epoch-binding.v1','site_uuid'=>'11111111-1111-4111-8111-111111111111','epoch'=>3,'nonce_sha256'=>str_repeat('b',64),'external_record_sha256'=>str_repeat('c',64)]];
require __DIR__ . '/../includes/class-mad4b-scp-restore-epoch.php';
$missing=MAD4B_SCP_Restore_Epoch::observe_existing_material();
$missingUnchanged=$missing===null&&!file_exists(MAD4B_SCP_RESTORE_EPOCH_PATH)&&count($wpdb->queries)===0;
$prior=str_repeat('c',64);
$r=MAD4B_SCP_Restore_Epoch::recover_from_database_binding($prior,true);
$ready=is_array($r)&&!empty($r['ready']);
$status=MAD4B_SCP_Restore_Epoch::status(false,true);
$again=MAD4B_SCP_Restore_Epoch::recover_from_database_binding($prior,true);
$tests=['E2E_RECOVERY'=>$ready,'RECONCILIATION'=>count($wpdb->queries)===3&&MAD4B_SCP_Database_Transaction_Guard::$log===['begin','commit'],'EPOCH_READBACK'=>!empty($status['ready'])&&$status['epoch']===4,'BINDING'=>($options[MAD4B_SCP_Restore_Epoch::OPTION]['epoch']??0)===4,'NO_REPLAY'=>is_wp_error($again)&&$again->get_error_code()==='mad4b_restore_recovery_evidence_conflict','NO_WRITE_GRANT'=>$ready&&!$r['write_granted']&&!$r['publication_authorized']];
foreach($tests as $k=>$v)echo $k.'='.($v?'PASS':'FAIL').PHP_EOL;

$binding=$options[MAD4B_SCP_Restore_Epoch::OPTION];
$externalBefore=file_get_contents(MAD4B_SCP_RESTORE_EPOCH_PATH);
$beforeOptions=$options; $beforeQueries=$wpdb->queries;
$valid=[['option_name'=>MAD4B_SCP_Restore_Epoch::OPTION,'option_value'=>serialize($binding)]];
$old=$binding; $old['epoch']=3;
$stale=[['option_name'=>MAD4B_SCP_Restore_Epoch::OPTION,'option_value'=>serialize($old)]];
$badRaw=$valid; $badRaw[0]['option_value'].='trailing';
$tooLarge=$valid; $tooLarge[0]['option_value']=null;
$wrongName=$valid; $wrongName[0]['option_name']='another_option';
function observe_fixture($samples) {
 global $wpdb;
 $wpdb->samples=$samples; $wpdb->reads=0;
 return MAD4B_SCP_Restore_Epoch::observe_existing_material();
}
$expected=['contract'=>MAD4B_SCP_Restore_Epoch::CONTRACT,'site_uuid'=>$status['site_uuid'],'epoch'=>4,'external_record_sha256'=>$status['external_record_sha256']];
$observations=[];
$observations['MISSING_NO_INITIALIZATION']=$missingUnchanged;
$observations['EXACT_PHYSICAL_MATCH']=observe_fixture([$valid,$valid])===$expected&&$wpdb->reads===2;
$observations['STALE_PHYSICAL_BINDING']=observe_fixture([$stale])===null&&$wpdb->reads===1;
$observations['SECOND_SAMPLE_DRIFT']=observe_fixture([$valid,$stale])===null&&$wpdb->reads===2;
$observations['DUPLICATE_ROWS']=observe_fixture([array_merge($valid,$valid)])===null;
$observations['NONCANONICAL_SERIALIZATION']=observe_fixture([$badRaw])===null;
$observations['BOUNDED_OPTION_VALUE']=observe_fixture([$tooLarge])===null;
$observations['WRONG_OPTION']=observe_fixture([$wrongName])===null;
$GLOBALS['fixture_admin']=false;
$observations['ADMIN_DENIAL']=observe_fixture([$valid])===null&&$wpdb->reads===0;
$GLOBALS['fixture_admin']=true;
MAD4B_SCP_Database_Topology::$ready=false;
$observations['WRITER_UNAVAILABLE']=observe_fixture([$valid])===null&&$wpdb->reads===0;
MAD4B_SCP_Database_Topology::$ready=true;
MAD4B_SCP_Database_Topology::$same=false;
$observations['WRITER_DRIFT']=observe_fixture([$valid,$valid])===null&&$wpdb->reads===2;
MAD4B_SCP_Database_Topology::$same=true;
MAD4B_SCP_Database_Transaction_Guard::$checks=[false];
$observations['OPEN_TRANSACTION']=observe_fixture([$valid])===null&&$wpdb->reads===0;
MAD4B_SCP_Database_Transaction_Guard::$checks=[true,false];
$observations['TRANSACTION_DRIFT']=observe_fixture([$valid,$valid])===null&&$wpdb->reads===2;
$wpdb->last_error='fixture read error';
$observations['READ_ERROR']=observe_fixture([$valid])===null;
$wpdb->last_error='';
$observations['NO_MUTATION']=$options===$beforeOptions&&$wpdb->queries===$beforeQueries&&file_get_contents(MAD4B_SCP_RESTORE_EPOCH_PATH)===$externalBefore;
foreach($observations as $k=>$v)echo $k.'='.($v?'PASS':'FAIL').PHP_EOL;
echo 'OBSERVATION_SUMMARY='.count(array_filter($observations)).'/'.count($observations).PHP_EOL;

$path=MAD4B_SCP_RESTORE_EPOCH_PATH;@unlink($path);@rmdir(dirname($path));
echo 'SUMMARY='.count(array_filter($tests)).'/'.count($tests).PHP_EOL;
exit(in_array(false,$tests,true)||in_array(false,$observations,true)?1:0);
