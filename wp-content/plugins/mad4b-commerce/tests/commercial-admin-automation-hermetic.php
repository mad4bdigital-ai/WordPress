<?php
/** First-write CAS, authorization, append-only audit and bounded admin workflow. */
define('ABSPATH', __DIR__);
class WP_Error { public function __construct(public string $code, public string $message='', public array $data=[]) {} public function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_REST_Request implements ArrayAccess {
 private array $params=[];
 public function __construct(array $params=[]){$this->params=$params;}
 public function get_param($key){return $this->params[$key]??null;}
 public function set_param($key,$value){$this->params[$key]=$value;}
 public function offsetExists($o):bool{return isset($this->params[$o]);}
 public function offsetGet($o):mixed{return $this->params[$o]??null;}
 public function offsetSet($o,$v):void{$this->params[$o]=$v;}
 public function offsetUnset($o):void{unset($this->params[$o]);}
}
class WP_Post { public function __construct(public int $ID,public string $post_type='tour-rates',public string $post_status='draft'){} }
class CommercialFixtureDB {
 public string $options='wp_options'; public string $posts='wp_posts'; public string $last_error=''; public bool $fail_insert=false; public bool $conflict_next_update=false;
 public function prepare($sql,...$args){return ['sql'=>$sql,'args'=>$args];}
 public function query($statement){
  $this->last_error='';
  if(!is_array($statement))return false;
  $sql=$statement['sql'];$a=$statement['args'];
  if(str_starts_with($sql,'INSERT IGNORE INTO')){
   if($this->fail_insert){$this->last_error='fixture insert failure';return false;}
   $key=$a[0];if(!array_key_exists($key,$GLOBALS['options']))$GLOBALS['options'][$key]=$a[1];
   return 1;
  }
  if(str_starts_with($sql,'UPDATE ')){
   [$next,$key,$expected]=$a;
   if($this->conflict_next_update){$this->conflict_next_update=false;$old=maybe_unserialize($expected);$GLOBALS['options'][$key]=serialize(['revision'=>9,'updated_at'=>$old['updated_at']??'']);return 0;}
   if(!array_key_exists($key,$GLOBALS['options'])||$GLOBALS['options'][$key]!==$expected)return 0;
   $GLOBALS['options'][$key]=$next;return 1;
  }
  return false;
 }
 public function get_col($sql){return [];} public function get_var($sql){return '1';}
}
$GLOBALS['options']=[];$GLOBALS['transients']=[];$GLOBALS['caps']=[];$GLOBALS['posts']=[42=>['type'=>'tour-rates','status'=>'draft']];
$GLOBALS['screen']=(object)['base'=>'post','post_type'=>'tour-rates'];$GLOBALS['is_admin']=false;
$GLOBALS['wpdb']=new CommercialFixtureDB();
function maybe_serialize($v){return is_array($v)||is_object($v)?serialize($v):$v;}
function maybe_unserialize($v){if(!is_string($v))return $v;$x=@unserialize($v);return $x===false&&$v!=='b:0;'?$v:$x;}
function get_option($k,$default=false){if(!array_key_exists($k,$GLOBALS['options']))return $default;return maybe_unserialize($GLOBALS['options'][$k]);}
function add_option($k,$v,$deprecated='',$autoload='yes'){if(array_key_exists($k,$GLOBALS['options']))return false;$GLOBALS['options'][$k]=maybe_serialize($v);return true;}
function update_option($k,$v,$autoload=null){$GLOBALS['options'][$k]=maybe_serialize($v);return true;}
function wp_cache_delete(...$a){}
function current_user_can($cap,$id=null){return (bool)($GLOBALS['caps'][$cap]??false);}
function get_post_type($id){return $GLOBALS['posts'][(int)$id]['type']??false;}
function has_filter($hook){return false;} function apply_filters($hook,$value,...$args){return $value;}
function get_post_status($id){return $GLOBALS['posts'][(int)$id]['status']??false;}
function get_post_meta($id,$key,$single=true){return $GLOBALS['meta'][(int)$id][$key]??'';}
function get_current_user_id(){return 7;}
function wp_generate_uuid4(){return 'fixture-event-uuid';}
function wp_generate_password($length=12,$special=true,$extra=false){return str_repeat('a',(int)$length);}
function set_transient($k,$v,$ttl){$GLOBALS['transients'][$k]=$v;return true;}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}
function delete_transient($k){unset($GLOBALS['transients'][$k]);return true;}
function is_admin(){return $GLOBALS['is_admin'];}
function get_current_screen(){return $GLOBALS['screen'];}
function sanitize_text_field($s){return trim((string)$s);}
function sanitize_textarea_field($s){return trim((string)$s);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$s));}
function wp_unslash($s){return $s;}
function absint($v){return abs((int)$v);}
function add_query_arg($args,$url){return $url.(str_contains($url,'?')?'&':'?').http_build_query($args);}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function add_action(...$a){} function add_filter(...$a){} function register_rest_route(...$a){} function add_meta_box(...$a){}
function ck($condition,$label){if(!$condition)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
require dirname(__DIR__).'/modules/compat/company-commercial-admin-rest-v1.php';
require dirname(__DIR__).'/modules/compat/company-commercial-automation-v1.php';
$GLOBALS['options'][MAD4B_Commerce_Commercial_Admin_REST_V1::POLICY]=['revision'=>4,'status'=>'active','rules'=>[['settings'=>['fixture'=>true]]]];
$configure=static function($policyRevision,$pilotRevision,$mode='observe',$scope=['tour-rates'],$updatedAt=null){$r=new WP_REST_Request(['expected_policy_revision'=>$policyRevision,'expected_pilot_revision'=>$pilotRevision,'expected_pilot_updated_at'=>$updatedAt,'mode'=>$mode,'scope'=>$scope]);return MAD4B_Commerce_Commercial_Admin_REST_V1::configure($r);};
$GLOBALS['caps']['commerce_manage_pricing']=false;
$denied=$configure(4,0);ck(is_wp_error($denied)&&$denied->get_error_code()==='mad4b_pricing_permission_denied'&&!array_key_exists(MAD4B_Commerce_Commercial_Admin_REST_V1::PILOT,$GLOBALS['options']),'direct configure call enforces pricing capability');
$GLOBALS['caps']['commerce_manage_pricing']=true;
$first=$configure(4,0,'observe',['tour-rates','transport-rates']);
ck(is_array($first)&&$first['revision']===1&&$first['publication_enabled']===false&&$first['checkout_enabled']===false,'first-time pilot row atomically initialized and configured');
ck(is_array(get_option(MAD4B_Commerce_Commercial_Admin_REST_V1::PILOT))&&get_option(MAD4B_Commerce_Commercial_Admin_REST_V1::PILOT)['revision']===1,'first-time pilot exact readback');
$second=$configure(4,1,'draft',['property-rates'],$first['updated_at']);
ck(is_array($second)&&$second['revision']===2&&$second['mode']==='draft','pilot revision advances with exact updated-at');
$stale=$configure(4,1,'observe',['tour-rates'],$first['updated_at']);
ck(is_wp_error($stale)&&$stale->get_error_code()==='mad4b_pilot_revision_conflict','stale pilot revision rejected');
$invalid=$configure(4,2,'publish',['tour-rates'],$second['updated_at']);
ck(is_wp_error($invalid)&&$invalid->get_error_code()==='mad4b_pilot_mode_invalid','unsupported pilot mode rejected');
$badScope=$configure(4,2,'observe',['unknown'],$second['updated_at']);
ck(is_wp_error($badScope)&&$badScope->get_error_code()==='mad4b_pilot_scope_invalid','unregistered pilot scope rejected');
$badPolicy=$configure(3,2,'observe',['tour-rates'],$second['updated_at']);
ck(is_wp_error($badPolicy)&&$badPolicy->get_error_code()==='mad4b_policy_revision_conflict','stale company policy revision rejected');
$GLOBALS['wpdb']->conflict_next_update=true;
$conflict=$configure(4,2,'observe',['tour-rates'],$second['updated_at']);
ck(is_wp_error($conflict)&&$conflict->get_error_code()==='mad4b_pilot_atomic_conflict'&&get_option(MAD4B_Commerce_Commercial_Admin_REST_V1::PILOT)['revision']===9,'concurrent pilot writer is not overwritten');
$GLOBALS['wpdb']->fail_insert=true;
$insertFailure=$configure(4,0);
ck(is_wp_error($insertFailure)&&$insertFailure->get_error_code()==='mad4b_pilot_storage_unavailable','initialization storage failure is explicit');
$GLOBALS['wpdb']->fail_insert=false;
ck(MAD4B_Commerce_Commercial_Admin_REST_V1::append_audit(['event_id'=>'a'])===true,'append-only audit first insert');
ck(MAD4B_Commerce_Commercial_Admin_REST_V1::append_audit(['event_id'=>'b'])===true&&count(get_option('mad4b_commercial_admin_audit_v1'))===2,'append-only audit read-modify-CAS');
$GLOBALS['caps']['commerce_manage_pricing']=false;
$deniedDecision=MAD4B_Commerce_Commercial_Admin_REST_V1::decision(new WP_REST_Request(['id'=>42,'action'=>'hold','expected_mode'=>'auto','reason'=>'valid reason']));
ck(is_wp_error($deniedDecision)&&$deniedDecision->get_error_code()==='mad4b_pricing_permission_denied','commercial decision requires pricing capability');
$GLOBALS['caps']['commerce_manage_pricing']=true;$GLOBALS['caps']['edit_post']=true;
$nestedDecision=MAD4B_Commerce_Commercial_Admin_REST_V1::decision(new WP_REST_Request(['id'=>42,'action'=>'hold','expected_mode'=>'auto','reason'=>'Reviewed reason']));
ck(is_wp_error($nestedDecision)&&$nestedDecision->get_error_code()==='mad4b_decision_transaction_nested','commercial decision refuses caller-owned database transaction');
$GLOBALS['is_admin']=true;$_GET=[];
$method=new ReflectionMethod(MAD4B_Commerce_Commercial_Automation_V1::class,'record_notice');$method->invoke(null,'saved',42);
$location=MAD4B_Commerce_Commercial_Automation_V1::redirect_notice('/wp-admin/post.php?post=42');parse_str((string)parse_url($location,PHP_URL_QUERY),$query);
$_GET=['mad4b_commercial_notice_token'=>$query['mad4b_commercial_notice_token']??'','mad4b_commercial_notice_post'=>'42','post'=>'42'];
ob_start();MAD4B_Commerce_Commercial_Automation_V1::admin_notice();$notice=ob_get_clean();
ck(str_contains($notice,'Commercial decision recorded with audit'),'one-time admin notice tied to user and post');
ob_start();MAD4B_Commerce_Commercial_Automation_V1::admin_notice();$again=ob_get_clean();
ck($again==='','admin notice token consumed exactly once');
class MAD4B_Commerce_Commercial_Qualification_V1 {public static function evaluate($id){return ['publish_candidate'=>false,'sellable'=>false,'blockers'=>['fixture']];}}
$scan=MAD4B_Commerce_Commercial_Automation_V1::scan();
ck($scan['complete']===true&&$scan['scanned']===0&&$scan['publication_authorized']===false,'empty bounded qualification scan stays non-authorizing');
echo "COMMERCIAL_ADMIN_AUTOMATION_HERMETIC: PASS\n";
