<?php
define('ABSPATH',__DIR__);define('WP_CONTENT_DIR',dirname(__DIR__));define('ARRAY_A','ARRAY_A');
class WP_Error{function __construct(public string $code){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['authorized'];}
function maybe_unserialize($v){return unserialize($v);}
function home_url(){return 'https://fixture.example';}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function sanitize_file_name($v){return $v;}
function add_action(...$a){}function add_filter(...$a){}
class FixtureDB{
 public $prefix='wp_',$blob,$lock=1,$cas=1,$updates=0,$released=0,$readbackDrift=false;
 function prepare($sql,...$args){return [$sql,$args];}
 function get_row($q,$mode){return ['id'=>42,'meta_fields'=>$this->blob];}
 function get_var($q){if(str_contains($q[0],'GET_LOCK'))return $this->lock;if(str_contains($q[0],'RELEASE_LOCK'))return ++$this->released;throw new RuntimeException('unexpected query');}
 function query($q){if(!str_starts_with($q[0],'UPDATE wp_jet_post_types SET meta_fields='))throw new RuntimeException('unexpected mutation');$this->updates++;[$next,$id,$old]=$q[1];if($id!==42||$old!==$this->blob||!$this->cas)return 0;$this->blob=$this->readbackDrift?$old:$next;return 1;}
}
require dirname(__DIR__).'/modules/presentation/native-property-cruise-runs-v1.php';
$c=MAD4B_Property_Cruise_Runs_V1::class;$authorized=false;$wpdb=new FixtureDB();$n=0;
function ck($v,$label){if(!$v)throw new RuntimeException($label);$GLOBALS['n']++;echo "PASS $label\n";}
function err($r,$code){return is_wp_error($r)&&$r->code===$code;}
$fields=array_map(fn($i)=>['name'=>'field_'.$i],range(1,50));$fields[]=['name'=>'prop_accommodation_schedule_mode'];
$original=serialize($fields);$wpdb->blob=$original;$digest=hash('sha256',$original);
$dir=sys_get_temp_dir().'/mad4b-schema-fixture-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
 ck(err($c::applySchema($digest,$dir),'property_schema_write_denied')&&$wpdb->updates===0,'actor denied');
 $authorized=true;
 ck(err($c::applySchema(str_repeat('0',64),$dir),'property_schema_changed')&&$wpdb->updates===0,'stale preimage rejected');
 ck(err($c::applySchema($digest,$dir.'/missing'),'property_schema_backup_unavailable'),'missing backup rejected');
 $webResult=$c::applySchema($digest,__DIR__);ck(err($webResult,'property_schema_backup_in_web_root')||err($webResult,'property_schema_backup_unavailable'),'web root backup rejected');
 $wpdb->lock=0;ck(err($c::applySchema($digest,$dir),'property_schema_busy')&&$wpdb->updates===0,'busy lock does not write');
 $wpdb->lock=1;$wpdb->cas=0;ck(err($c::applySchema($digest,$dir),'property_schema_cas_failed')&&$wpdb->blob===$original&&$wpdb->released===1,'CAS failure preserves original and releases lock');
 $wpdb->cas=1;$wpdb->readbackDrift=true;ck(err($c::applySchema($digest,$dir),'property_schema_readback_failed')&&$wpdb->released===2,'readback mismatch not success');
 $wpdb->readbackDrift=false;$r=$c::applySchema($digest,$dir);
 ck(is_array($r)&&$r['status']==='native_jetengine_fields_added'&&$wpdb->released===3,'authorized exact CAS succeeds');
 ck(hash_file('sha256',$r['backup'])===$digest&&(fileperms($r['backup'])&0777)===0600,'private exact preimage preserved');
 $after=unserialize($wpdb->blob);ck(array_slice($after,0,count($fields))===$fields&&array_column(array_slice($after,-2),'name')===[$c::RUNS,$c::EXCEPTIONS],'existing fields retained and two fields added');
 ck(!$r['postmeta_written']&&!$r['rates_written']&&$c::schemaReview()['native_schema_ready'],'schema only; verified unique fields');
 ck(err($c::applySchema(hash('sha256',$wpdb->blob),$dir),'property_schema_already_contains_field'),'duplicate install denied');
 echo "PASS $n assertions\n";
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
