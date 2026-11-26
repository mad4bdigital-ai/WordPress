<?php
// Transaction repository contract with synthetic wpdb and native hold rows.
// Models rollback and uniqueness; not a real MariaDB concurrency test.
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
class WP_Error{function __construct(public string $code,...$a){}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v){return json_encode($v);}
function abk_inventory_tables(){return ['fixture_abk_inventory_slots','fixture_abk_inventory_holds'];}
class DB {
 public $prefix='fixture_';public array $groups=[],$holds=[],$slots=[],$alloc=[],$members=[];public $snapshot=null;public bool $fail=false,$fail_commit=false;
 function prepare($q,...$a){return [$q,$a];}
 function get_var($q){if(str_contains($q[0],'GROUP_CONCAT(COLUMN_NAME'))return 'request_id,slot_date';return in_array(($q[1][0]??null),['fixture_abk_booking_order_bindings','fixture_abk_individual_member_nights'],true)?null:'InnoDB';}
 function get_row($q,$mode){[$sql,$a]=$q;
  if(str_contains($sql,'abk_inventory_groups'))return $this->groups[$a[0]]??null;
  if(str_contains($sql,'abk_inventory_slots'))return $this->slots[$a[0].':'.$a[1]]??null;
  if(str_contains($sql,'abk_inventory_holds'))return $this->holds[$a[0]]??null;
  if(str_contains($sql,'abk_shared_allocations'))return $this->alloc[$a[0]]??null;
  throw new RuntimeException('unexpected read');
 }
 function query($q){
  if($q==='START TRANSACTION'){$this->snapshot=[$this->alloc,$this->members];return 0;}
  if($q==='COMMIT'){if($this->fail_commit)return false;$this->snapshot=null;return 0;}
  if($q==='ROLLBACK'){[$this->alloc,$this->members]=$this->snapshot;$this->snapshot=null;return 0;}
  if(is_array($q)&&str_contains($q[0],'DELETE FROM')){foreach($this->members as $k=>$row)if($row['group_token']===$q[1][0])unset($this->members[$k]);return 0;}
  throw new RuntimeException('unexpected query');
 }
 function insert($table,$row){
  if(str_ends_with($table,'shared_member_nights')){
   $key=$row['request_id'].':'.$row['slot_date'];if(isset($this->members[$key]))return false;
   $this->members[$key]=$row;return 1;
  }
  if($this->fail||isset($this->alloc[$row['group_token']]))return false;
  $this->alloc[$row['group_token']]=$row;return 1;
 }
 function update($table,$row,$where){$k=$where['group_token'];if($this->fail||($this->alloc[$k]['revision']??null)!==$where['revision'])return false;$this->alloc[$k]=['group_token'=>$k]+$row;return 1;}
 function seed($token,$start='2027-08-15',$end='2027-08-18'){
  $expiry=gmdate('Y-m-d H:i:s',time()+900);
  $this->groups[$token]=['resource_key'=>'unit:71','checkin'=>$start,'checkout'=>$end,'quantity'=>1,'expires_at'=>$expiry];
  foreach(new DatePeriod(new DateTimeImmutable($start),new DateInterval('P1D'),new DateTimeImmutable($end)) as $d){
   $day=$d->format('Y-m-d');$key='unit:71:'.$day;$this->slots[$key]??=['capacity'=>5,'sold'=>0,'held'=>0];$this->slots[$key]['held']++;$this->holds[$token.'_'.str_replace('-','',$day)]=['resource_key'=>'unit:71','slot_date'=>$day,'quantity'=>1,'state'=>'held','expires_at'=>$expiry];
  }
 }
}
$wpdb=new DB;
require dirname(__DIR__,3).'/wp-content/plugins/accommodation-booking-core/includes/123-sharing-allocation-ledger.php';
$c=ABK_Sharing_Allocation_Ledger::class;$n=0;
function ck($v,$m){global $n;if(!$v)throw new RuntimeException($m);$n++;echo 'PASS '.$m.PHP_EOL;}
function err($v,$c){return is_wp_error($v)&&$v->get_error_code()===$c;}
$a='fixture_group_A';$b='fixture_group_B';$d='fixture_group_D';$wpdb->seed($a);$wpdb->seed($b);$wpdb->seed($d,'2027-08-18','2027-08-21');
$x=[['request_id'=>11,'adults'=>1],['request_id'=>12,'adults'=>1]];
$r=$c::reconcile($a,3,$x,0);ck(is_array($r)&&$r['physical_units']===1&&$r['occupied_places']===2&&$r['remaining_places']===1&&count($wpdb->members)===6,'two bookings bind one existing unit across three nights');
$native=[$wpdb->groups,$wpdb->holds];$x[]=['request_id'=>13,'adults'=>1];
$r=$c::reconcile($a,3,$x,1);ck($r['revision']===2&&$r['remaining_places']===0&&count($wpdb->members)===9,'add member within capacity');
ck([$wpdb->groups,$wpdb->holds]===$native,'native holds unchanged');
ck(err($c::reconcile($a,3,$x,1),'sharing_allocation_revision_conflict'),'stale revision rejected');
$before=[$wpdb->alloc,$wpdb->members];
ck(err($c::reconcile($b,3,[['request_id'=>10,'adults'=>1],['request_id'=>13,'adults'=>1]],0),'sharing_allocation_member_conflict_or_write_failed'),'overlapping booking across groups rejected');
ck([$wpdb->alloc,$wpdb->members]===$before,'conflicting insert rolls back whole transaction');
$r=$c::reconcile($d,3,[['request_id'=>13,'adults'=>1]],0);ck($r['occupied_places']===1,'same request on nonoverlapping dates permitted');
array_pop($x);$r=$c::reconcile($a,3,$x,2);ck($r['remaining_places']===1&&!isset($wpdb->members['13:2027-08-15']),'withdraw one member without releasing native unit');
$r=$c::reconcile($b,3,[['request_id'=>13,'adults'=>1]],0);ck($r['occupied_places']===1,'withdrawn request can join another existing hold');
ck(err($c::reconcile($a,3,[],3),'sharing_allocation_input_invalid'),'empty allocation requires coordinated release');
ck(err($c::reconcile($a,3,[['request_id'=>11,'adults'=>3],['request_id'=>12,'adults'=>1]],3),'sharing_allocation_capacity_exceeded'),'capacity enforced');
ck(err($c::reconcile($a,3,[$x[0],$x[0]],3),'sharing_allocation_member_invalid'),'duplicate request rejected');
$before=[$wpdb->alloc,$wpdb->members];$wpdb->fail=true;
ck(err($c::reconcile($a,3,[$x[0]],3),'sharing_allocation_write_failed')&&[$wpdb->alloc,$wpdb->members]===$before,'failed revision write rolls back member replacement');$wpdb->fail=false;
$wpdb->fail_commit=true;ck(err($c::reconcile($a,3,[$x[0]],3),'sharing_allocation_commit_failed')&&[$wpdb->alloc,$wpdb->members]===$before,'failed commit rolls back');$wpdb->fail_commit=false;
$wpdb->slots['unit:71:2027-08-16']['held']=0;
ck(err($c::reconcile($a,3,$x,3),'sharing_allocation_native_slot_inconsistent'),'native stock counters must support existing hold');
$wpdb->slots['unit:71:2027-08-16']['held']=2;
$wpdb->holds[$a.'_20270816']['state']='expired';
ck(err($c::reconcile($a,3,$x,3),'sharing_allocation_native_night_invalid'),'expired native hold blocks membership changes');
$wpdb->holds[$a.'_20270816']['state']='held';$wpdb->groups[$a]['quantity']=2;
ck(err($c::reconcile($a,3,$x,3),'sharing_allocation_native_hold_invalid'),'multi-unit hold cannot masquerade as one shared unit');
echo 'NATIVE_SHARING_ALLOCATION_CONTRACT: PASS '.$n.PHP_EOL;
