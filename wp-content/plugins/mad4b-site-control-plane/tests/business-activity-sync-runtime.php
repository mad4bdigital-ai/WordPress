<?php
/** Native isolated fake-provider acceptance for MSR02 exact-sync coordinator. */
define('ABSPATH',__DIR__);
class WP_Error { private $code; function __construct($code,$message=''){ $this->code=$code; }
 function get_error_code(){return $this->code;} }
function is_wp_error($x){return $x instanceof WP_Error;}
function wp_json_encode($value,$options=0){return json_encode($value,$options);}
function current_user_can($cap,$id=0){return true;}
function get_post_type($id){return in_array($id,array(101,102,103,104,105,106,107,108,109,110,111,112,113,114),true)?'vendor_profiles':'other';}
function metadata_exists($type,$id,$field){return array_key_exists($field,$GLOBALS['wp_values'][$id]??array());}
function get_post_meta($id,$field,$single){
 $v=$GLOBALS['wp_values'][$id][$field]??null;
 $all=$v===null?array():(is_array($v)?$v:array($v));
 return $single?($all[0]??''):$all;
}
function get_option($key,$default=false){return array_key_exists($key,$GLOBALS['options'])?$GLOBALS['options'][$key]:$default;}
function add_option($key,$value,$unused='',$autoload=false){
 if(array_key_exists($key,$GLOBALS['options']))return false;
 $GLOBALS['options'][$key]=$value;return true;}
function update_option($key,$value,$autoload=false){
 if(isset($GLOBALS['fail_option_state'])&&is_array($value)&&
    strpos($key,'mad4b_asyn_operation_')===0&&
    isset($value['state'])&&$value['state']===$GLOBALS['fail_option_state'])return false;
 $old=get_option($key,false);$GLOBALS['options'][$key]=$value;return $old!==$value;
}
function delete_option($key){unset($GLOBALS['options'][$key]);return true;}
function maybe_serialize($value){return is_array($value)||is_object($value)?serialize($value):(string)$value;}
// The fake SQL options table has a UNIQUE option_name and byte-sensitive
// owner-constrained DELETE. It deliberately refuses the WP add_option path.
class MSR02_Atomic_Option_SQL {
 public $options='wp_options';
 public function prepare($sql,...$args){return array('sql'=>$sql,'args'=>$args);}
 public function query($prepared){
  $sql=$prepared['sql'];$args=$prepared['args'];
  if(strpos($sql,'INSERT IGNORE INTO')!==false){
   if(array_key_exists($args[0],$GLOBALS['options']))return 0;
   $raw=$args[1];$v=@unserialize($raw,array('allowed_classes'=>false));
   $GLOBALS['options'][$args[0]]=(false!==$v||$raw==='b:0;')?$v:$raw;
   return 1;
  }
  if(strpos($sql,'DELETE FROM')!==false){
   if(!array_key_exists($args[0],$GLOBALS['options'])||
     maybe_serialize($GLOBALS['options'][$args[0]])!==$args[1])return 0;
   unset($GLOBALS['options'][$args[0]]);return 1;
  }
  throw new RuntimeException('Unexpected sync fake SQL query');
 }
 public function get_var($prepared){
  $key=$prepared['args'][0];
  return array_key_exists($key,$GLOBALS['options'])?
    maybe_serialize($GLOBALS['options'][$key]):null;
 }
}
$GLOBALS['wpdb']=new MSR02_Atomic_Option_SQL();
function apply_filters($hook,$adapters,$profile){if($hook==='mad4b_activity_sync_adapters'){$adapters['google_drive']=array(
 'read'=>'fake_drive_read','write'=>'fake_drive_write',
 'conditional_write'=>true,'readback'=>true);}return $adapters;}
class MAD4B_SCP_Operational_Integrity {
 static $mutation_allowed=true;
 static $site_uuid='11111111-2222-4333-8444-555555555555';
 static $actor='actor-A';
 static function capture(){return array('fingerprint'=>hash('sha256',self::$site_uuid.'|'.self::$actor),'scope'=>array('site_uuid'=>self::$site_uuid));}
 static function assert_unchanged($checkpoint,$mutation=false){
  return (!$mutation||self::$mutation_allowed)&&
   hash_equals(hash('sha256',self::$site_uuid.'|'.self::$actor),$checkpoint['fingerprint'])
   ?true:new WP_Error('mad4b_integrity_authorization_revoked');
 }
}
class MAD4B_SCP_Site_Profile {
 static function configured(){return true;}
 static function origin_enrolled(){return true;}
 static function site_urls_match_enrollment(){return true;}
 static function site_uuid(){return '11111111-2222-4333-8444-555555555555';}
}
class MAD4B_SCP_Content_Experience_Profiles {
 static $owner='wordpress';
 static function profile($slug){
  if($slug!=='vendor')return new WP_Error('unknown');
  return array('enabled'=>true,'slug'=>'vendor','post_type'=>'vendor_profiles',
   'meta_keys'=>array('biography'),'revision'=>3,'authority_sha256'=>str_repeat('a',64),
   'activity_contract'=>array('enabled'=>true,'sync_identity_key'=>'post_id',
    'attribute_meta_keys'=>array('biography'),'field_owners'=>array('biography'=>self::$owner),
    'sync_targets'=>array('drive'=>array('provider'=>'google_drive','purpose'=>'record_data',
     'source_ref'=>'drive_doc_01','resource_kind'=>'drive_document',
     'field_keys'=>array('biography'),'direction'=>'bidirectional',
     'field_bindings'=>array()))));
 }
}
$GLOBALS['options']=array();
$GLOBALS['wp_values']=array(101=>array('biography'=>'Original'),102=>array('biography'=>'Original'),
 103=>array('biography'=>'Original'));
$GLOBALS['drive_value']='Original'; $GLOBALS['drive_revision']=1; $GLOBALS['drive_uncertain']=false;
function fake_drive_read($source,$fields,$binding){
 return array('resource_id'=>'drive_doc_01','revision'=>'drive_r'.$GLOBALS['drive_revision'],
  'observed_at'=>gmdate('Y-m-d\TH:i:s\Z'),'state'=>'present',
  'fields'=>array('biography'=>$GLOBALS['drive_value']));
}
function fake_drive_write($source,$field,$value,$expected,$binding){
 if($expected['revision']!=='drive_r'.$GLOBALS['drive_revision'])return new WP_Error('drive_cas_mismatch');
 $GLOBALS['drive_value']=$value; $GLOBALS['drive_revision']++;
 if(!empty($GLOBALS['fixture_replace_row_on_write']))MAD4B_SCP_Resource_Registry::$row_generation++;
 if($GLOBALS['drive_uncertain'])return new WP_Error('provider_timeout_after_write');
 return fake_drive_read($source,array($field),$binding);
}
require __DIR__.'/../includes/class-mad4b-scp-activity-source-reconciliation.php';
// Storage observer fixture double. Actual row identity is qualified by the native WP fixture.
class MAD4B_SCP_Database_Transaction_Guard {}
class MAD4B_SCP_Resource_Registry {
 static function observe_post_meta_row($id,$field,$mid){
  $r=self::observe_native_field_parity($id,$field);
  return ['state'=>'PHYSICAL_ROW_SAMPLE_OBSERVED','row'=>['identity_sha256'=>$mid===900?$r['storage_row_identity_sha256']:str_repeat('f',64),'row_count'=>1]];
 }

 static $row_generation=1;static $available=true;static $storage='wordpress_postmeta';
 static function observe_native_field_parity($id,$field){
  if(!self::$available||!isset($GLOBALS['wp_values'][$id][$field])||!is_string($GLOBALS['wp_values'][$id][$field]))return ['state'=>'READBACK_UNAVAILABLE'];
  $value=$GLOBALS['wp_values'][$id][$field];$identity=hash('sha256',serialize([$id,$field,self::$row_generation]));
  return ['state'=>'SCALAR_VALUE_MATCH','storage'=>self::$storage,'native_target_fingerprint'=>$identity,'storage_row_identity_sha256'=>$identity,'native_value_sha256'=>hash('sha256',wp_json_encode($value)),'native_state_sha256'=>hash('sha256',wp_json_encode(['exists'=>true,'value'=>$value],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))];
 }
}
require __DIR__.'/../includes/class-mad4b-scp-activity-sync-runtime.php';
function ck($ok,$desc){if(!$ok)throw new RuntimeException($desc);}
function scope($id){return array('profile_slug'=>'vendor','entity_id'=>(string)$id);}
function confirmed($args){return array_merge($args,array('confirmed'=>true,'operation_key'=>'local_op_1234567'));}
$readBinding=['entity_id'=>'101','profile'=>['post_type'=>'vendor_profiles','meta_keys'=>['biography']]];
$readSource=['field_bindings'=>[]];
$originalValue=$GLOBALS['wp_values'][101]['biography'];
$readScalar=static fn()=>MAD4B_SCP_Activity_Sync_Runtime::read_wordpress($readSource,['biography'],$readBinding);
unset($GLOBALS['wp_values'][101]['biography']);
$missing=$readScalar();
ck(is_wp_error($missing)&&$missing->get_error_code()==='mad4b_sync_wp_field_cardinality_unqualified','Missing field must not become a blank scalar');
$GLOBALS['wp_values'][101]['biography']=['one','two'];
$multi=$readScalar();
ck(is_wp_error($multi)&&$multi->get_error_code()==='mad4b_sync_wp_field_cardinality_unqualified','Multiple values must not become first scalar');
$GLOBALS['wp_values'][101]['biography']='';
$blank=$readScalar();
ck(!is_wp_error($blank)&&$blank['fields']['biography']===''&&$blank['state']==='present','Existing blank value remains valid');
$GLOBALS['wp_values'][101]['biography']=$originalValue;
ck($readScalar()['fields']['biography']===$originalValue,'Existing scalar remains unchanged');
echo "ACTIVITY_NATIVE_READ_CARDINALITY_CASES: 4/4 PASS\n";
$first=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(101));
ck(!is_wp_error($first)&&preg_match('/^[a-f0-9]{64}$/D',$first['native_storage_identity_sha256']),'new bootstrap binds native storage identity');
ck(MAD4B_SCP_Activity_Sync_Runtime::plan(scope(101))['plan_sha256']===$first['plan_sha256'],'stable native storage yields stable plan');
MAD4B_SCP_Resource_Registry::$row_generation++;
$recreatedPlan=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(101));
ck(!is_wp_error($recreatedPlan)&&$recreatedPlan['native_storage_identity_sha256']!==$first['native_storage_identity_sha256']&&$recreatedPlan['plan_sha256']!==$first['plan_sha256'],'same value with recreated row invalidates plan');
$oldPlan=MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(101),['plan_sha256'=>$first['plan_sha256']])));
ck(is_wp_error($oldPlan)&&$oldPlan->get_error_code()==='mad4b_sync_plan_stale_or_conflicted','begin refuses pre-recreation plan');
MAD4B_SCP_Resource_Registry::$row_generation--;
MAD4B_SCP_Resource_Registry::$available=false;
$unqualified=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(101));
ck(is_wp_error($unqualified)&&$unqualified->get_error_code()==='mad4b_sync_native_storage_unqualified','missing physical observation cannot produce new plan');
MAD4B_SCP_Resource_Registry::$available=true;
echo "ACTIVITY_PLAN_STORAGE_IDENTITY_CASES: 5/5 PASS\n";

ck(!is_wp_error($first)&&$first['mode']==='bootstrap'&&$first['ready_for_apply'],'Initial identical provider bootstrap not available');
$seed=MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(101),array('plan_sha256'=>$first['plan_sha256']))));
ck(!is_wp_error($seed)&&$seed['checkpoint_initialized'],'Server did not persist initial checkpoint');
$GLOBALS['wp_values'][101]['biography']='Approved change';
$plan=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(101));
ck(!is_wp_error($plan)&&$plan['mode']==='sync'&&$plan['ready_for_apply']&&
 count($plan['steps'])===1&&$plan['steps'][0]['destination']==='drive',
 'Canonical edit did not produce conditional Drive proposal');
$stale=MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(101),array('plan_sha256'=>str_repeat('f',64)))));
ck(is_wp_error($stale)&&$stale->get_error_code()==='mad4b_sync_plan_stale_or_conflicted',
 'Stale approved plan started writes');
$begin=MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(101),array('plan_sha256'=>$plan['plan_sha256']))));
ck(!is_wp_error($begin)&&$begin['state']==='queued','Operation not persisted before write');
$atomic_reserve=new ReflectionMethod('MAD4B_SCP_Activity_Sync_Runtime','reserve_once');
$atomic_release=new ReflectionMethod('MAD4B_SCP_Activity_Sync_Runtime','release_once');
// PHP 7.4 needs explicit access for private-method race regression only.
$atomic_reserve->setAccessible(true);
$atomic_release->setAccessible(true);
$opKey='mad4b_asyn_operation_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|101');
$originalOp=$GLOBALS['options'][$opKey];
ck($atomic_reserve->invoke(null,$opKey,array('forged'=>'worker-B'))===false &&
 $GLOBALS['options'][$opKey]===$originalOp,
 'Racing sync worker overwrote the first operation journal');
$ownLease='mad4b_asyn_lease_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|199');
$owner=array('operation_key'=>'worker-A','owner_nonce'=>'own');
ck($atomic_reserve->invoke(null,$ownLease,$owner)===true,
 'Atomic synthetic lease could not be reserved');
$GLOBALS['options'][$ownLease]=array('operation_key'=>'worker-B','owner_nonce'=>'foreign');
ck($atomic_release->invoke(null,$ownLease)===false &&
 $GLOBALS['options'][$ownLease]['owner_nonce']==='foreign',
 'A stale worker released another worker lease');
unset($GLOBALS['options'][$ownLease]);

$firstStep=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(101)));
ck(!is_wp_error($firstStep)&&$GLOBALS['drive_value']==='Approved change'&&$firstStep['readback_verified'],
 'Drive adapter CAS/readback did not apply approved exact field');
$finish=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(101)));
ck(!is_wp_error($finish)&&$finish['state']==='complete'&&$finish['checkpoint_advanced'],
 'All-provider readback did not advance durable checkpoint');
$state=MAD4B_SCP_Activity_Sync_Runtime::status(scope(101));
$archive=MAD4B_SCP_Activity_Sync_Runtime::archive(array_merge(scope(101),
 array('confirmed'=>true,'expected_operation_sha256'=>$state['operation_sha256'])));
ck(!is_wp_error($archive)&&$archive['archived'],'Completed journal not archived with receipt');
$next=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(101));
ck(!is_wp_error($next)&&!$next['has_conflicts']&&count($next['steps'])===0,'Checkpoint remained stale');
$GLOBALS['wp_values'][102]['biography']='Different';
$disagree=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(102));
ck(!is_wp_error($disagree)&&$disagree['mode']==='bootstrap_arbitrate'&&
 !$disagree['ready_for_apply']&&$disagree['requires_manual_reconciliation']&&
 empty($disagree['steps']),
 'Divergent initial sources autoaccepted without arbitration; diagnostic='.
 (is_wp_error($disagree)?$disagree->get_error_code():json_encode(array_intersect_key($disagree,array_flip(array('mode','sources_consistent','requires_manual_reconciliation','ready_for_apply','steps'))))));
$arbitration=MAD4B_SCP_Activity_Sync_Runtime::plan(array_merge(scope(102),
 array('field_sources'=>array('biography'=>'wordpress'))));
ck(!is_wp_error($arbitration)&&$arbitration['mode']==='bootstrap_arbitrate'&&
 $arbitration['ready_for_apply']&&count($arbitration['steps'])===1,
 'Divergent initial sources lack exact owner-reviewed bootstrap plan');
$startArbitration=MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(102),
 array('field_sources'=>array('biography'=>'wordpress'),'plan_sha256'=>$arbitration['plan_sha256']))));
ck(!is_wp_error($startArbitration)&&$startArbitration['state']==='queued',
 'Owner-reviewed initial source choice failed to reserve journal');
$applyArbitration=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(102)));
ck(!is_wp_error($applyArbitration)&&$GLOBALS['drive_value']==='Different',
 'Arbitration failed exact conditional destination update');
$finishArbitration=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(102)));
ck(!is_wp_error($finishArbitration)&&$finishArbitration['checkpoint_advanced'],
 'Initial divergent sources did not converge to a trusted checkpoint');
$archiveStatus=MAD4B_SCP_Activity_Sync_Runtime::status(scope(102));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::archive(array_merge(scope(102),
 array('confirmed'=>true,'expected_operation_sha256'=>$archiveStatus['operation_sha256'])))),
 'Arbitrated operation was not archived');
$GLOBALS['wp_values'][104]=array('biography'=>'Original');
$GLOBALS['drive_value']='Original';$GLOBALS['drive_revision']++;
$seedPlan=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(104));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(104),
 array('plan_sha256'=>$seedPlan['plan_sha256']))))), 'Second entity bootstrap failed');
$GLOBALS['wp_values'][104]['biography']='Next revision';
$p=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(104));
$start=MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(104),array('plan_sha256'=>$p['plan_sha256']))));
ck(!is_wp_error($start),'Exact concurrent test start failed');
$GLOBALS['drive_value']='Other editor';$GLOBALS['drive_revision']++;
$mut=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(104)));
ck(is_wp_error($mut)&&$mut->get_error_code()==='mad4b_sync_destination_changed_since_approval',
 'Unapproved external Drive edit overwritten');
$afterRefusal=MAD4B_SCP_Activity_Sync_Runtime::status(scope(104));
$driftLease='mad4b_asyn_lease_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|104');
ck($afterRefusal['operation_state']==='needs_reconcile' &&
 !array_key_exists($driftLease,$GLOBALS['options']),
 'Prewrite refusal must durably record conflict and release inactive worker lease');
$GLOBALS['drive_value']='Next revision';$GLOBALS['drive_revision']++;
$partialStatus=MAD4B_SCP_Activity_Sync_Runtime::status(scope(104));
$closed=MAD4B_SCP_Activity_Sync_Runtime::finalize_reconciled(array_merge(
 scope(104),array('confirmed'=>true,'expected_operation_sha256'=>$partialStatus['operation_sha256'])));
ck(!is_wp_error($closed)&&$closed['state']==='complete'&&
 $closed['provider_readbacks_verified'],'Partial saga could not close after independent convergence');
$reconciledCp='mad4b_asyn_checkpoint_'.hash('sha256',MAD4B_SCP_Site_Profile::site_uuid().'|vendor|104');
ck($GLOBALS['options'][$reconciledCp]['native_storage_identity_sha256']===$p['native_storage_identity_sha256'],'reconciled checkpoint preserves approved identity');
echo "ACTIVITY_RECONCILED_CHECKPOINT_IDENTITY: PASS\n";
$GLOBALS['drive_value']='Original';$GLOBALS['drive_revision']++;
$seed3=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(103));
ck(!is_wp_error($seed3)&&$seed3['ready_for_apply'],'Third clean bootstrap failed');
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(103),
 array('plan_sha256'=>$seed3['plan_sha256']))))), 'Third checkpoint not durable');
$GLOBALS['wp_values'][103]['biography']='Third approved';$GLOBALS['drive_uncertain']=true;
$p3=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(103));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(103),
 array('plan_sha256'=>$p3['plan_sha256']))))), 'Third operation failed');
$timeout=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(103)));
ck(is_wp_error($timeout),'Unknown provider write outcome silently passed');
$status=MAD4B_SCP_Activity_Sync_Runtime::status(scope(103));
ck($status['operation_state']==='needs_reconcile','Uncertain write not journaled');
$recovered=MAD4B_SCP_Activity_Sync_Runtime::recover(array_merge(confirmed(scope(103)),
 array('expected_operation_sha256'=>$status['operation_sha256'])));
ck(!is_wp_error($recovered)&&$recovered['provider_replayed']===false,
 'Recovery replayed provider write instead of exact postwrite readback');
$GLOBALS['drive_uncertain']=false;
$completed=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(103)));
ck(!is_wp_error($completed)&&$completed['checkpoint_advanced'],'Recovered write did not converge checkpoint');

// Fault injection: journal storage fails before a provider write.
// The lease may remain held conservatively, but there must be ZERO remote writes.
$GLOBALS['wp_values'][105]=array('biography'=>'Original');
$GLOBALS['drive_value']='Original'; $GLOBALS['drive_revision']++;
$seed5=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(105));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(105),
 array('plan_sha256'=>$seed5['plan_sha256']))))), 'Fault test bootstrap failed');
$GLOBALS['wp_values'][105]['biography']='Edited without journal';
$p5=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(105));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(105),
 array('plan_sha256'=>$p5['plan_sha256']))))), 'Fault test begin failed');
$GLOBALS['fail_option_state']='step_inflight';
$before=$GLOBALS['drive_revision'];
$failed=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(105)));
unset($GLOBALS['fail_option_state']);
ck(is_wp_error($failed) && $failed->get_error_code()==='mad4b_sync_inflight_journal_unverified',
 'Write proceeded despite failed durable inflight journal');
ck($GLOBALS['drive_revision']===$before && $GLOBALS['drive_value']==='Original',
 'Provider write must not occur without journal readback');
$noWriteState=MAD4B_SCP_Activity_Sync_Runtime::status(scope(105));
$lease105='mad4b_asyn_lease_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|105');
ck($noWriteState['operation_state']==='queued' &&
 !array_key_exists($lease105,$GLOBALS['options']),
 'Unwritten operation held a lease after failed inflight journal');
$cancel105=MAD4B_SCP_Activity_Sync_Runtime::cancel(array_merge(scope(105),
 array('confirmed'=>true,'expected_operation_sha256'=>$noWriteState['operation_sha256'])));
ck(!is_wp_error($cancel105)&&$cancel105['provider_writes_executed']===0,
 'Exact zero-write failed journal operation could not be cancelled');

// Fault injection: provider write succeeds but checkpoint progress storage fails.
// Never report success or unlock a step whose durable receipt is uncertain.
$GLOBALS['wp_values'][106]=array('biography'=>'Original');
$GLOBALS['drive_value']='Original'; $GLOBALS['drive_revision']++;
$seed6=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(106));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(106),
 array('plan_sha256'=>$seed6['plan_sha256']))))), 'Postwrite test bootstrap failed');
$GLOBALS['wp_values'][106]['biography']='Written but progress failed';
$p6=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(106));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(106),
 array('plan_sha256'=>$p6['plan_sha256']))))), 'Postwrite test begin failed');
$GLOBALS['fail_option_state']='running';
$uncertain=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(106)));
unset($GLOBALS['fail_option_state']);
ck(is_wp_error($uncertain) && $uncertain->get_error_code()==='mad4b_sync_postwrite_journal_unverified',
 'Unrecorded postwrite step was incorrectly accepted');
ck($GLOBALS['drive_value']==='Written but progress failed' &&
 $GLOBALS['drive_revision']>=$before+2,'Provider write was not observed in fault test');
$s6=MAD4B_SCP_Activity_Sync_Runtime::status(scope(106));
ck($s6['operation_state']==='step_inflight','Uncertain write lost inflight state');
$blocked=MAD4B_SCP_Activity_Sync_Runtime::recover(array_merge(confirmed(scope(106)),
 array('expected_operation_sha256'=>$s6['operation_sha256'])));
ck(is_wp_error($blocked) &&
 $blocked->get_error_code()==='mad4b_sync_recover_inflight_worker_not_quiesced',
 'Recovery overtook a potentially active provider worker');
$recovery_key='mad4b_asyn_recovery_lease_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|106');
$GLOBALS['options'][$recovery_key]='other_recovery_worker';
$advance_lease='mad4b_asyn_lease_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|106');
// Simulate external process-exit confirmation. This is not a production lease
// reclamation algorithm and MUST NOT be implemented as automatic age-only release.
unset($GLOBALS['options'][$advance_lease]);
$busy=MAD4B_SCP_Activity_Sync_Runtime::recover(array_merge(confirmed(scope(106)),
 array('expected_operation_sha256'=>$s6['operation_sha256'])));
ck(is_wp_error($busy)&&$busy->get_error_code()==='mad4b_sync_recovery_busy',
 'Two recovery workers entered the journal');
unset($GLOBALS['options'][$recovery_key]);
$recovered6=MAD4B_SCP_Activity_Sync_Runtime::recover(array_merge(confirmed(scope(106)),
 array('expected_operation_sha256'=>$s6['operation_sha256'])));
ck(!is_wp_error($recovered6)&&$recovered6['provider_replayed']===false,
 'Readback-based recovery failed after worker quiescence');
$done6=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope(106)));
ck(!is_wp_error($done6)&&$done6['checkpoint_advanced'],
 'Recovered uncertain write was not checkpointed');

$GLOBALS['wp_values'][107]=array('biography'=>'Original');
$GLOBALS['drive_value']='Original'; $GLOBALS['drive_revision']++;
$seed7=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(107));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(107),
 array('plan_sha256'=>$seed7['plan_sha256']))))), 'Cancel race bootstrap failed');
$GLOBALS['wp_values'][107]['biography']='Pending cancel';
$p7=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(107));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(107),
 array('plan_sha256'=>$p7['plan_sha256']))))), 'Cancel race begin failed');
$c7=MAD4B_SCP_Activity_Sync_Runtime::status(scope(107));
$workerLease='mad4b_asyn_lease_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|107');
$GLOBALS['options'][$workerLease]=array('operation_key'=>'other_worker','at'=>time());
$recoveryLease107='mad4b_asyn_recovery_lease_'.hash('sha256',
 MAD4B_SCP_Site_Profile::site_uuid().'|vendor|107');
$GLOBALS['options'][$recoveryLease107]='another_finalizer';
$blockedRecoveryCancel=MAD4B_SCP_Activity_Sync_Runtime::cancel(array_merge(scope(107),
 array('confirmed'=>true,'expected_operation_sha256'=>$c7['operation_sha256'])));
ck(is_wp_error($blockedRecoveryCancel)&&$blockedRecoveryCancel->get_error_code()==='mad4b_sync_recovery_busy',
 'Cancel raced an existing reconcile/finalize worker');
unset($GLOBALS['options'][$recoveryLease107]);
$blockedCancel=MAD4B_SCP_Activity_Sync_Runtime::cancel(array_merge(scope(107),
 array('confirmed'=>true,'expected_operation_sha256'=>$c7['operation_sha256'])));
ck(is_wp_error($blockedCancel)&&$blockedCancel->get_error_code()==='mad4b_sync_cancel_worker_active',
 'Cancellation raced a reserved execution worker');
unset($GLOBALS['options'][$workerLease]);
$cancellation=MAD4B_SCP_Activity_Sync_Runtime::cancel(array_merge(scope(107),
 array('confirmed'=>true,'expected_operation_sha256'=>$c7['operation_sha256'])));
ck(!is_wp_error($cancellation)&&$cancellation['archived']&&
 !array_key_exists($workerLease,$GLOBALS['options']),
 'Cancellation after zero-write worker release failed');
echo "PASS MSR02 deterministic conflict unlock and zero-write cancellation lease checks\n";

echo "PASS MSR02 failure-injected prewrite/postwrite journal checks and serialized recovery\n";

echo "PASS MSR02 durable checkpoint, WordPress/Drive CAS, stale plan, conflict, readback, uncertain-write recovery and archival\n";
$method=new ReflectionMethod('MAD4B_SCP_Activity_Sync_Runtime','bind');
// Exercise the private trusted binder without changing production visibility.
// ReflectionMethod::invoke() on private methods needs setAccessible on PHP 7.4.
$method->setAccessible(true);
$binding=$method->invoke(null,scope(101));
ck(!is_wp_error($binding),'Trusted source unavailable for direct write guard regression');
$source=$binding['sources']['wordpress'];
$expected=MAD4B_SCP_Activity_Sync_Runtime::read_wordpress($source,array('biography'),$binding);
$previous=$GLOBALS['wp_values'][101]['biography'];
MAD4B_SCP_Operational_Integrity::$mutation_allowed=false;
$denied=MAD4B_SCP_Activity_Sync_Runtime::write_wordpress($source,'biography','unapproved',$expected,$binding);
ck(is_wp_error($denied)&&$denied->get_error_code()==='mad4b_integrity_authorization_revoked'
 &&$GLOBALS['wp_values'][101]['biography']===$previous,
 'Direct WordPress provider write bypassed revoked trusted scope');
MAD4B_SCP_Operational_Integrity::$mutation_allowed=true;

MAD4B_SCP_Operational_Integrity::$actor='actor-B';
$actorDenied=MAD4B_SCP_Activity_Sync_Runtime::write_wordpress(
 $source,'biography','stale-actor',$expected,$binding);
ck(is_wp_error($actorDenied)&&$actorDenied->get_error_code()==='mad4b_sync_provider_scope_changed'
 &&$GLOBALS['wp_values'][101]['biography']===$previous,
 'Prior actor scope was accepted for a direct WordPress write');
MAD4B_SCP_Operational_Integrity::$actor='actor-A';


// Independent operation fixtures: row replacement after exact plan approval.
foreach([108,109,110] as $id){
 $GLOBALS['wp_values'][$id]=['biography'=>'Base '.$id];
 $GLOBALS['drive_value']='Base '.$id;$GLOBALS['drive_revision']++;
 $seed=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
 ck(!is_wp_error($seed)&&$seed['ready_for_apply'],'fixture bootstrap plan');
 ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope($id),['plan_sha256'=>$seed['plan_sha256']])))),'fixture bootstrap checkpoint');
 $GLOBALS['wp_values'][$id]['biography']='Desired '.$id;
 $p=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
 $queued=MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope($id),['plan_sha256'=>$p['plan_sha256']])));
 ck(!is_wp_error($queued)&&$queued['state']==='queued','fixture exact operation queued');
 $suffix=hash('sha256',MAD4B_SCP_Site_Profile::site_uuid().'|vendor|'.$id);
 $key='mad4b_asyn_operation_'.$suffix;$cpKey='mad4b_asyn_checkpoint_'.$suffix;$lease='mad4b_asyn_lease_'.$suffix;
 ck($GLOBALS['options'][$key]['native_storage_identity_sha256']===$p['native_storage_identity_sha256'],'journal retains approved storage digest');
 $beforeCp=$GLOBALS['options'][$cpKey];
 if($id===109){
  $step=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope($id)));
  ck(!is_wp_error($step)&&$step['state']==='running','fixture initial step succeeds before row replacement');
 }
 if($id===110)unset($GLOBALS['options'][$key]['native_storage_identity_sha256']);
 else MAD4B_SCP_Resource_Registry::$row_generation++;
 $beforeDrive=$GLOBALS['drive_value'];$beforeRevision=$GLOBALS['drive_revision'];
 $result=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope($id)));
 $expectedError=$id===110?'mad4b_sync_operation_storage_identity_missing':'mad4b_sync_operation_storage_identity_changed';
 ck(is_wp_error($result)&&$result->get_error_code()===$expectedError,'advance refuses unqualified operation identity '.$id);
 ck($GLOBALS['drive_value']===$beforeDrive&&$GLOBALS['drive_revision']===$beforeRevision,'refusal performs no additional provider write '.$id);
 ck($GLOBALS['options'][$cpKey]===$beforeCp&&$GLOBALS['options'][$key]['state']==='needs_reconcile'&&!isset($GLOBALS['options'][$lease]),'refusal preserves checkpoint and records conflict '.$id);
}
echo "ACTIVITY_OPERATION_STORAGE_IDENTITY: 3/3 scenario groups PASS\n";

// Same-value replacement occurs during a simulated provider effect.
$id=111;$GLOBALS['wp_values'][$id]=['biography'=>'Original 111'];
$GLOBALS['drive_value']='Original 111';$GLOBALS['drive_revision']++;
$seed=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(!is_wp_error($seed)&&$seed['ready_for_apply'],'postwrite identity bootstrap plan');
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope($id),['plan_sha256'=>$seed['plan_sha256']])))),'postwrite identity bootstrap checkpoint');
$GLOBALS['wp_values'][$id]['biography']='Desired 111';
$p=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope($id),['plan_sha256'=>$p['plan_sha256']])))),'postwrite identity operation queued');
$suffix=hash('sha256',MAD4B_SCP_Site_Profile::site_uuid().'|vendor|'.$id);
$key='mad4b_asyn_operation_'.$suffix;$cpKey='mad4b_asyn_checkpoint_'.$suffix;
$beforeCp=$GLOBALS['options'][$cpKey];$beforeRevision=$GLOBALS['drive_revision'];
$GLOBALS['fixture_replace_row_on_write']=true;
$result=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope($id)));
$GLOBALS['fixture_replace_row_on_write']=false;
ck(is_wp_error($result)&&$result->get_error_code()==='mad4b_sync_postwrite_storage_identity_uncertain','immediate postwrite identity drift detected');
ck($GLOBALS['drive_value']==='Desired 111'&&$GLOBALS['drive_revision']===$beforeRevision+1,'simulated effect occurred exactly once');
$journal=$GLOBALS['options'][$key];
ck($journal['state']==='needs_reconcile'&&$journal['inflight_step']===0&&$journal['next_step']===0&&$GLOBALS['options'][$cpKey]===$beforeCp,'uncertain effect retains inflight evidence and old checkpoint');
$state=MAD4B_SCP_Activity_Sync_Runtime::status(scope($id));
$review=array_merge(confirmed(scope($id)),['expected_operation_sha256'=>$state['operation_sha256']]);
$r=MAD4B_SCP_Activity_Sync_Runtime::recover($review);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_operation_storage_identity_changed','recovery refuses changed row despite matching values');
$r=MAD4B_SCP_Activity_Sync_Runtime::finalize_reconciled($review);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_operation_storage_identity_changed','finalization refuses changed row despite converged values');
ck($GLOBALS['options'][$key]===$journal&&$GLOBALS['options'][$cpKey]===$beforeCp&&$GLOBALS['drive_revision']===$beforeRevision+1,'recovery refusals preserve evidence without replay');
echo "ACTIVITY_POSTWRITE_RECOVERY_IDENTITY_CASES: 6/6 PASS\n";

// Checkpoint continuity across independent operations, without automatic migration.
$id=112;$GLOBALS['wp_values'][$id]=['biography'=>'Base 112'];
$GLOBALS['drive_value']='Base 112';$GLOBALS['drive_revision']++;
$seed=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(!is_wp_error($seed)&&$seed['ready_for_apply'],'checkpoint identity bootstrap plan');
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope($id),['plan_sha256'=>$seed['plan_sha256']])))),'checkpoint identity bootstrap');
$suffix=hash('sha256',MAD4B_SCP_Site_Profile::site_uuid().'|vendor|'.$id);
$cpKey='mad4b_asyn_checkpoint_'.$suffix;$key='mad4b_asyn_operation_'.$suffix;
$cp=$GLOBALS['options'][$cpKey];
ck($cp['native_storage_identity_sha256']===$seed['native_storage_identity_sha256'],'bootstrap checkpoint retains approved native identity');
$p=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(!is_wp_error($p)&&$p['ready_for_apply'],'same physical checkpoint permits planning');
MAD4B_SCP_Resource_Registry::$row_generation++;
$r=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_checkpoint_storage_identity_changed','same-value row replacement between cycles requires review');
ck($GLOBALS['options'][$cpKey]===$cp&&!isset($GLOBALS['options'][$key]),'changed identity leaves checkpoint and operation untouched');
MAD4B_SCP_Resource_Registry::$row_generation--;
unset($GLOBALS['options'][$cpKey]['native_storage_identity_sha256']);$legacy=$GLOBALS['options'][$cpKey];
$r=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_checkpoint_storage_identity_missing'&&$GLOBALS['options'][$cpKey]===$legacy,'legacy checkpoint is not silently adopted');
$GLOBALS['options'][$cpKey]='malformed fixture checkpoint';
$r=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_checkpoint_missing_or_drifted','malformed existing checkpoint is not bootstrap');
$GLOBALS['options'][$cpKey]=$cp;
$GLOBALS['wp_values'][$id]['biography']='Next 112';
$p=MAD4B_SCP_Activity_Sync_Runtime::plan(scope($id));
ck(!is_wp_error($p)&&$p['native_storage_identity_sha256']===$cp['native_storage_identity_sha256'],'value change retains physical identity');
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope($id),['plan_sha256'=>$p['plan_sha256']])))),'next operation queued');
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope($id)))),'next operation step');
$done=MAD4B_SCP_Activity_Sync_Runtime::advance(confirmed(scope($id)));
ck(!is_wp_error($done)&&$done['state']==='complete'&&$GLOBALS['options'][$cpKey]['native_storage_identity_sha256']===$cp['native_storage_identity_sha256']&&$GLOBALS['options'][$cpKey]['sources']!==$cp['sources'],'checkpoint advancement retains identity while updating values');
echo "ACTIVITY_CHECKPOINT_STORAGE_IDENTITY: 8/8 assertions PASS\n";

// Isolated SQL double: assert the original CAS uses the approved physical row.
if(!defined('ARRAY_A'))define('ARRAY_A','ARRAY_A');
function wp_cache_delete($key,$group=''){return true;}
function do_action($hook,...$args){}
class Activity_Meta_CAS_Fixture extends MSR02_Atomic_Option_SQL {
 public $postmeta='wp_postmeta'; public $selected=900;public $writes=0;public $replace_after_write=false;
 public function get_results($prepared,$mode){$a=$prepared['args'];return [['meta_id'=>$this->selected,'meta_value'=>$GLOBALS['wp_values'][$a[0]][$a[1]]]];}
 public function query($prepared){
  if(strpos($prepared['sql'],'UPDATE wp_postmeta')===false)return parent::query($prepared);
  $a=$prepared['args'];ck(count($a)===5&&strpos($prepared['sql'],'post_id = %d AND BINARY meta_key = BINARY %s')!==false,'CAS binds post and exact key bytes');
  if($a[1]!==900||$GLOBALS['wp_values'][$a[2]][$a[3]]!==$a[4])return 0;
  $GLOBALS['wp_values'][$a[2]][$a[3]]=$a[0];$this->writes++;if($this->replace_after_write)MAD4B_SCP_Resource_Registry::$row_generation++;return 1;
 }
}
$GLOBALS['wpdb']=new Activity_Meta_CAS_Fixture();
$binding=$method->invoke(null,scope(112));$source=$binding['sources']['wordpress'];
$expected=MAD4B_SCP_Activity_Sync_Runtime::read_wordpress($source,['biography'],$binding);
$write=static fn($e)=>MAD4B_SCP_Activity_Sync_Runtime::write_wordpress($source,'biography','New CAS value',$e,$binding);
$r=$write($expected);ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_wp_native_row_unbound','unbound row rejected');
$native=MAD4B_SCP_Resource_Registry::observe_native_field_parity(112,'biography');
$expected['native_storage_row_identity_sha256']=$native['storage_row_identity_sha256'];
MAD4B_SCP_Resource_Registry::$storage='jetengine_custom_post_meta';
$r=$write($expected);ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_wp_native_row_changed','core writer rejects custom storage');
MAD4B_SCP_Resource_Registry::$storage='wordpress_postmeta';
$GLOBALS['wpdb']->selected=901;
$r=$write($expected);ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_wp_native_row_changed'&&$GLOBALS['wpdb']->writes===0,'replacement selected before CAS cannot be written');
$GLOBALS['wpdb']->selected=900;
$r=$write($expected);ck(!is_wp_error($r)&&$r['fields']['biography']==='New CAS value'&&$GLOBALS['wpdb']->writes===1,'exact selected row CAS succeeds');
$GLOBALS['wp_values'][112]['biography']='Before replaced row';
$expected=MAD4B_SCP_Activity_Sync_Runtime::read_wordpress($source,['biography'],$binding);
$expected['native_storage_row_identity_sha256']=MAD4B_SCP_Resource_Registry::observe_native_field_parity(112,'biography')['storage_row_identity_sha256'];
$GLOBALS['wpdb']->replace_after_write=true;
$r=$write($expected);ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_sync_wp_postwrite_native_uncertain'&&$GLOBALS['wp_values'][112]['biography']==='New CAS value'&&$GLOBALS['wpdb']->writes===2,'same logical readback cannot certify replaced physical row');
$GLOBALS['wpdb']->replace_after_write=false;
echo "ACTIVITY_APPROVED_NATIVE_ROW_CAS: 5/5 PASS\n";

// A registered core writer must not advertise a custom field as writable.
MAD4B_SCP_Resource_Registry::$storage='jetengine_custom_post_meta';
MAD4B_SCP_Content_Experience_Profiles::$owner='drive';
$GLOBALS['wp_values'][113]=['biography'=>'Local 113'];$GLOBALS['drive_value']='Remote 113';$GLOBALS['drive_revision']++;
$plan=MAD4B_SCP_Activity_Sync_Runtime::plan(array_merge(scope(113),['field_sources'=>['biography'=>'drive']]));
ck(!is_wp_error($plan)&&!$plan['ready_for_apply']&&$plan['requires_manual_reconciliation']&&empty($plan['steps']),'bootstrap refuses unsupported custom destination writer');
$GLOBALS['wp_values'][113]['biography']='Remote 113';
$seed=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(113));
ck(!is_wp_error($seed)&&$seed['ready_for_apply'],'equal custom fields need no writer');
ck(!is_wp_error(MAD4B_SCP_Activity_Sync_Runtime::begin(confirmed(array_merge(scope(113),['plan_sha256'=>$seed['plan_sha256']])))),'equal custom fields initialize checkpoint');
$GLOBALS['drive_value']='Changed remote 113';$GLOBALS['drive_revision']++;
$plan=MAD4B_SCP_Activity_Sync_Runtime::plan(scope(113));
ck(is_wp_error($plan)&&$plan->get_error_code()==='mad4b_sync_conditional_writer_missing','established sync refuses unsupported custom destination writer');
MAD4B_SCP_Content_Experience_Profiles::$owner='wordpress';
$GLOBALS['wp_values'][114]=['biography'=>'Local 114'];$GLOBALS['drive_value']='Remote 114';$GLOBALS['drive_revision']++;
$plan=MAD4B_SCP_Activity_Sync_Runtime::plan(array_merge(scope(114),['field_sources'=>['biography'=>'wordpress']]));
ck(!is_wp_error($plan)&&$plan['ready_for_apply']&&count($plan['steps'])===1&&$plan['steps'][0]['destination']==='drive','custom read source remains eligible for external destination');
MAD4B_SCP_Resource_Registry::$storage='wordpress_postmeta';
echo "ACTIVITY_FIELD_WRITER_RESOLUTION: 5/5 PASS\n";
