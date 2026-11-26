<?php
// Isolated MariaDB test. No live WP config, data, routes or credentials.
if(PHP_SAPI!=='cli'||!is_file('/fixture-db/.abk-isolated-fixture'))exit(2);
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
class WP_Error{function __construct(public string $code,...$a){}function get_error_code(){return $this->code;}}
function current_user_can($cap,...$ids){return !in_array($ids[0]??$cap,$GLOBALS["denied_caps"]??[],true);}
function get_current_user_id(){return 101;}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v){return json_encode($v);}
function absint($v){return abs((int)$v);}
function apply_filters($k,$v){return $k==='abk_allow_qa_fixture_binding'?true:$v;}
function wc_get_order($id){return new class($id){function __construct(private int $id){}function get_id(){return $this->id;}function get_status(){return 'pending';}function is_paid(){return false;}function get_edit_order_url(){return '/fixture-order/'.$this->id;}function get_created_via(){return 'abk_qa';}function get_meta($k){return 'yes';}};}
function current_time($a,$gmt=false){return gmdate('Y-m-d H:i:s');}
mysqli_report(MYSQLI_REPORT_OFF);
class FixtureDB {
 public string $prefix='fixture_';public string $last_error='';public mysqli $db;public int $fail_hold_update_at=0;private int $hold_updates=0;public int $fail_allocation_update_at=0;private int $allocation_updates=0;
 function __construct(){
  $this->db=new mysqli('localhost','root','','abk_fixture',0,'/fixture-db/mysql.sock');
  if($this->db->connect_errno)throw new RuntimeException('isolated fixture unavailable');
  $this->db->query('SET SESSION innodb_lock_wait_timeout=10');
 }
 function get_charset_collate(){return 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin';}
 function prepare($sql,...$a){
  $i=0;return preg_replace_callback('/%%|%[sd]/',function($m)use(&$i,$a){
   if($m[0]==='%%')return '%';
   $v=$a[$i++];return $m[0]==='%d'?(string)(int)$v:"'".$this->db->real_escape_string((string)$v)."'";
  },$sql);
 }
 function query($s){$r=$this->db->query($s);$this->last_error=$this->db->error;return $r===false?false:($r===true?$this->db->affected_rows:$r);}
 function get_results($s,$mode){$r=$this->query($s);return $r instanceof mysqli_result?$r->fetch_all(MYSQLI_ASSOC):null;}
 function get_row($s,$mode){$r=$this->query($s);return $r instanceof mysqli_result?$r->fetch_assoc():null;}
 function get_col($s){$r=$this->query($s);return $r instanceof mysqli_result?array_column($r->fetch_all(MYSQLI_NUM),0):null;}
 function get_var($s){$r=$this->query($s);return $r instanceof mysqli_result?($r->fetch_row()[0]??null):null;}
 function value($v){return $v===null?'NULL':"'".$this->db->real_escape_string((string)$v)."'";}
 function insert($table,$row){if(!empty($GLOBALS['fail_member_transfer_audit'])&&str_ends_with($table,'member_transfer_events'))return false;if(!empty($GLOBALS['fail_reassignment_audit'])&&str_ends_with($table,'physical_reassignment_events'))return false;return $this->query("INSERT INTO `$table` (`".implode('`,`',array_keys($row))."`) VALUES (".implode(',',array_map([$this,'value'],$row)).")");}
 function update($table,$row,$where){
  if($this->fail_allocation_update_at>0&&str_ends_with($table,'shared_allocations')&&++$this->allocation_updates===$this->fail_allocation_update_at)return false;
  if($this->fail_hold_update_at>0&&str_ends_with($table,'inventory_holds')&&++$this->hold_updates===$this->fail_hold_update_at)return false;
  $pairs=fn($r)=>array_map(fn($k)=>"`$k`=".$this->value($r[$k]),array_keys($r));
  return $this->query("UPDATE `$table` SET ".implode(',',$pairs($row))." WHERE ".implode(' AND ',$pairs($where)));
 }
}
$wpdb=new FixtureDB;
$p=dirname(__DIR__,3).'/wp-content/plugins/accommodation-booking-core/includes/';
require $p.'110-inventory-ledger.php';require $p.'123-sharing-allocation-ledger.php';require $p.'111-inventory-expiry-worker.php';require $p.'113-woocommerce-booking-binding.php';
$c=ABK_Sharing_Allocation_Ledger::class;
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo 'PASS '.$msg.PHP_EOL;}
function count_rows($table,$where='1'){global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM `$table` WHERE $where");}
function err($v,$c){return is_wp_error($v)&&$v->get_error_code()===$c;}
$cmd=$argv[1]??'';
if(in_array($cmd,['member-split-race','verify-member-split-race'],true)){
 $a='fixture_group_A';$b='fixture_group_B';$id=str_repeat('a',32);
 if($cmd==='member-split-race'){
  $actor=$argv[2];ck($wpdb->insert('fixture_race_barrier',['race_name'=>$cmd,'actor'=>$actor])===1,'member split race barrier');
  $deadline=microtime(true)+15;
  while((int)$wpdb->get_var("SELECT COUNT(*) FROM fixture_race_barrier WHERE race_name='member-split-race'")!==2){if(microtime(true)>$deadline)throw new RuntimeException('barrier timeout');usleep(20000);}
  $v=$c::transfer($a,$b,11,4,2,false,$id);
  echo 'SPLIT_RESULT '.(is_wp_error($v)?$v->get_error_code():'success').PHP_EOL;
 }else{
  ck(count_rows('fixture_abk_member_transfer_events')===1,'only one concurrent member transfer committed audit');
  ck(count_rows('fixture_abk_individual_member_nights',"group_token='$b' AND member_id='$id'")===3&&count_rows('fixture_abk_individual_member_nights')===9,'one complete identity move, no duplicate or lost nights');
  ck((int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='$a'")===5&&(int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='$b'")===3,'both revisions advance once');
 }
 exit;
}
if(in_array($cmd,['member-expiry-race','verify-member-expiry-race'],true)){
 $a='fixture_group_A';$b='fixture_group_B';$id=str_repeat('a',32);
 if($cmd==='member-expiry-race'){
  $actor=$argv[2];ck($wpdb->insert('fixture_race_barrier',['race_name'=>$cmd,'actor'=>$actor])===1,'member expiry race barrier');
  $deadline=microtime(true)+15;
  while((int)$wpdb->get_var("SELECT COUNT(*) FROM fixture_race_barrier WHERE race_name='member-expiry-race'")!==2){if(microtime(true)>$deadline)throw new RuntimeException('barrier timeout');usleep(20000);}
  $v=$actor==='transfer'?$c::transfer($a,$b,11,4,2,false,$id):abk_inventory_expire_stay('unit:71','2027-08-15','2027-08-18',$b);
  echo 'EXPIRY_RACE_RESULT '.(is_wp_error($v)?$v->get_error_code():'success').PHP_EOL;
 }else{
  ck(count_rows('fixture_abk_member_transfer_events')===0,'already due target cannot receive member');
  ck(count_rows('fixture_abk_individual_member_nights',"group_token='$a'")===6&&count_rows('fixture_abk_individual_member_nights',"group_token='$b'")===0,'expiry retains original members and removes expired target identities');
  ck(count_rows('fixture_abk_inventory_holds',"hold_token LIKE 'fixture_group_B_%' AND state='expired'")===3,'all expired target nights released');
  ck((int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots')===9,'expiry decrements native stock once');
  ck((int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='$a'")===4&&(int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='$b'")===3,'only expiry changes group revision');
 }
 exit;
}
if($cmd==='member-split'){
 $a='fixture_group_A';$b='fixture_group_B';$r='fixture_race_A';$ledger=ABK_Member_Night_Ledger::class;$schema=ABK_Member_Split_Schema::class;
 $m=static fn($id,$req)=>['member_id'=>str_repeat($id,32),'request_id'=>$req,'tour_id'=>11,'tour_rate_id'=>31,'form_id'=>81,'submission_id'=>100+$req];
 $days=['2027-08-15','2027-08-16','2027-08-17'];$x=[['request_id'=>11,'adults'=>2]];$y=[['request_id'=>13,'adults'=>1]];
 $first=str_repeat('a',32);$second=str_repeat('b',32);
 ck($ledger::install()===true&&$schema::mode()==='legacy','member schema with original aggregate key');
 ck(is_array($c::reconcile($a,3,$x,2))&&is_array($c::reconcile($a,3,$x,3,[$m('a',11),$m('b',11)])),'source two member identities');
 ck(is_array($c::reconcile($b,3,$y,0))&&is_array($c::reconcile($b,3,$y,1,[$m('c',13)])),'target one member identity');
 ck(err($c::transfer($a,$b,11,4,2,false,$first),'member_split_schema_unavailable'),'split disabled before migration');
 $before=$wpdb->get_results('SELECT * FROM fixture_abk_shared_member_nights ORDER BY request_id,slot_date,group_token',ARRAY_A);
 ck($schema::install()===true&&$schema::mode()==='split','offline aggregate key expansion');
 ck($schema::install()===true&&$before===$wpdb->get_results('SELECT * FROM fixture_abk_shared_member_nights ORDER BY request_id,slot_date,group_token',ARRAY_A),'migration preserves original aggregate rows and is repeatable');
 ck(err($c::reconcile($r,3,[['request_id'=>11,'adults'=>1]],0),'sharing_allocation_member_conflict_or_write_failed'),'legacy duplicate guard after expanded key');
 $audit=ABK_Member_Transfer_Audit::class;
 ck(err($c::transfer($a,$b,11,4,2,false,$first),'member_transfer_audit_unavailable'),'missing audit schema refuses individual transfer');
 ck($audit::install()===true&&$audit::install()===true,'explicit audit schema install repeatable');
 $GLOBALS['denied_caps']=[31];
 ck(err($c::transfer($a,$b,11,4,2,false,$first),'member_transfer_actor_denied'),'original rate permission required');
 $GLOBALS['denied_caps']=[];
 if(($argv[2]??'')==='race-prep')exit;
 if(($argv[2]??'')==='expiry-prep'){
  $past=gmdate('Y-m-d H:i:s',time()-60);
  ck($wpdb->update('fixture_abk_inventory_groups',['expires_at'=>$past],['group_token'=>$b])===1,'target group already due');
  ck($wpdb->query($wpdb->prepare('UPDATE fixture_abk_inventory_holds SET expires_at=%s WHERE hold_token LIKE %s',$past,$b.'_%'))===3,'target nightly holds already due');
  exit;
 }

 $snapshot=static fn()=>[$wpdb->get_results('SELECT * FROM fixture_abk_shared_member_nights ORDER BY request_id,slot_date,group_token',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_individual_member_nights ORDER BY member_id,slot_date',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_shared_allocations ORDER BY group_token',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_member_transfer_events ORDER BY id',ARRAY_A)];
 $old=$snapshot();
 ck(err($c::transfer($a,$b,11,4,2,false,str_repeat('f',32)),'member_split_identity_missing')&&$old===$snapshot(),'unknown member denied without mutation');
 $wpdb->fail_allocation_update_at=2;
 ck(err($c::transfer($a,$b,11,4,2,false,$first),'sharing_transfer_revision_write_failed')&&$old===$snapshot(),'second revision failure rolls back identities and aggregate');
 $wpdb->fail_allocation_update_at=0;
 $GLOBALS['fail_member_transfer_audit']=true;
 ck(err($c::transfer($a,$b,11,4,2,false,$first),'member_transfer_audit_write_failed')&&$old===$snapshot(),'audit insert failure rolls back member nights counts revisions and stock');
 $GLOBALS['fail_member_transfer_audit']=false;
 $v=$c::transfer($a,$b,11,4,2,false,$first);
 ck(is_array($v)&&$v['source_occupied']===1&&$v['target_occupied']===2&&!$v['source_released'],'single member moved while other member stays');
 ck($snapshot()[3]===$old[3]&&count_rows('fixture_abk_individual_member_nights')===9,'split preserves native inventory and total member nights');
 $event=$wpdb->get_row('SELECT * FROM fixture_abk_member_transfer_events',ARRAY_A);
 ck($v['audit_recorded']&&(int)$event['actor_id']===101&&$event['member_id']===$first&&(int)$event['request_id']===11&&(int)$event['submission_id']===111,'audit records exact actor and original source');
 ck((int)$event['from_revision']===4&&(int)$event['to_revision']===2&&(int)$event['from_occupied_before']===2&&(int)$event['from_occupied_after']===1&&(int)$event['to_occupied_before']===1&&(int)$event['to_occupied_after']===2,'audit records exact before and after group counts and revisions');

 ck(count_rows('fixture_abk_shared_member_nights','request_id=11')===6,'same original request has two groups per night');
 ck($ledger::read($a,$days,[11=>1])['members']===[$m('b',11)]&&$ledger::read($b,$days,[11=>1,13=>1])['members']===[$m('a',11),$m('c',13)],'split matrices preserve exact member sources');
 require_once $p.'139-member-allocation-projection.php';
 $make=static function($req,$ids){
  $row=['request_id'=>$req,'declared_adults'=>count($ids),'tour_id'=>11,'tour_rate_id'=>31,'form_id'=>81,'submission_id'=>100+$req,'choice_integrity_verified'=>true];
  $roster=[];foreach($ids as $i=>$id)$roster[]=['member_id'=>$id,'request_id'=>$req,'ordinal'=>$i+1,'persistent_request_member'=>true,'roster_integrity_verified'=>true,'declared_adult_age_status'=>'declared_adult'];
  return ['row'=>$row,'roster'=>['details_complete'=>true,'travelers'=>$roster]];
 };
 $scope=['property_id'=>61,'unit_id'=>71,'checkin'=>$days[0],'checkout'=>'2027-08-18','capacity'=>3];
 $source=[11=>$make(11,[$first,$second]),13=>$make(13,[str_repeat('c',32)])];
 $local=static function($token,$counts,$number,$id,$rev)use($scope,$source,$days,$ledger){
  $g=['state'=>'recorded_active_hold','native_state'=>'held','matches_selected_capacity'=>true,'physical_assignment'=>['state'=>'recorded_assignment','number'=>$number],'revision'=>$rev,'capacity'=>3,'occupied_places'=>array_sum($counts),'remaining_places'=>3-array_sum($counts),'reference'=>substr(hash('sha256',$token),0,12),'members'=>$counts];
  return abk_member_allocation_stored_project($g,$scope,['physical_id'=>$id,'unit_id'=>71,'number'=>$number,'state'=>'in_service'],$source,$ledger::read($token,$days,$counts));
 };
 $pa=$local($a,[11=>1],'101',str_repeat('d',32),5);$pb=$local($b,[11=>1,13=>1],'102',str_repeat('e',32),3);
 ck(is_array($pa)&&is_array($pb)&&array_column($pa['members'],'member_id')===[$second]&&array_column($pb['members'],'member_id')===[$first,str_repeat('c',32)],'actual persisted split matrices select only assigned identities from full synthetic source');
 ck($pa['occupied_places']+$pb['occupied_places']===3&&$pa['remaining_places']+$pb['remaining_places']===3,'both projections conserve group counts');
 require_once $p.'099-entity-map.php';require_once $p.'125-sharing-workspace-admin.php';
 function get_post_type($id){return [61=>'properties',71=>'units'][$id]??'post';}
 function get_post_status($id){return 'publish';}
 function get_post_meta($id,$key,$single=false){return [];}
 ck($wpdb->query('CREATE TABLE fixture_jet_rel_default (rel_id BIGINT,parent_object_id BIGINT,child_object_id BIGINT) ENGINE=InnoDB')!==false&&$wpdb->insert('fixture_jet_rel_default',['rel_id'=>223,'parent_object_id'=>61,'child_object_id'=>71])===1,'unique property relation for request-wide read');
 $read=static fn()=>abk_request_allocation_read($source[11]['row'],$scope,$source[11]['roster']);
 $wide=$read();
 ck(is_array($wide)&&$wide['state']==='complete_recorded_distribution'&&$wide['allocated_places']===2&&count($wide['groups'])===2,'native request-wide read verifies both split groups across all nights');
 ck($wide['groups'][0]['member_ids']===[$second]&&$wide['groups'][1]['member_ids']===[$first]&&!$wide['transfer_authorized'],'request-wide read shows exact members and no transfer authority');
 $offer=['departure'=>'2027-08-13','stage'=>'stay-1','rate'=>81,'currency'=>'USD','basis'=>'per_person','policy'=>str_repeat('a',64),'rules'=>['traveler_preferences'],'unmatched'=>'wait_for_match'];
 $rank=abk_member_matching_rank($pa,$second,[$pb],[11=>$offer,13=>$offer]);
 ck(is_array($rank)&&count($rank['candidates'])===1&&$rank['candidates'][0]['number']==='102'&&$rank['candidates'][0]['fills_group']&&$rank['candidates'][0]['source_release_possible'],'persisted split matrices rank merge candidate without executing move');
 ck($rank['candidates'][0]['state']==='review_required'&&!$rank['transfer_authorized'],'native matrix ranking does not grant transfer permission');
 $evidence=[11=>['review_revision'=>1,'offer_digest'=>str_repeat('a',64),'roster_digest'=>str_repeat('b',64)],13=>['review_revision'=>2,'offer_digest'=>str_repeat('c',64),'roster_digest'=>str_repeat('d',64)]];
 $prior=$snapshot();
 $proposal=abk_member_transfer_proposal($pa,$pb,$second,[11=>$offer,13=>$offer],true,$evidence);
 ck(is_array($proposal)&&count($proposal['requirements'])===11&&$proposal['release_empty_source'],'persisted split identities derive exact affected-member and pair requirements');
 ck(abk_member_transfer_approval_status($proposal)['pending_count']===11&&$prior===$snapshot(),'missing approval provider leaves all native records unchanged');

 ck($snapshot()[0]!==[]&&count_rows('fixture_abk_individual_member_nights')===9,'matching rank leaves stored member nights intact');

 $saved=$wpdb->get_row("SELECT * FROM fixture_abk_individual_member_nights WHERE member_id='$first' AND slot_date='2027-08-16'",ARRAY_A);
 ck($wpdb->query("DELETE FROM fixture_abk_individual_member_nights WHERE member_id='$first' AND slot_date='2027-08-16'")===1,'incomplete split member night fixture');
 ck(is_wp_error($read()),'partial nightly matrix cannot become complete or partial valid distribution');
 ck($wpdb->insert('fixture_abk_individual_member_nights',$saved)===1,'restore split member night');
 $wpdb->update('fixture_abk_individual_member_nights',['request_id'=>999],['member_id'=>$first,'slot_date'=>'2027-08-16']);
 ck(is_wp_error($read()),'foreign request identity discovered through member ID lookup');
 $wpdb->update('fixture_abk_individual_member_nights',['request_id'=>11],['member_id'=>$first,'slot_date'=>'2027-08-16']);
 ck($wpdb->insert('fixture_jet_rel_default',['rel_id'=>223,'parent_object_id'=>62,'child_object_id'=>71])===1&&err($read(),'request_allocation_property_ambiguous'),'ambiguous parent fails request-wide read');
 ck($wpdb->query('DELETE FROM fixture_jet_rel_default WHERE parent_object_id=62')===1,'restore unique parent relation');


 ck(err($c::transfer($a,$b,11,4,2,false,$second),'sharing_allocation_revision_conflict'),'stale split revisions rejected');
 ck(err($c::reconcile($r,3,[['request_id'=>11,'adults'=>1]],0),'sharing_allocation_member_conflict_or_write_failed'),'legacy insertion cannot overlap split request');
 ck(err($c::transfer($a,$b,11,5,3,false,$second),'sharing_transfer_last_request_requires_close'),'explicit last-member release required');
 $preRelease=$snapshot();$GLOBALS['fail_member_transfer_audit']=true;
 ck(err($c::transfer($a,$b,11,5,3,true,$second),'member_transfer_audit_write_failed')&&$preRelease===$snapshot(),'audit failure also restores last-member release and stock');
 $GLOBALS['fail_member_transfer_audit']=false;
 $v=$c::transfer($a,$b,11,5,3,true,$second);
 ck(is_array($v)&&$v['source_released']&&$v['source_occupied']===0&&$v['target_occupied']===3,'last member merge releases source native hold');
 ck(count_rows('fixture_abk_individual_member_nights',"group_token='$a'")===0&&count_rows('fixture_abk_individual_member_nights',"group_token='$b'")===9,'all members now owned by destination');
 ck($ledger::read($b,$days,[11=>2,13=>1])['members']===[$m('a',11),$m('b',11),$m('c',13)],'merged roster retains source identities');
 ck((int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots')===9,'only one native hold released across three nights');
 ck(is_array($c::close($b,4,'released'))&&count_rows('fixture_abk_individual_member_nights')===0,'close cleans merged identity matrix');
 ck($read()['state']==='no_recorded_distribution','released groups no longer count toward current request allocation');
 ck(count_rows('fixture_abk_member_transfer_events')===2&&count_rows('fixture_abk_member_transfer_events','source_released=1')===1,'successful audit events retained after close');
 $history=static fn()=>abk_member_transfer_history($source[11]['row'],$scope,$source[11]['roster']);
 $h=$history();
 ck(is_array($h)&&count($h['events'])===2&&$h['events'][0]['member_id']===$second&&$h['events'][0]['released']&&$h['events'][1]['member_id']===$first,'history retained after both groups close and member rows removed');
 ck($h['events'][0]['from']===substr(hash('sha256',$a),0,12)&&$h['events'][0]['to']===substr(hash('sha256',$b),0,12)&&!str_contains(json_encode($h),$a)&&!$h['historical_room_numbers_verified'],'history exposes only hashed group refs and no invented room labels');
 $GLOBALS['denied_caps']=[61];ck(is_wp_error($history()),'history requires property permission');$GLOBALS['denied_caps']=[];
 $GLOBALS['denied_caps']=[31];ck(is_wp_error($history()),'history requires original rate permission');$GLOBALS['denied_caps']=[];
 $other=abk_member_transfer_history($source[13]['row'],$scope,$source[13]['roster']);ck($other['events']===[],'unmoved original traveler has no transfer history');
 $wpdb->update('fixture_abk_member_transfer_events',['submission_id'=>999],['member_id'=>$first]);
 ck(err($history(),'member_transfer_history_invalid'),'history rejects changed source reference');
 $wpdb->update('fixture_abk_member_transfer_events',['submission_id'=>111],['member_id'=>$first]);
 ck(is_array($history()),'exact source restoration recovers history');


 exit;
}
if($cmd==='member-nights'){
 $a='fixture_group_A';$b='fixture_group_B';$ledger=ABK_Member_Night_Ledger::class;
 $m=static fn($id,$req)=>['member_id'=>str_repeat($id,32),'request_id'=>$req,'tour_id'=>11,'tour_rate_id'=>31,'form_id'=>81,'submission_id'=>100+$req];
 $days=['2027-08-15','2027-08-16','2027-08-17'];$x=[['request_id'=>11,'adults'=>1]];
 ck($ledger::schema()===false,'legacy schema absence explicit');
 ck(err($c::reconcile($a,3,$x,2,[$m('a',11)]),'member_night_schema_unavailable'),'no implicit migration');
 ck($ledger::install()===true&&$ledger::schema()===true,'explicit member-night schema with exact unique keys');
 ck($ledger::install()===true,'schema install repeatable');
 ck(is_array($c::reconcile($a,3,[['request_id'=>11,'adults'=>2]],2)),'whole-request count two fixture');
 $x=[['request_id'=>11,'adults'=>2]];
 $stock=$wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A);
 ck(err($c::reconcile($a,3,$x,3,[$m('a',11)]),'member_night_roster_incomplete'),'incomplete roster refused');
 ck(err($c::reconcile($a,3,$x,3,[$m('a',11),$m('a',11)]),'member_night_roster_conflict'),'duplicate identity refused');
 $r=$c::reconcile($a,3,$x,3,[$m('a',11),$m('b',11)]);
 ck(is_array($r)&&$r['revision']===4&&$r['members']===2&&$r['nights']===3,'six member-night claims bound in native transaction');
 ck(count_rows('fixture_abk_individual_member_nights')===6&&$wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A)===$stock,'member identities do not change stock');
 $read=$ledger::read($a,$days,[11=>2]);
 ck($read['state']==='recorded_whole_request'&&$read['members']===[$m('a',11),$m('b',11)],'exact individual matrix and source references');
 ck(err($c::reconcile($a,3,$x,4),'member_night_aware_operation_required'),'legacy reconcile cannot discard individual identities');
 ck(is_array($c::reconcile($b,3,[['request_id'=>13,'adults'=>1]],0)),'second native group fixture');
 ck(err($c::reconcile($b,3,[['request_id'=>13,'adults'=>1]],1,[$m('a',13)]),'member_night_conflict_or_write_failed'),'same persistent member cannot occupy two groups on same night');
 ck(count_rows('fixture_abk_individual_member_nights',"group_token='$b'")===0,'overlap rolls back second group');
 ck(err($c::transfer($a,$b,11,4,1,true),'member_night_aware_operation_required'),'legacy transfer refuses individual-bound source');
 ck(err($c::transfer($b,$a,13,1,4,true),'member_night_aware_operation_required'),'legacy transfer refuses individual-bound target');
 $lost=$wpdb->get_row("SELECT * FROM fixture_abk_individual_member_nights WHERE member_id='".str_repeat('b',32)."' AND slot_date='2027-08-16'",ARRAY_A);
 ck($wpdb->query("DELETE FROM fixture_abk_individual_member_nights WHERE member_id='".str_repeat('b',32)."' AND slot_date='2027-08-16'")===1,'incomplete matrix fixture');
 ck(err($ledger::read($a,$days,[11=>2]),'member_night_matrix_incomplete'),'partial persisted matrix rejected');
 ck($wpdb->insert('fixture_abk_individual_member_nights',$lost)===1,'restore complete matrix');
 $wpdb->fail_allocation_update_at=1;
 ck(err($c::reconcile($b,3,[['request_id'=>13,'adults'=>1]],1,[$m('c',13)]),'sharing_allocation_write_failed'),'injected revision failure after member insertion');
 ck(count_rows('fixture_abk_individual_member_nights',"group_token='$b'")===0,'failed revision rolls back inserted member nights');
 $wpdb->fail_allocation_update_at=0;
 ck(is_array($c::reconcile($b,3,[['request_id'=>13,'adults'=>1]],1,[$m('c',13)])),'second distinct member bound');
 ck(is_array($c::close($a,4,'released'))&&count_rows('fixture_abk_individual_member_nights',"group_token='$a'")===0,'native close releases member nights atomically');
 ck(count_rows('fixture_abk_individual_member_nights',"group_token='$b'")===3,'close preserves unrelated group identities');
 ck($c::close($a,4,'released')['idempotent']===true,'close retry does not release again');
 $past=gmdate('Y-m-d H:i:s',time()-60);
 $wpdb->update('fixture_abk_inventory_groups',['expires_at'=>$past],['group_token'=>$b]);
 $wpdb->query($wpdb->prepare('UPDATE fixture_abk_inventory_holds SET expires_at=%s WHERE hold_token LIKE %s',$past,$b.'_%'));
 ck(is_array(abk_inventory_expire_stay('unit:71','2027-08-15','2027-08-18',$b))&&count_rows('fixture_abk_individual_member_nights')===0,'native expiry removes remaining member nights');
 exit;
}

if(in_array($cmd,['race','revision-race'],true)){
 $token=$argv[2];$actor=$argv[3]??$token;
 if($wpdb->insert('fixture_race_barrier',['race_name'=>$cmd,'actor'=>$actor])!==1)throw new RuntimeException('barrier insert failed');
 $deadline=microtime(true)+15;
 while((int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM fixture_race_barrier WHERE race_name=%s',$cmd))!==2){
  if(microtime(true)>$deadline)throw new RuntimeException('race barrier timeout');
  usleep(20000);
 }
 $r=$cmd==='race'?$c::reconcile($token,3,[['request_id'=>99,'adults'=>1]],0):
  $c::reconcile($token,3,[['request_id'=>11,'adults'=>1],['request_id'=>$actor==='a'?101:102,'adults'=>1]],2);
 echo is_wp_error($r)?'RACE_RESULT '.$r->get_error_code().PHP_EOL:'RACE_RESULT success'.PHP_EOL;
 exit;
}
if($cmd==='verify-race'){
 ck(count_rows('fixture_abk_shared_member_nights','request_id=99')===3,'concurrent competing groups own exactly one request per night');
 ck(count_rows('fixture_abk_shared_allocations',"group_token IN ('fixture_race_A','fixture_race_B')")===1,'only winning allocation committed');
 exit;
}
if($cmd==='verify-revision-race'){
 ck((int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='fixture_group_A'")===3,'concurrent same-group revisions advance once');
 ck(count_rows('fixture_abk_shared_member_nights','request_id IN (101,102)')===3,'only winning membership change committed');
 exit;
}
if(in_array($cmd,['physical','physical-race','verify-physical-race','private-physical','reassign-race','verify-reassign-race'],true)){
 require $p.'099-entity-map.php';require $p.'129-physical-unit-catalog-admin.php';
 function get_post_type($id){return [61=>'properties',71=>'units',72=>'units'][$id]??'post';}
 function get_post_status($id){return 'publish';}
 function get_post_meta($id,$key,$single=false){return $GLOBALS['fixture_catalog'];}
 $physical=ABK_Physical_Unit_Claims::class;
 $one=str_repeat('a',32);$two=str_repeat('b',32);$out=str_repeat('c',32);$third=str_repeat('d',32);
 $GLOBALS['fixture_catalog']=[['schema'=>1,'units'=>[
 ['physical_id'=>$one,'unit_id'=>71,'number'=>'101','state'=>'in_service'],
 ['physical_id'=>$two,'unit_id'=>71,'number'=>'102','state'=>'in_service'],
 ['physical_id'=>$out,'unit_id'=>71,'number'=>'103','state'=>'out_of_service'],
 ['physical_id'=>$third,'unit_id'=>71,'number'=>'104','state'=>'in_service']]]];
 $a='fixture_group_A';$b='fixture_group_B';$r='fixture_race_A';
 if(in_array($cmd,['reassign-race','verify-reassign-race'],true)){
  require $p.'134-private-physical-claims.php';
  $next=str_repeat('e',32);$GLOBALS['fixture_catalog'][0]['units'][]=['physical_id'=>$next,'unit_id'=>71,'number'=>'105','state'=>'in_service'];
  $token='abk_bind_fixture_sold';
  $seq=(int)$wpdb->get_var("SELECT actor FROM fixture_race_barrier WHERE race_name='reassign-sequence'");
  if($cmd==='reassign-race'){
   $actor=$argv[2];ck($wpdb->insert('fixture_race_barrier',['race_name'=>$cmd,'actor'=>$actor])===1,'reassignment race barrier');
   $deadline=microtime(true)+15;
   while((int)$wpdb->get_var("SELECT COUNT(*) FROM fixture_race_barrier WHERE race_name='reassign-race'")!==2){if(microtime(true)>$deadline)throw new RuntimeException('barrier timeout');usleep(20000);}
   $v=abk_private_physical_assign($token,502,61,71,[$actor==='a'?$third:$next],[$two],$seq);
   echo is_wp_error($v)?'REASSIGN_RESULT '.$v->get_error_code().PHP_EOL:'REASSIGN_RESULT success'.PHP_EOL;
  }else{
   ck(count_rows('fixture_abk_physical_reassignment_events',"group_token='$token' AND id>$seq")===1,'one concurrent reassignment audit committed');
   ck(count_rows('fixture_abk_physical_unit_nights',"group_token='$token'")===3,'exactly three nightly claims retained');
   ck((int)$wpdb->get_var("SELECT COUNT(DISTINCT physical_id) FROM fixture_abk_physical_unit_nights WHERE group_token='$token'")===1,'one incoming physical cabin owns all nights');
  }
  exit;
 }
 if($cmd==='private-physical'){
  require $p.'134-private-physical-claims.php';
  ck($physical::install()===true&&$physical::multiSchema()===false,'original physical schema recognized');
  ck($wpdb->query('CREATE TABLE fixture_jet_rel_default (rel_id BIGINT,parent_object_id BIGINT,child_object_id BIGINT) ENGINE=InnoDB')!==false,'catalog relation fixture');
  ck($wpdb->insert('fixture_jet_rel_default',['rel_id'=>223,'parent_object_id'=>61,'child_object_id'=>71])===1,'native property relation');
  ck(is_array($physical::assign($a,2,61,71,$one)),'shared physical claim exists before upgrade');
  ck($physical::installMulti()===true&&$physical::multiSchema()===true,'explicit multi-unit upgrade preserves uniqueness');
  ck(count_rows('fixture_abk_physical_unit_nights')===3&&$physical::installMulti()===true,'migration preserves claims and is repeatable');
  ck(is_array(abk_inventory_transition_stay('unit:71','2027-08-15','2027-08-18',$b,'released')),'release unused private fixture');
  ck(is_array(abk_inventory_transition_stay('unit:71','2027-08-15','2027-08-18',$r,'released')),'release unused native fixture');
  ck(abk_woo_booking_binding_install()===true,'private binding schema');
  $token='abk_bind_fixture_mult';$token2='abk_bind_fixture_sold';$token3='abk_bind_fixture_exp';
  $hold=static fn($t,$q)=>abk_inventory_hold_stay('unit:71','2027-08-15','2027-08-18',$q,$t);
  ck(is_array($hold($token,2))&&is_array(abk_bind_group($token,501)),'native two-unit private reservation');
  ck(err(abk_private_physical_assign($token,501,61,71,[$two]),'private_physical_group_mismatch'),'quantity mismatch rejected');
  ck(err(abk_private_physical_assign($token,501,61,71,[$two,$two]),'private_physical_duplicate'),'duplicate room rejected');
  ck(err(abk_private_physical_assign($token,502,61,71,[$two,$third]),'private_physical_binding_mismatch'),'wrong original order rejected');
  ck(err(abk_private_physical_assign($token,501,61,71,[$one,$two]),'physical_claim_overlap_or_write_failed'),'private overlap with shared cabin rejected');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='$token'")===0,'failed claim leaves all private nights unchanged');
  $held=(int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots');
  $v=abk_private_physical_assign($token,501,61,71,[$two,$third]);
  ck(is_array($v)&&$v['units']===2&&$v['nights']===3,'two numbered cabins assigned for all nights');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='$token'")===6&&(int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots')===$held,'six claims without additional held stock');
  require_once $p.'126-sharing-groups-admin.php';
  $cal=abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18');
  ck(is_array($cal)&&$cal['rows'][0]['cells']['2027-08-15']['state']==='recorded_shared_hold','shared claim remains visible after multi-unit upgrade');
  ck($cal['rows'][1]['cells']['2027-08-15']['state']==='recorded_private_hold'&&$cal['rows'][3]['cells']['2027-08-17']['state']==='recorded_private_hold','same private reservation visible in two numbered cabins');
  $ref=substr(hash('sha256',$token),0,12);
  $detail=abk_occupancy_calendar_group_details($cal,$ref);
  ck(is_array($detail)&&$detail['private']['booking']['order']['id']===501&&array_values($detail['private']['numbers'])===['102','104'],'private drilldown shows exact complete original order and rooms');
  $lost=$wpdb->get_row("SELECT * FROM fixture_abk_physical_unit_nights WHERE group_token='$token' AND physical_id='$third' AND slot_date='2027-08-17'",ARRAY_A);
  ck($wpdb->query("DELETE FROM fixture_abk_physical_unit_nights WHERE group_token='$token' AND physical_id='$third' AND slot_date='2027-08-17'")===1,'partial assignment fixture');
  ck(abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-16')['rows'][1]['cells']['2027-08-15']['state']==='review_required','missing night outside visible date window invalidates private assignment');
  ck(is_wp_error(abk_occupancy_calendar_group_details($cal,$ref)),'stale private detail rejected');
  ck($wpdb->insert('fixture_abk_physical_unit_nights',$lost)===1,'restore partial assignment fixture');
  $next=str_repeat('e',32);
  $GLOBALS['fixture_catalog'][0]['units'][]=['physical_id'=>$next,'unit_id'=>71,'number'=>'105','state'=>'in_service'];
  ck(err(abk_private_physical_assign($token,501,61,71,[$two,$next],[$two,$third],0),'physical_reassignment_audit_unavailable'),'reassignment requires audit schema');
  ck(ABK_Physical_Reassignment::install()===true,'explicit reassignment audit schema');
  $snapshot=static fn()=>[$wpdb->get_results('SELECT * FROM fixture_abk_physical_unit_nights ORDER BY property_id,physical_id,slot_date',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_physical_reassignment_events ORDER BY id',ARRAY_A)];
  $before=$snapshot();
  ck(err(abk_private_physical_assign($token,501,61,71,[$two,$next],[$one,$third],0),'physical_reassignment_stale')&&$snapshot()===$before,'stale private room set rejected without changes');
  ck(err(abk_private_physical_assign($token,501,61,71,[$two,$one],[$two,$third],0),'physical_claim_overlap_or_write_failed')&&$snapshot()===$before,'occupied shared room rejects private move with rollback');
  $GLOBALS['fail_reassignment_audit']=true;
  ck(err(abk_private_physical_assign($token,501,61,71,[$two,$next],[$two,$third],0),'physical_reassignment_audit_write_failed')&&$snapshot()===$before,'audit failure rolls back room changes');
  $GLOBALS['fail_reassignment_audit']=false;
  $move=abk_private_physical_assign($token,501,61,71,[$two,$next],[$two,$third],0);
  ck(is_array($move)&&$move['reassigned']&&$move['audit_recorded'],'private multi-room reassignment succeeds');
  ck($snapshot()[1]===$before[1]&&count_rows('fixture_abk_physical_unit_nights',"group_token='$token' AND physical_id='$next'")===3,'stock unchanged and all incoming nights recorded');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='$token' AND physical_id='$third'")===0,'outgoing room released');
  ck(is_wp_error(abk_occupancy_calendar_group_details($cal,$ref)),'old calendar selection rejected after reassignment');
  $audit=$wpdb->get_row("SELECT * FROM fixture_abk_physical_reassignment_events WHERE group_token='$token'",ARRAY_A);
  ck((int)$audit['actor_id']===101&&(int)$audit['order_id']===501&&json_decode($audit['before_ids'],true)===[$two,$third]&&json_decode($audit['after_ids'],true)===[$two,$next],'audit captures original actor order and exact room sets');
  $sharedBefore=$snapshot();
  ck(err($physical::assign($a,3,61,71,$two,$one),'physical_claim_overlap_or_write_failed')&&$snapshot()===$sharedBefore,'shared move cannot overlap private assignment');
  $move=$physical::assign($a,3,61,71,$third,$one);
  ck(is_array($move)&&$move['revision']===4&&$move['audit_recorded'],'shared reassignment advances group revision');
  ck(err($physical::assign($a,3,61,71,$one,$third),'sharing_allocation_revision_conflict'),'stale shared revision rejected');
  ck(is_array($physical::assign($a,4,61,71,$one,$third)),'restore original shared cabin through audited reassignment');
  ck(count_rows('fixture_abk_physical_reassignment_events')===3,'only successful moves recorded in history');
  $seq=ABK_Physical_Reassignment::sequence($token);
  ck($seq>0,'private sequence advances after committed audit');
  ck(err(abk_private_physical_assign($token,501,61,71,[$two,$third],[$two,$next]),'physical_reassignment_sequence_conflict'),'missing sequence denied');
  $moveBack=abk_private_physical_assign($token,501,61,71,[$two,$third],[$two,$next],$seq);
  ck(is_array($moveBack)&&$moveBack['assignment_sequence']>$seq,'return to original room set increments sequence');
  ck(err(abk_private_physical_assign($token,501,61,71,[$two,$next],[$two,$third],0),'physical_reassignment_sequence_conflict'),'old preview cannot replay after room-set ABA');
  $history=ABK_Physical_Reassignment::history($token,['property_id'=>61,'unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-18'],501);
  ck(count($history['events'])===2&&$history['sequence']===$moveBack['assignment_sequence'],'history reads both successful private moves');
  ck(is_wp_error(ABK_Physical_Reassignment::history($token,['property_id'=>61,'unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-18'],502)),'wrong original order history denied');
  $fresh=abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18');
  $detail=abk_occupancy_calendar_group_details($fresh,$ref);
  ck(is_array($detail)&&$detail['private']['booking']['assignment_sequence']===$history['sequence']&&count($detail['private']['history']['events'])===2,'calendar detail includes committed sequence and history');
  function add_action(...$a){}
  function add_filter(...$a){}
  require_once $p.'147-native-abilities.php';
  $ci=['property_id'=>61,'unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-18'];
  $read=abk_native_read_execute('occupancy-read',$ci);$expected=$fresh;unset($expected['details']);
  ck($read===$expected&&!isset($read['details']),'catalog occupancy callback shares native calendar and removes token index');
  ck(abk_native_read_execute('physical-units-read',['property_id'=>61,'unit_id'=>71])===abk_physical_unit_catalog_read(61,71),'catalog physical units callback shares native reader');
  ck(abk_native_read_execute('reservations-read',$ci)===abk_native_occupancy_read(61,71,$ci['checkin'],$ci['checkout']),'catalog reservations callback shares native reader');
  $GLOBALS['denied_caps']=[61];ck(is_wp_error(abk_native_read_execute('occupancy-read',$ci)),'catalog reader enforces property permission');$GLOBALS['denied_caps']=[];
  $cand=abk_reassignment_candidates($fresh,$ref);
  ck(abk_native_read_execute('reassignment-preview',$ci+['group_reference'=>$ref])===$cand,'catalog reassignment preview shares native scoped candidate reader');

  ck(is_array($cand)&&$cand['current']===[$two,$third]&&$cand['revision']===$history['sequence']&&!$cand['write_authorized'],'private candidate context uses complete current rooms and sequence');
  $status=array_column($cand['rows'],'status','id');
  ck($status[$one]==='conflicting_claim'&&$status[$out]==='out_of_service'&&$status[$next]==='candidate'&&$status[$two]==='current','candidate discovery distinguishes conflict service and current rooms');
  $plan=abk_reassignment_preview($cand,[$two,$next],$cand['revision']);
  ck(is_array($plan)&&$plan['numbers']===['102','105']&&!$plan['write_authorized'],'valid multi-room plan is read-only');
  ck(err(abk_reassignment_preview($cand,[$two,$one],$cand['revision']),'reassignment_preview_selection_conflict'),'occupied shared room cannot enter private plan');
  ck(err(abk_reassignment_preview($cand,[$two,$next],0),'reassignment_preview_selection_invalid'),'stale plan revision denied');
  ck(err(abk_reassignment_preview($cand,[$next],$cand['revision']),'reassignment_preview_selection_invalid'),'room quantity preserved');
  $shared=abk_reassignment_candidates($fresh,substr(hash('sha256',$a),0,12));
  ck(is_array($shared)&&$shared['current']===[$one]&&$shared['kind']==='shared'&&$shared['revision']===5,'shared candidate context uses actual recorded physical ID and revision');
  $memberProjection=abk_member_allocation_read($fresh,substr(hash('sha256',$a),0,12),[]);
  ck(is_array($memberProjection)&&$memberProjection['physical_id']===$one&&$memberProjection['number']==='101'&&$memberProjection['unresolved_places']===1&&!$memberProjection['members'],'actual native group and physical claim preserve unresolved source count');
  ck(is_wp_error(abk_member_allocation_read($fresh,$ref,[])),'private booking does not infer individual roster from room claims');
  ck(is_wp_error(abk_member_allocation_read($fresh,substr(hash('sha256',$a),0,12),[999=>[]])),'foreign request rejected from original group projection');

  ck(array_column($shared['rows'],'status','id')[$two]==='conflicting_claim','shared candidate excludes private numbered room');
  ck(count_rows('fixture_abk_physical_reassignment_events')===4,'candidate preview creates no audit or mutation');
  // A conflicting claim outside the visible calendar window still blocks the entire stay.
  ck($wpdb->insert('fixture_abk_physical_unit_nights',['property_id'=>61,'physical_id'=>$next,'slot_date'=>'2027-08-17','group_token'=>'fixture_conflict_review','unit_id'=>71])===1,'unresolved claim outside first visible night fixture');
  $small=abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-16');
  $cand2=abk_reassignment_candidates($small,$ref);
  ck(array_column($cand2['rows'],'status','id')[$next]==='conflicting_claim','full stay conflict blocks candidate even outside visible window');
  ck($wpdb->query("DELETE FROM fixture_abk_physical_unit_nights WHERE group_token='fixture_conflict_review'")===1,'restore unresolved claim fixture');
  $base=['page'=>'abk-sharing-simulator','abk_rate'=>81,'abk_start'=>'2027-08-15','abk_end'=>'2027-08-18','abk_calendar_page'=>1,'abk_calendar_all'=>'0','abk_calendar_period'=>0,'abk_calendar_group'=>$ref];
  $digest=abk_reassignment_proposal_digest($cand,$plan,$base);
  $beforeApply=$snapshot();
  ck(err(abk_reassignment_apply($fresh,$ref,[$two,$next],$cand['revision'],str_repeat('0',64),$base),'reassignment_apply_proposal_changed')&&$snapshot()===$beforeApply,'altered proposal rejected without mutation');
  $badBase=$base;$badBase['abk_rate']=82;
  ck(err(abk_reassignment_apply($fresh,$ref,[$two,$next],$cand['revision'],$digest,$badBase),'reassignment_apply_proposal_changed'),'proposal bound to original page scope');
  $moved=abk_reassignment_apply($fresh,$ref,[$two,$next],$cand['revision'],$digest,$base);
  ck(is_array($moved)&&$moved['committed']&&$moved['numbers']===['102','105'],'private preview-bound apply commits');
  ck($snapshot()[1]===$beforeApply[1],'private apply preserves stock');
  ck(is_wp_error(abk_reassignment_apply($fresh,$ref,[$two,$next],$cand['revision'],$digest,$base)),'committed proposal cannot replay');
  $readback=abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18');
  ck($readback['rows'][4]['cells']['2027-08-15']['state']==='recorded_private_hold','private apply visible on fresh calendar');
  $sr=substr(hash('sha256',$a),0,12);$sb=$base;$sb['abk_calendar_group']=$sr;
  $sc=abk_reassignment_candidates($readback,$sr);$sp=abk_reassignment_preview($sc,[$third],$sc['revision']);
  $sm=abk_reassignment_apply($readback,$sr,[$third],$sc['revision'],abk_reassignment_proposal_digest($sc,$sp,$sb),$sb);
  ck(is_array($sm)&&$sm['committed'],'shared preview-bound apply commits');
  $readback=abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18');
  $sc=abk_reassignment_candidates($readback,$sr);$sp=abk_reassignment_preview($sc,[$one],$sc['revision']);
  ck(is_array(abk_reassignment_apply($readback,$sr,[$one],$sc['revision'],abk_reassignment_proposal_digest($sc,$sp,$sb),$sb)),'shared apply restores original room using fresh proposal');





  ck(is_array(abk_inventory_transition_stay('unit:71','2027-08-15','2027-08-18',$token,'released'))&&count_rows('fixture_abk_physical_unit_nights',"group_token='$token'")===0,'native private release clears numbered claims');
  ck(is_array($hold($token2,1))&&is_array(abk_bind_group($token2,502)),'private confirmation fixture');
  ck(is_array(abk_inventory_transition_stay('unit:71','2027-08-15','2027-08-18',$token2,'confirmed')),'native stock confirmed');
  ck(is_array(abk_private_physical_assign($token2,502,61,71,[$two]))&&count_rows('fixture_abk_physical_unit_nights',"group_token='$token2'")===3,'confirmed stock can be assigned without payment mutation');
  $cal2=abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18');
  ck($cal2['rows'][1]['cells']['2027-08-15']['state']==='recorded_private_confirmed','native confirmed private stock visible');
  $d2=abk_occupancy_calendar_group_details($cal2,substr(hash('sha256',$token2),0,12));
  ck($d2['private']['booking']['order']['paid']===false&&$d2['private']['booking']['native_state']==='confirmed','calendar retains payment and stock distinction');
  ck(is_wp_error(abk_occupancy_calendar_group_details($cal2,$ref)),'released private group no longer linked');
  $stock=$wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A);
  $mv=abk_private_physical_assign($token2,502,61,71,[$next],[$two],0);
  ck(is_array($mv)&&$mv['native_state']==='confirmed'&&$mv['assignment_sequence']>0,'confirmed private stock reassignment succeeds');
  ck($wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A)===$stock,'confirmed reassignment leaves sold and held stock unchanged');
  ck(is_array(abk_private_physical_assign($token2,502,61,71,[$two],[$next],$mv['assignment_sequence'])),'confirmed reservation can return to original cabin');


  ck(is_array($hold($token3,1))&&is_array(abk_bind_group($token3,503))&&is_array(abk_private_physical_assign($token3,503,61,71,[$third])),'private expiry fixture assigned');
  $past=gmdate('Y-m-d H:i:s',time()-60);
  $wpdb->update('fixture_abk_inventory_groups',['expires_at'=>$past],['group_token'=>$token3]);
  $wpdb->query($wpdb->prepare('UPDATE fixture_abk_inventory_holds SET expires_at=%s WHERE hold_token LIKE %s',$past,$token3.'_%'));
  ck(is_array(abk_inventory_expire_stay('unit:71','2027-08-15','2027-08-18',$token3))&&count_rows('fixture_abk_physical_unit_nights',"group_token='$token3'")===0,'private expiry clears physical claims');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='$a' OR group_token='$token2'")===6,'shared and confirmed claims retained');
  ck($wpdb->insert('fixture_race_barrier',['race_name'=>'reassign-sequence','actor'=>(string)ABK_Physical_Reassignment::sequence($token2)])===1,'race expected sequence recorded');

  exit;
 }
 if($cmd==='physical'){
  ck($physical::install()===true,'physical claim schema installed explicitly');
  ck($wpdb->query('CREATE TABLE fixture_jet_rel_default (rel_id BIGINT,parent_object_id BIGINT,child_object_id BIGINT) ENGINE=InnoDB')!==false,'catalog relation fixture');
  ck($wpdb->insert('fixture_jet_rel_default',['rel_id'=>223,'parent_object_id'=>61,'child_object_id'=>71])===1,'native property-unit relation');
  ck(is_array($c::reconcile($b,3,[['request_id'=>13,'adults'=>1]],0)),'second shared group');
  $held=(int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots');
  ck(err($physical::assign($a,2,61,71,$out),'physical_claim_unit_not_in_service'),'out of service room rejected');
  ck(err($physical::assign($a,1,61,71,$one),'sharing_allocation_revision_conflict'),'stale revision rejected');
  $v=$physical::assign($a,2,61,71,$one);
  ck(is_array($v)&&$v['revision']===3&&$v['nights']===3,'one physical room assigned across entire stay');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='fixture_group_A'")===3,'three exact nightly claims');
  $scope=['property_id'=>61,'unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-18'];
  ck($physical::read($a,$scope)===['state'=>'recorded_assignment','number'=>'101'],'read exact recorded cabin number');
  $wrong=$scope;$wrong['checkout']='2027-08-19';ck(is_wp_error($physical::read($a,$wrong)),'incomplete date span is not a recorded assignment');
  $GLOBALS['fixture_catalog'][0]['units'][0]['state']='out_of_service';
  ck($physical::read($a,$scope)['state']==='assignment_service_review','service change flagged on existing claim');
  $GLOBALS['fixture_catalog'][0]['units'][0]['state']='in_service';

  ck(err($physical::assign($b,1,61,71,$one),'physical_claim_overlap_or_write_failed'),'same physical room cannot be assigned twice');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='fixture_group_B'")===0,'overlap leaves destination unchanged');
  ck(err($physical::assign($a,3,61,71,$two),'physical_claim_already_assigned_or_unreadable'),'second assignment for same group rejected');
  $wpdb->fail_allocation_update_at=1;
  ck(err($physical::assign($b,1,61,71,$two),'physical_claim_revision_write_failed'),'injected revision failure');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='fixture_group_B'")===0,'failed revision rolls back all claims');
  $wpdb->fail_allocation_update_at=0;
  ck(is_array($physical::assign($b,1,61,71,$two)),'second group assigned separate cabin');
  require_once $p.'126-sharing-groups-admin.php';
  $cal=abk_occupancy_calendar_read(61,71,'2027-08-14','2027-08-19');
  ck(is_array($cal)&&count($cal['rows'])===4&&count($cal['days'])===5,'actual calendar reads physical rows and exact dates');
  ck($cal['rows'][0]['cells']['2027-08-15']['state']==='recorded_shared_hold'&&$cal['rows'][1]['cells']['2027-08-17']['state']==='recorded_shared_hold','actual calendar shows assigned cabins');
  $ref=substr(hash('sha256',$a),0,12);
  $detail=abk_occupancy_calendar_group_details($cal,$ref);
  ck(is_array($detail)&&$detail['group']['members']===[11=>1]&&$detail['group']['physical_assignment']['number']==='101','actual group drilldown validates full stay and member count');
  ck(is_wp_error(abk_occupancy_calendar_group_details($cal,'ffffffffffff')),'unknown group reference cannot be opened');

  ck($cal['rows'][0]['cells']['2027-08-18']['state']==='no_recorded_claim'&&!$cal['availability_verified'],'checkout excluded and unclaimed not available');
  ck($cal['rows'][2]['cells']['2027-08-15']['state']==='out_of_service','service state visible');
  ck($cal['unassigned_shared_unit_nights']===0,'no unnumbered shared holds in initial window');
  $all=abk_occupancy_calendar_read(61,0,'2027-08-15','2027-08-18');
  ck(count($all['rows'])===4&&$all['unassigned_shared_unit_nights']===null,'all types view does not infer property-wide unnumbered total');
  $GLOBALS['fixture_catalog'][0]['units'][0]['state']='out_of_service';
  ck(abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18')['rows'][0]['cells']['2027-08-15']['state']==='review_required','assigned out-of-service cabin flagged');
  $GLOBALS['fixture_catalog'][0]['units'][0]['state']='in_service';
  ck(is_wp_error(abk_occupancy_calendar_read(61,71,'2027-08-01','2027-09-02')),'oversized calendar window rejected');

  ck((int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots')===$held,'number assignment does not add inventory');
  ck(is_array($c::transfer($a,$b,11,3,2,true)),'empty-source transfer with assigned physical units');
  ck(count_rows('fixture_abk_physical_unit_nights',"group_token='fixture_group_A'")===0&&count_rows('fixture_abk_physical_unit_nights',"group_token='fixture_group_B'")===3,'transfer releases only source cabin');
  ck(abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18')['rows'][0]['cells']['2027-08-15']['state']==='no_recorded_claim','released cabin no longer shows shared claim');
  ck(is_wp_error(abk_occupancy_calendar_group_details($cal,$ref)),'stale calendar detail rejected after source release');


  ck(is_array($c::close($b,3,'released'))&&count_rows('fixture_abk_physical_unit_nights')===0,'close removes remaining physical claims');
  ck(is_array($c::reconcile($r,3,[['request_id'=>21,'adults'=>1]],0)),'race source prepared');
  ck(is_array(abk_inventory_hold_stay('unit:71','2027-08-15','2027-08-18',1,'fixture_physical_target')),'race target native hold');
  ck(is_array($c::reconcile('fixture_physical_target',3,[['request_id'=>22,'adults'=>1]],0)),'race target allocation');
  ck(abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18')['unassigned_shared_unit_nights']===6,'two unnumbered shared holds counted across three nights');
  ck(is_wp_error(abk_native_occupancy_read(61,71,'2027-08-15','2027-08-18')),'missing binding schema not interpreted as private inventory');
  ck(abk_woo_booking_binding_install()===true,'native private binding schema for occupancy list');
  ck(is_array(abk_inventory_hold_stay('unit:71','2027-08-15','2027-08-18',1,'abk_bind_fixture_calendar')),'private native hold fixture');
  ck(is_array(abk_bind_group('abk_bind_fixture_calendar',501)),'private order binding fixture');
  $read=static fn()=>abk_native_occupancy_read(61,71,'2027-08-15','2027-08-18');
  $find=static function($rows,$token){$ref=substr(hash('sha256',$token),0,12);foreach($rows['rows'] as $row)if($row['reference']===$ref)return $row;throw new RuntimeException('native group not found');};
  $list=$read();
  $private=$find($list,'abk_bind_fixture_calendar');
  ck($private['kind']==='private_order_bound'&&$private['native_state']==='held'&&$private['order']['id']===501&&!$private['physical_assignment_verified'],'actual private hold and permitted original order shown without physical number');
  ck($find($list,$r)['kind']==='shared'&&$find($list,$r)['native_state']==='held','actual shared hold shown in same list');
  ck($find($list,$a)['native_state']==='released','historical released shared group not active');
  ck(is_array(abk_inventory_transition_stay('unit:71','2027-08-15','2027-08-18','abk_bind_fixture_calendar','confirmed')),'native confirmation fixture');
  $private=$find($read(),'abk_bind_fixture_calendar');
  ck($private['native_state']==='confirmed'&&!$private['order']['paid'],'confirmed native inventory distinct from unpaid Woo status');
  ck(abk_occupancy_calendar_read(61,71,'2027-08-15','2027-08-18')['rows'][0]['cells']['2027-08-15']['state']==='no_recorded_claim','private booking never invents a numbered cabin');
  ck(is_array(abk_inventory_hold_stay('unit:71','2027-08-15','2027-08-18',1,'fixture_unclassified')),'unclassified native hold fixture');
  ck($find($read(),'fixture_unclassified')['kind']==='unclassified','no order binding is not evidence of private booking');
  ck($wpdb->insert('fixture_jet_rel_default',['rel_id'=>223,'parent_object_id'=>62,'child_object_id'=>71])===1,'ambiguous property fixture');
  ck(err($read(),'native_occupancy_property_ambiguous'),'ambiguous property scope refused');
  ck($wpdb->query("DELETE FROM fixture_jet_rel_default WHERE parent_object_id=62")===1,'restore scoped fixture');


 }elseif($cmd==='physical-race'){
  $actor=$argv[2];
  ck($wpdb->insert('fixture_race_barrier',['race_name'=>$cmd,'actor'=>$actor])===1,'physical race barrier');
  $deadline=microtime(true)+15;
  while((int)$wpdb->get_var("SELECT COUNT(*) FROM fixture_race_barrier WHERE race_name='physical-race'")!==2){if(microtime(true)>$deadline)throw new RuntimeException('barrier timeout');usleep(20000);}
  $v=$physical::assign($actor==='a'?$r:'fixture_physical_target',1,61,71,$third);
  echo is_wp_error($v)?'PHYSICAL_RESULT '.$v->get_error_code().PHP_EOL:'PHYSICAL_RESULT success'.PHP_EOL;
 }else{
  ck(count_rows('fixture_abk_physical_unit_nights')===3,'concurrent room claims leave exactly three nights');
  ck((int)$wpdb->get_var('SELECT COUNT(DISTINCT group_token) FROM fixture_abk_physical_unit_nights')===1,'only one group owns competing cabin');
 }
 exit;
}
if($cmd==='empty-transfer'){
 $a='fixture_group_A';$b='fixture_group_B';
 ck(is_array($c::reconcile($b,3,[['request_id'=>13,'adults'=>3]],0)),'full target fixture');
 $snapshot=static fn()=>[$wpdb->get_results('SELECT * FROM fixture_abk_shared_allocations ORDER BY group_token',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_shared_member_nights ORDER BY request_id,slot_date',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_inventory_holds ORDER BY id',ARRAY_A)];
 $before=$snapshot();
 ck(err($c::transfer($a,$b,11,2,1,true),'sharing_allocation_capacity_exceeded')&&$snapshot()===$before,'full destination denies last request without releasing source');
 ck(is_array($c::reconcile($b,3,[['request_id'=>13,'adults'=>2]],1)),'target capacity made available in fixture');
 $before=$snapshot();
 ck(err($c::transfer($a,$b,11,2,2),'sharing_transfer_last_request_requires_close')&&$snapshot()===$before,'default last request mode remains blocked');
 $wpdb->fail_hold_update_at=2;
 ck(err($c::transfer($a,$b,11,2,2,true),'sharing_transfer_native_release_failed')&&$snapshot()===$before,'second-night release failure rolls back ownership and stock');
 $wpdb->fail_hold_update_at=0;
 $wpdb->fail_allocation_update_at=2;
 ck(err($c::transfer($a,$b,11,2,2,true),'sharing_transfer_revision_write_failed')&&$snapshot()===$before,'second revision failure rolls back native release too');
 $wpdb->fail_allocation_update_at=0;
 $r=$c::transfer($a,$b,11,2,2,true);
 ck(is_array($r)&&$r['source_released']&&$r['released_units']===1&&$r['source_occupied']===0&&$r['target_occupied']===3,'last request moved and source released atomically');
 ck(count_rows('fixture_abk_shared_member_nights',"group_token='fixture_group_A'")===0&&count_rows('fixture_abk_shared_member_nights',"group_token='fixture_group_B' AND request_id=11")===3,'source empty and destination owns all nights');
 ck((int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots')===9&&count_rows('fixture_abk_inventory_holds',"hold_token LIKE 'fixture_group_A_%' AND state='released'")===3,'only one physical unit released for all three nights');
 ck((int)$wpdb->get_var('SELECT SUM(sold) FROM fixture_abk_inventory_slots')===0,'sold counters unchanged');
 $after=$snapshot();
 ck($c::close($a,2,'released')['idempotent']&&$snapshot()===$after,'native close retry does not decrement after transfer');
 ck(is_wp_error($c::transfer($a,$b,11,2,2,true))&&$snapshot()===$after,'old transfer retry does not release twice');
 // Independent active source and target for mixed close/transfer race.
 $source='fixture_race_A';$target='fixture_mixed_target';
 ck(is_array($c::reconcile($source,3,[['request_id'=>21,'adults'=>1]],0)),'mixed race source prepared');
 ck(is_array(abk_inventory_hold_stay('unit:71','2027-08-15','2027-08-18',1,$target)),'mixed race target hold');
 ck(is_array($c::reconcile($target,3,[['request_id'=>22,'adults'=>1]],0)),'mixed race target membership');
 exit;
}
if($cmd==='mixed-race'){
 $actor=$argv[2];
 ck($wpdb->insert('fixture_race_barrier',['race_name'=>$cmd,'actor'=>$actor])===1,'mixed race barrier');
 $deadline=microtime(true)+15;
 while((int)$wpdb->get_var("SELECT COUNT(*) FROM fixture_race_barrier WHERE race_name='mixed-race'")!==2){if(microtime(true)>$deadline)throw new RuntimeException('barrier timeout');usleep(20000);}
 $r=$actor==='transfer'?$c::transfer('fixture_race_A','fixture_mixed_target',21,1,1,true):$c::close('fixture_race_A',1,'released');
 echo is_wp_error($r)?'MIXED_RESULT '.$r->get_error_code().PHP_EOL:'MIXED_RESULT '.(($r['idempotent']??false)?'idempotent':'success').PHP_EOL;
 exit;
}
if($cmd==='verify-mixed-race'){
 ck((int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='fixture_race_A'")===2,'mixed race source closes exactly once');
 ck(count_rows('fixture_abk_shared_member_nights',"group_token='fixture_race_A'")===0,'no source claims survive');
 ck((int)$wpdb->get_var('SELECT SUM(held) FROM fixture_abk_inventory_slots')===9,'mixed race releases exactly one held unit');
 $n=count_rows('fixture_abk_shared_member_nights',"group_token='fixture_mixed_target' AND request_id=21");
 ck(in_array($n,[0,3],true)&&count_rows('fixture_abk_shared_member_nights','request_id=22')===3,'all-or-none transferred claims, destination original member intact');
 ck((int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='fixture_mixed_target'")===($n===3?2:1),'destination revision matches committed outcome');
 exit;
}
if($cmd==='transfer'){
 $a='fixture_group_A';$b='fixture_group_B';
 $party=static fn($ids)=>array_map(static fn($id)=>['request_id'=>$id,'adults'=>1],$ids);
 ck(is_array($c::reconcile($a,3,$party([11,12]),2)),'source group prepared');
 ck(is_array($c::reconcile($b,3,$party([13,14]),0)),'target group prepared');
 $snapshot=static fn()=>[$wpdb->get_results('SELECT * FROM fixture_abk_shared_allocations ORDER BY group_token',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_shared_member_nights ORDER BY request_id,slot_date',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_inventory_slots ORDER BY id',ARRAY_A),$wpdb->get_results('SELECT * FROM fixture_abk_inventory_holds ORDER BY id',ARRAY_A)];
 $before=$snapshot();
 ck(err($c::transfer($a,$b,12,2,1),'sharing_allocation_revision_conflict'),'stale source revision denied');
 ck(err($c::transfer($a,$b,12,3,2),'sharing_allocation_revision_conflict'),'stale target revision denied');
 ck(err($c::transfer($a,$b,99,3,1),'sharing_transfer_membership_conflict'),'unknown source request denied');
 ck($snapshot()===$before,'rejected transfers preserve state');
 $wpdb->fail_allocation_update_at=2;
 ck(err($c::transfer($a,$b,12,3,1),'sharing_transfer_revision_write_failed'),'injected second revision update fails');
 ck($snapshot()===$before,'rollback restores both revisions and all nightly ownership');
 $wpdb->fail_allocation_update_at=0;
 $r=$c::transfer($a,$b,12,3,1);
 ck(is_array($r)&&$r['source_revision']===4&&$r['target_revision']===2&&$r['source_occupied']===1&&$r['target_occupied']===3,'atomic transfer updates both groups');
 ck(count_rows('fixture_abk_shared_member_nights',"request_id=12 AND group_token='fixture_group_B'")===3,'all three nights moved exactly once');
 ck($snapshot()[2]===$before[2]&&$snapshot()[3]===$before[3],'inventory and native holds unchanged');
 ck(err($c::transfer($a,$b,11,4,2),'sharing_transfer_last_request_requires_close'),'last request requires coordinated close');
 ck(err($c::transfer($a,$b,12,3,1),'sharing_allocation_revision_conflict'),'replay with old revisions denied');
 $prior=$snapshot();
 $row=$wpdb->get_row("SELECT * FROM fixture_abk_shared_member_nights WHERE request_id=13 AND slot_date='2027-08-16'",ARRAY_A);
 ck($wpdb->query("DELETE FROM fixture_abk_shared_member_nights WHERE request_id=13 AND slot_date='2027-08-16'")===1,'incomplete target membership fixture');
 ck(err($c::transfer($b,$a,12,2,4),'sharing_transfer_membership_invalid'),'incomplete nightly claims deny transfer');
 ck($wpdb->insert('fixture_abk_shared_member_nights',$row)===1&&$snapshot()===$prior,'restore incomplete fixture');
 exit;
}
if($cmd==='transfer-race'){
 $actor=$argv[2];
 ck($wpdb->insert('fixture_race_barrier',['race_name'=>$cmd,'actor'=>$actor])===1,'transfer race barrier');
 $deadline=microtime(true)+15;
 while((int)$wpdb->get_var("SELECT COUNT(*) FROM fixture_race_barrier WHERE race_name='transfer-race'")!==2){if(microtime(true)>$deadline)throw new RuntimeException('barrier timeout');usleep(20000);}
 $r=$c::transfer('fixture_group_B','fixture_group_A',$actor==='a'?12:13,2,4);
 echo is_wp_error($r)?'RACE_RESULT '.$r->get_error_code().PHP_EOL:'RACE_RESULT success'.PHP_EOL;
 exit;
}
if($cmd==='verify-transfer-race'){
 ck((int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='fixture_group_A'")===5,'concurrent transfers advance destination once');
 ck((int)$wpdb->get_var("SELECT revision FROM fixture_abk_shared_allocations WHERE group_token='fixture_group_B'")===3,'concurrent transfers advance source once');
 ck(count_rows('fixture_abk_shared_member_nights',"group_token='fixture_group_A' AND request_id IN (12,13)")===3,'only one competing request moved');
 ck(count_rows('fixture_abk_shared_member_nights',"request_id IN (11,12,13,14)")===12,'all requests retain exactly three nights');
 exit;
}
if($cmd==='groups'){
 require $p.'126-sharing-groups-admin.php';
 $scope=['unit_id'=>71,'property_id'=>61,'rate_id'=>81,'capacity'=>3,'checkin'=>'2027-08-15','checkout'=>'2027-08-18'];
 $result=abk_sharing_groups_read($scope);
 ck(is_array($result)&&count($result['groups'])>=1,'actual SQL native group list');
 $ref=substr(hash('sha256','fixture_group_A'),0,12);
 $find=static function($r)use($ref){foreach($r['groups'] as $g)if($g['reference']===$ref)return $g;throw new RuntimeException('group missing');};
 $g=$find($result);
 ck($g['state']==='recorded_active_hold'&&$g['occupied_places']===1&&$g['remaining_places']===2,'actual group membership counts distinct requests across nights');
 ck($g['members']===[11=>1]&&!$g['confirmed_booking'],'actual group source reference and nonconfirmation');
 $empty=$scope;$empty['unit_id']=999;
 ck(abk_sharing_groups_read($empty)['groups']===[],'unrelated unit does not leak groups');
 ck(abk_sharing_groups_read($scope,2)['groups']===[],'bounded SQL pagination');
 $row=$wpdb->get_row("SELECT * FROM fixture_abk_shared_member_nights WHERE group_token='fixture_group_A' AND slot_date='2027-08-16'",ARRAY_A);
 ck($wpdb->query("DELETE FROM fixture_abk_shared_member_nights WHERE group_token='fixture_group_A' AND slot_date='2027-08-16'")===1,'isolated incomplete membership fixture');
 $g=$find(abk_sharing_groups_read($scope));
 ck($g['state']==='review_required'&&$g['remaining_places']===null,'actual incomplete SQL records suppress vacancies');
 ck($wpdb->insert('fixture_abk_shared_member_nights',$row)===1,'restore isolated membership');
 ck(is_array($c::close('fixture_group_A',2,'released')),'actual native close before group read');
 $g=$find(abk_sharing_groups_read($scope));
 ck($g['state']==='terminal_record'&&$g['occupied_places']===null,'actual terminal group history not available occupancy');
 exit;
}
if($cmd==='close'){
 $a='fixture_group_A';
 $held=fn()=>(int)$wpdb->get_var("SELECT SUM(held) FROM fixture_abk_inventory_slots");
 $sold=fn()=>(int)$wpdb->get_var("SELECT SUM(sold) FROM fixture_abk_inventory_slots");
 $state=fn($token,$status)=>count_rows('fixture_abk_inventory_holds',$wpdb->prepare("hold_token LIKE %s AND state=%s",$token.'_%',$status));
 $members=fn($token)=>count_rows('fixture_abk_shared_member_nights',$wpdb->prepare('group_token=%s',$token));
 $oldHeld=$held();$oldSold=$sold();$oldMembers=$members($a);
 ck(err($c::close($a,3,'expired'),'sharing_close_not_expired'),'premature expiry rejected');
 ck(err($c::close($a,2,'released'),'sharing_allocation_revision_conflict'),'stale close revision rejected');
 $wpdb->fail_hold_update_at=2;
 ck(err($c::close($a,3,'released'),'sharing_close_native_write_failed'),'injected second-night failure');
 ck($held()===$oldHeld&&$state($a,'held')===3&&$members($a)===$oldMembers,'real transaction rolls back stock and membership after failure');
 $wpdb->fail_hold_update_at=0;
 $r=$c::close($a,3,'released');
 ck(is_array($r)&&$r['revision']===4&&$r['native_hold_changed']&&$held()===$oldHeld-3&&$members($a)===0&&$state($a,'released')===3,'atomic full-group release across all nights');
 $r=$c::close($a,3,'released');
 ck(is_array($r)&&$r['idempotent']&&$held()===$oldHeld-3,'release retry does not decrement twice');
 ck($sold()===$oldSold,'sold counters unchanged');
 $b='fixture_group_B';$r=$c::reconcile($b,3,[['request_id'=>11,'adults'=>1]],0);
 ck(is_array($r),'released request can join another valid hold');
 $past=gmdate('Y-m-d H:i:s',time()-60);
 ck($wpdb->update('fixture_abk_inventory_groups',['expires_at'=>$past],['group_token'=>$b])===1,'fixture group expiry set');
 ck($wpdb->query($wpdb->prepare("UPDATE fixture_abk_inventory_holds SET expires_at=%s WHERE hold_token LIKE %s",$past,$b.'_%'))===3,'fixture nightly expiry set');
 $before=$held();$r=abk_inventory_expire_stay('unit:71','2027-08-15','2027-08-18',$b);
 ck(is_array($r)&&$r['native_hold_changed']&&$held()===$before-3&&$members($b)===0&&$state($b,'expired')===3,'atomic expiry removes active member claims and releases unit');
 ck($c::close($b,1,'expired')['idempotent']&&$held()===$before-3,'expiry retry safe');
 $winner=(string)$wpdb->get_var("SELECT group_token FROM fixture_abk_shared_allocations WHERE group_token IN ('fixture_race_A','fixture_race_B')");
 $g=$wpdb->get_row($wpdb->prepare('SELECT * FROM fixture_abk_inventory_groups WHERE group_token=%s',$winner),ARRAY_A);
 $before=$held();
 ck(err(abk_inventory_transition_stay($g['resource_key'],$g['checkin'],$g['checkout'],$winner,'released'),'inventory_shared_group_requires_own_lifecycle'),'native private release refuses shared group');
 ck(err(abk_inventory_transition_stay($g['resource_key'],$g['checkin'],$g['checkout'],$winner,'confirmed'),'inventory_shared_group_requires_own_lifecycle'),'native private confirmation refuses shared group');
 ck(err(abk_inventory_transition($winner.'_20270815','confirmed'),'inventory_group_night_requires_stay_transition'),'individual group night cannot be confirmed directly');
 // Emulate a historical terminal state created by an older release of the code.
 foreach(['2027-08-15','2027-08-16','2027-08-17'] as $day){
  $wpdb->query($wpdb->prepare('UPDATE fixture_abk_inventory_slots SET held=held-1 WHERE resource_key=%s AND slot_date=%s',$g['resource_key'],$day));
  $wpdb->update('fixture_abk_inventory_holds',['state'=>'released'],['hold_token'=>$winner.'_'.str_replace('-','',$day)]);
 }
 ck($held()===$before-3,'historical terminal hold fixture');
 $r=$c::close($winner,1,'released');ck(is_array($r)&&!$r['native_hold_changed']&&$members($winner)===0&&$held()===$before-3,'terminal native release cleanup never decrements twice');
 $loser=$winner==='fixture_race_A'?'fixture_race_B':'fixture_race_A';
 $g=$wpdb->get_row($wpdb->prepare('SELECT * FROM fixture_abk_inventory_groups WHERE group_token=%s',$loser),ARRAY_A);
 ck(is_array($c::reconcile($loser,3,[['request_id'=>99,'adults'=>1]],0)),'remaining native hold accepts freed request');
 ck(err(abk_inventory_transition_stay($g['resource_key'],$g['checkin'],$g['checkout'],$loser,'confirmed'),'inventory_shared_group_requires_own_lifecycle'),'shared group cannot enter private confirmation path');
 // Emulate historic confirmed native rows solely to exercise close protection.
 foreach(['2027-08-15','2027-08-16','2027-08-17'] as $day){
  $wpdb->query($wpdb->prepare('UPDATE fixture_abk_inventory_slots SET held=held-1,sold=sold+1 WHERE resource_key=%s AND slot_date=%s',$g['resource_key'],$day));
  $wpdb->update('fixture_abk_inventory_holds',['state'=>'confirmed'],['hold_token'=>$loser.'_'.str_replace('-','',$day)]);
 }
 ck($state($loser,'confirmed')===3,'historical confirmed stock fixture');
 $before=$held();$beforeSold=$sold();
 ck(err($c::close($loser,1,'released'),'sharing_close_native_night_invalid')&&$held()===$before&&$sold()===$beforeSold&&$members($loser)===3,'confirmed native stock never released by shared close');
 // Check original expiry worker dispatch and private binding isolation.
 $t='abk_bind_fixture_shared';$u='abk_bind_fixture_private';$v='abk_bind_fixture_sweep';
 ck(abk_woo_booking_binding_install()===true,'native order binding schema installed');
 foreach([$t,$u,$v] as $token)ck(is_array(abk_inventory_hold_stay('unit:71','2027-08-15','2027-08-18',1,$token)),'native hold for integration fixture');
 ck(is_array($c::reconcile($t,2,[['request_id'=>201,'adults'=>1]],0)),'shared membership created for binding fixture');
 ck(err(abk_bind_group($t,1),'booking_shared_group_requires_member_binding'),'private Woo binding refuses shared group');
 ck(is_array(abk_bind_group($u,1)),'original private binding fixture still works');
 ck(err($c::reconcile($u,2,[['request_id'=>202,'adults'=>1]],0),'sharing_allocation_private_binding_conflict'),'already private-bound group cannot be converted to shared');
 ck(is_array(abk_inventory_transition_stay('unit:71','2027-08-15','2027-08-18',$u,'released')),'ordinary private release still works');
 ck(is_array($c::reconcile($v,2,[['request_id'=>203,'adults'=>1]],0)),'shared expiry worker fixture');
 $wpdb->update('fixture_abk_inventory_groups',['expires_at'=>$past],['group_token'=>$v]);
 $wpdb->query($wpdb->prepare('UPDATE fixture_abk_inventory_holds SET expires_at=%s WHERE hold_token LIKE %s',$past,$v.'_%'));
 $r=abk_inventory_expiry_sweep(20);
 ck(is_array($r)&&$r['expired']===1&&!$r['failed']&&$members($v)===0&&$state($v,'expired')===3,'original expiry worker closes shared group and removes claims');
 exit;
}
if($cmd!=='seed')exit(2);
ck($wpdb->query('CREATE TABLE fixture_race_barrier (race_name VARCHAR(30), actor VARCHAR(60), PRIMARY KEY(race_name,actor)) ENGINE=InnoDB')!==false,'concurrency start barrier installed');
ck(abk_inventory_install()===true,'native slot and hold schema installed');
ck($wpdb->query("CREATE TABLE fixture_abk_inventory_groups (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, group_token VARCHAR(60) NOT NULL UNIQUE, resource_key VARCHAR(150) NOT NULL, checkin DATE NOT NULL, checkout DATE NOT NULL, quantity INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL) ENGINE=InnoDB")!==false,'native group schema installed');
// Compatibility of existing private installations before shared schema migration.
ck($wpdb->insert('fixture_abk_inventory_slots',['resource_key'=>'unit:73','slot_date'=>'2027-08-15','capacity'=>1])===1,'legacy private slot fixture');
ck(is_array(abk_inventory_hold_stay('unit:73','2027-08-15','2027-08-16',1,'fixture_legacy_private')),'legacy private hold without sharing schema');
ck(is_array(abk_inventory_transition_stay('unit:73','2027-08-15','2027-08-16','fixture_legacy_private','released')),'private release works with both shared tables absent');
ck(is_array(abk_inventory_hold_stay('unit:73','2027-08-15','2027-08-16',1,'fixture_partial_schema')),'partial schema private hold fixture');
ck($wpdb->query('CREATE TABLE fixture_abk_shared_allocations (group_token VARCHAR(60) PRIMARY KEY) ENGINE=InnoDB')!==false,'simulate incomplete migration');
ck(err(abk_inventory_transition_stay('unit:73','2027-08-15','2027-08-16','fixture_partial_schema','released'),'inventory_shared_schema_unavailable'),'partial schema does not classify as private');
ck((int)$wpdb->get_var("SELECT held FROM fixture_abk_inventory_slots WHERE resource_key='unit:73'")===1,'failed classification preserves hold');
ck($wpdb->query('DROP TABLE fixture_abk_shared_allocations')!==false,'remove isolated incomplete schema fixture');
ck(is_array(abk_inventory_transition_stay('unit:73','2027-08-15','2027-08-16','fixture_partial_schema','released')),'legacy release works after partial schema fixture removed');
ck($c::install()===true,'shared membership schema installed');
foreach(['unit:71','unit:72'] as $unit)foreach(['2027-08-15','2027-08-16','2027-08-17'] as $day)
 ck($wpdb->insert('fixture_abk_inventory_slots',['resource_key'=>$unit,'slot_date'=>$day,'capacity'=>4])===1,'seed isolated native slot');
foreach(['fixture_group_A'=>'unit:71','fixture_group_B'=>'unit:71','fixture_race_A'=>'unit:71','fixture_race_B'=>'unit:72'] as $token=>$unit)
 ck(is_array(abk_inventory_hold_stay($unit,'2027-08-15','2027-08-18',1,$token)),'native atomic one-unit hold '.$token);
$x=[['request_id'=>11,'adults'=>1],['request_id'=>12,'adults'=>1]];
$r=$c::reconcile('fixture_group_A',3,$x,0);
ck(is_array($r)&&$r['revision']===1&&$r['remaining_places']===1&&count_rows('fixture_abk_shared_member_nights')===6,'actual DB membership insert');
ck(err($c::reconcile('fixture_group_B',3,[['request_id'=>10,'adults'=>1],['request_id'=>11,'adults'=>1]],0),'sharing_allocation_member_conflict_or_write_failed'),'actual duplicate request-night rejected');
ck(count_rows('fixture_abk_shared_member_nights','request_id=10')===0&&count_rows('fixture_abk_shared_allocations',"group_token='fixture_group_B'")===0,'actual partial inserts rolled back');
ck(err($c::reconcile('fixture_group_A',3,$x,0),'sharing_allocation_revision_conflict'),'actual stale revision rejected');
$r=$c::reconcile('fixture_group_A',3,[$x[0]],1);
ck(is_array($r)&&count_rows('fixture_abk_shared_member_nights','request_id=12')===0,'actual withdrawal removed all member nights');
ck((int)$wpdb->get_var("SELECT SUM(held) FROM fixture_abk_inventory_slots")===12,'native unit holds unchanged');
