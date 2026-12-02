<?php
/** Original company email routing; hermetic, never sends a message. */
define('ABSPATH',__DIR__.'/');
define('MAD4B_SCP_DIR',dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/');
define('ARRAY_A','ARRAY_A');
class WP_Error {
 private $code;
 function __construct($code,$msg='',$data=[]){$this->code=$code;}
 function get_error_code(){return $this->code;}
}
function is_wp_error($x){return $x instanceof WP_Error;}
function sanitize_email($v){return is_string($v)?trim($v):'';}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function is_email($s){return filter_var($s,FILTER_VALIDATE_EMAIL)!==false;}
function wp_get_environment_type(){return $GLOBALS['test_env'];}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function current_user_can($cap){return $cap==='mad4b_manage_company_operations';}
function get_option($key,$default=null){return $GLOBALS['opts'][$key]??$default;}
function add_filter($name,$callback,$prio=10,$argc=1){$GLOBALS['filters'][$name]=$callback;}
function add_action($name,$callback,$prio=10){$GLOBALS['actions'][$name]=$callback;}
function register_rest_route($ns,$path,$args){$GLOBALS['routes'][$ns.$path]=$args;}
function rest_ensure_response($v){return $v;}
class OriginalWpDb {
 public $prefix='wp_';
 public $record='';
 public $rows=[];
 public $paged=false;
 public $query_args=[];
 function get_var($sql){return $this->prefix.'fluentform_form_meta';}
 function get_results($sql,$mode){
  if(!$this->paged||!is_array($this->rows))return $this->rows;
  $after=$this->query_args[1]??0;$limit=$this->query_args[2]??3001;
  return array_slice(array_values(array_filter($this->rows,static function($r)use($after){return $r['id']>$after;})),0,$limit);
 }
 function prepare($sql,...$args){$this->query_args=$args;return $sql;}
 function get_row($sql,$mode){return ['form_id'=>6,'value'=>$this->record];}
}
$wpdb=new OriginalWpDb();
class MAD4B_SCP_Company_Communication {
 public static $send=false;
 public static $smtp=true;
 public static $routing="enabled";
 public static function config(){return [
  'company_display_name'=>'Wayfa Tours',
  'transactional_from_email'=>'bookings@wayfatours.com',
  'traveler_reply_to'=>'traveler@wayfatours.com',
  'bookings_inbox'=>'bookings@wayfatours.com',
  'outbound_email_policy'=>'enabled',
  'fluent_forms_routing_policy'=>self::$routing,
  'notify_traveler'=>'enabled',
 ];}
 public static function smtpConfigured(){return self::$smtp;}
 public static function canSend(){return self::$send;}
 public static function recipients($event){return ['ops@wayfatours.com'];}
}
class MAD4B_SCP_Site_Profile {
 public static $matches=true;
 public static $uuid='11111111-1111-4111-8111-111111111111';
 public static function profile(){return ['site_uuid'=>self::$uuid];}
 public static function site_urls_match_enrollment(){return self::$matches;}
}
function email_assert($condition,$reason){
 if(!$condition){fwrite(STDERR,'FAIL: '.$reason.PHP_EOL);exit(1);}
 $GLOBALS['checks']=($GLOBALS['checks']??0)+1;
}
if(!function_exists('str_contains')){function str_contains($s,$n){return strpos($s,$n)!==false;}}
if(!function_exists('str_ends_with')){function str_ends_with($s,$n){return substr($s,-strlen($n))===$n;}}
$GLOBALS['test_env']='production';
$GLOBALS['opts']=[];$GLOBALS['actions']=[];$GLOBALS['filters']=[];$GLOBALS['routes']=[];
$addon_preview=in_array(($argv[1]??''),['addon-preview','addon-legacy-core'],true);
$legacy_core=($argv[1]??'')==='addon-legacy-core';
$owner_root=dirname(__DIR__).'/wp-content/plugins/';
$owner_file=$owner_root.($addon_preview?'mad4b-company-portfolio-manager':'mad4b-site-control-plane').'/includes/class-mad4b-scp-company-email-routing.php';
$canonical_preview=MAD4B_SCP_DIR.'includes/trait-mad4b-scp-company-email-routing-preview.php';
$release_mirror=$owner_root.'mad4b-company-portfolio-manager/includes/release-compat/trait-mad4b-scp-company-email-routing-preview.php';
email_assert(hash_file('sha256',$canonical_preview)===hash_file('sha256',$release_mirror),
 'Release compatibility mirror must exactly match canonical preview');
$expected_preview=$canonical_preview;
if ($legacy_core) {
 // Isolated plugin tree, not a modification of installed WordPress or source.
 $fixture=sys_get_temp_dir().'/mad4b-preview-'.bin2hex(random_bytes(8));
 $fixture_addon=$fixture.'/mad4b-company-portfolio-manager/includes';
 if (!mkdir($fixture_addon.'/release-compat',0700,true)) throw new RuntimeException('Fixture mkdir failed');
 $local=$fixture_addon.'/class-mad4b-scp-company-email-routing.php';
 $expected_preview=$fixture_addon.'/release-compat/trait-mad4b-scp-company-email-routing-preview.php';
 register_shutdown_function(static function()use($fixture,$fixture_addon,$local,$expected_preview){
  foreach ([$local,$expected_preview] as $file) if(is_file($file)) unlink($file);
  foreach ([$fixture_addon.'/release-compat',$fixture_addon,dirname($fixture_addon),$fixture] as $dir) if(is_dir($dir)) rmdir($dir);
 });
 if (!copy($owner_file,$local)||!copy($release_mirror,$expected_preview))throw new RuntimeException('Fixture copy failed');
 $owner_file=$local;
}
require $owner_file;
foreach (['identity','resolve'] as $method) {
 email_assert(realpath((new ReflectionMethod('MAD4B_SCP_Company_Email_Routing',$method))->getFileName())===
  realpath($expected_preview),
  'Canonical preview method owner mismatch');
}

$c='MAD4B_SCP_Company_Email_Routing';
$pending=$c::identity();
email_assert($pending['valid']===true &&$pending['verified']===false
 &&$pending['status']==='PENDING_VERIFICATION',
 'Unverified original company sender cannot gain execution readiness');
$verified_digest=$pending['identity_sha256'];
$GLOBALS['opts'][$c::VERIFY_OPTION]=[
 'contract'=>'mad4b.company-email-verification.v1',
 'site_uuid'=>MAD4B_SCP_Site_Profile::$uuid,
 'identity_sha256'=>$verified_digest,
 'status'=>'VERIFIED',
 'evidence_digest'=>str_repeat('a',64),
 'verified_at'=>1780000000,
 'verifier_user_id'=>17
];
$verified=$c::identity();
email_assert($verified['verified']===true,'Original site-bound company sender receipt can be read as configured');
MAD4B_SCP_Company_Communication::$send=new WP_Error('transport_unverified');
$plan=$c::resolve('fluent_forms','new_request');
email_assert($plan['would_send']===false,
 'WP_Error from company send admission must never become a sendable notification preview');
MAD4B_SCP_Company_Communication::$send=true;
MAD4B_SCP_Company_Communication::$smtp=new WP_Error('smtp_unknown');
$plan=$c::resolve('fluent_forms','new_request');
email_assert($plan['would_send']===false,
 'Unknown SMTP readiness cannot be treated as verified mail route');
MAD4B_SCP_Company_Communication::$smtp=true;
$plan=$c::resolve('fluent_forms','new_request');
email_assert($plan['would_send']===true &&$plan['messages_sent']===0 &&$plan['dry_run']===true,
 'Verified original receipt and explicit SMTP/send policy only produce a dry-run route');
$foreign=$c::resolve('unknown_provider','new_request');
email_assert($foreign['would_send']===false &&$foreign['status']==='BLOCKED',
 'Unregistered consumer cannot resolve company mail');
$foreign=$c::resolve('fluent_forms','operations_external');
email_assert($foreign['would_send']===false,
 'External operations require a separate dispatch approval');
MAD4B_SCP_Site_Profile::$matches=new WP_Error('origin_unverified');
$forged=$c::identity();
email_assert($forged['valid']===false &&$forged['verified']===false,
 'WP_Error from site origin enrollment must not satisfy company sender identity');
MAD4B_SCP_Site_Profile::$matches=true;
$before_preview=$GLOBALS['opts'];
$original_uuid=MAD4B_SCP_Site_Profile::$uuid;
MAD4B_SCP_Site_Profile::$uuid='33333333-3333-4333-8333-333333333333';
$foreign_preview=$c::resolve('company_system','booking_confirmed');
email_assert($foreign_preview['would_send']===false&&$foreign_preview['recipient_count']===0
 &&$foreign_preview['messages_sent']===0,'foreign identity cannot inherit historical preview receipt');
MAD4B_SCP_Site_Profile::$uuid=$original_uuid;
$GLOBALS['test_env']='staging';
$other_environment=$c::resolve('woocommerce','booking_confirmed');
email_assert($other_environment['would_send']===false&&$other_environment['recipient_count']===0,
 'changed environment invalidates historical identity evidence');
$GLOBALS['test_env']='production';
$unknown_event=$c::resolve('company_system','unknown_event');
email_assert($unknown_event['would_send']===false&&$unknown_event['recipient_count']===0,
 'unregistered event cannot obtain recipients');
email_assert($GLOBALS['opts']===$before_preview,'identity and route preview leave options untouched');
if ($addon_preview) {
 email_assert(isset($GLOBALS['actions']['mad4b_company_reconcile_native_booking_notice_v1']),
  'Existing add-on reconciliation hook must not disappear');
 echo 'PASS: COMPANY_EMAIL_ROUTING_ADDON_PREVIEW '.($GLOBALS['checks']??0).' shared identity and no-send preview cases'.PHP_EOL;
 exit(0);
}
email_assert(!isset($GLOBALS['actions']['mad4b_company_reconcile_native_booking_notice_v1']),
 'Read-only Core must not acquire add-on scheduler');
$record=json_encode(['enabled'=>true,'name'=>'Booking Request','sendTo'=>['type'=>'email','email'=>'someone@outside.com']]);
$wpdb->record=$record;
$GLOBALS['opts'][$c::BINDINGS_OPTION]=[
 'contract'=>'mad4b.company-notification-bindings.v1',
 'site_uuid'=>MAD4B_SCP_Site_Profile::$uuid,
 'identity_sha256'=>$verified_digest,
 'entries'=>[[
  'consumer'=>'fluent_forms','form_id'=>6,
  'notification_name'=>'Booking Request','event'=>'new_request',
  'feed_id'=>42,'source_sha256'=>hash('sha256',$record)
 ]]
];
$form=(object)['id'=>6];
MAD4B_SCP_Company_Communication::$send=new WP_Error('deny');
$email=$c::fluent_form_recipient('outside@example.com',[
 'name'=>'Booking Request','sendTo'=>['type'=>'email']],[],$form);
email_assert($email==='','Form routing cannot be enabled by unknown company send authority');
MAD4B_SCP_Company_Communication::$send=true;
$email=$c::fluent_form_recipient('outside@example.com',[
 'name'=>'Booking Request','sendTo'=>['type'=>'email']],[],$form);
email_assert($email==='ops@wayfatours.com','Exact verified current Fluent Forms feed uses company-scoped recipients');
$wpdb->record=str_replace('Booking Request','Old Notification',$record);
$email=$c::fluent_form_recipient('outside@example.com',[
 'name'=>'Booking Request','sendTo'=>['type'=>'email']],[],$form);
email_assert($email==='','Changed feed hash cannot reuse historical binding');
MAD4B_SCP_Site_Profile::$uuid='22222222-2222-4222-8222-222222222222';
email_assert($c::bindings()===[],'Wrong company Site UUID cannot inherit existing notification binding');
MAD4B_SCP_Company_Communication::$routing='disabled';
$managed=['mad4b_native_owner'=>'reservation_company_v1','name'=>'Booking Request','sendTo'=>['type'=>'email']];
email_assert($c::fluent_form_recipient('legacy@example.com',$managed,[],$form)==='',
 'Disabled company-owned feed must never fall back to stale persisted address');
$managed['mad4b_native_owner']='company_contact_v1';
email_assert($c::fluent_form_recipient('legacy@example.com',$managed,[],(object)['id'=>12])==='',
 'Disabled company contact feed must not fall back to stale persisted address');
unset($managed['mad4b_native_owner']);
email_assert($c::fluent_form_recipient('native@example.com',$managed,[],(object)['id'=>12])==='native@example.com',
 'Existing disabled-policy behavior for unrelated native feed is preserved');
// Read-only observations of managed feed continuity, never binding renewal.
MAD4B_SCP_Site_Profile::$uuid='11111111-1111-4111-8111-111111111111';
$raw=json_encode(['name'=>'Booking Request','enabled'=>true,'mad4b_native_owner'=>'reservation_company_v1','sendTo'=>['type'=>'email','email'=>'ops@wayfatours.com']]);
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries'][0]['source_sha256']=hash('sha256',$raw);
$wpdb->rows=[['id'=>42,'form_id'=>6,'value'=>$raw],
 ['id'=>43,'form_id'=>6,'value'=>str_replace('Booking Request','Other Request',$raw)],
 ['id'=>44,'form_id'=>12,'value'=>json_encode(['name'=>'Contact','enabled'=>false,'mad4b_native_owner'=>'company_contact_v1'])],
 ['id'=>45,'form_id'=>12,'value'=>'invalid json']];
$before=$GLOBALS['opts'];$scan=$c::scan_legacy();
email_assert(($scan['managed_feed_count']??null)===3,'native managed feeds included in existing read-only census');
email_assert($scan['managed_feeds'][0]['binding_state']==='EXACT_MATCH','exact feed binding observed');
email_assert($scan['managed_feeds'][1]['binding_state']==='MISSING','unbound native booking feed observed');
email_assert($scan['managed_feeds'][2]['binding_state']==='MISSING'&&$scan['managed_feeds'][2]['enabled']===false,'disabled native contact state preserved');
email_assert($scan['form_inventory_complete']===false&&$scan['unreadable_feed_count']===1,'malformed feed prevents complete inventory claim');
email_assert($GLOBALS['opts']===$before&&$scan['messages_sent']===0,'observation does not renew bindings or send');
$cache=new ReflectionProperty($c,'scan_cache');if(PHP_VERSION_ID<80100)$cache->setAccessible(true);
$cache->setValue(null,null);$wpdb->rows=[['id'=>42,'form_id'=>6,'value'=>str_replace('ops@','changed@',$raw)]];
$scan=$c::scan_legacy();
email_assert($scan['managed_feeds'][0]['binding_state']==='STALE_OR_MISMATCHED'&&$scan['form_inventory_complete']===true,'changed feed bytes detected without refreshing digest');
$cache->setValue(null,null);$wpdb->rows=null;
email_assert($c::scan_legacy()['form_inventory_complete']===false,'failed database observation not presented as complete');
$cache->setValue(null,null);$wpdb->rows=array_fill(0,3001,['id'=>99,'form_id'=>6,'value'=>'{}']);
$scan=$c::scan_legacy();
email_assert($scan['form_inventory_complete']===false&&$scan['form_inventory_truncated']===true,'bounded census explicitly discloses additional rows');
$wpdb->paged=true;$wpdb->rows=[];
for($i=1;$i<=405;$i++)$wpdb->rows[]=['id'=>$i,'form_id'=>6,'value'=>$raw];
$ids=[];$after=0;$pages=0;
do {
 $page=$c::scan_legacy($after,200);
 email_assert(($page['inventory_scope']??null)==='page','explicit scan returns page scope');
 email_assert($page['form_inventory_complete']===false,'page does not certify whole inventory');
 foreach($page['managed_feeds'] as $item)$ids[]=$item['feed_id'];
 $after=$page['next_after_feed_id'];++$pages;
}while($after!==null&&$pages<5);
email_assert($pages===3&&$ids===range(1,405),'keyset pages cover all managed feeds without detail truncation');
email_assert($page['form_inventory_truncated']===false&&$page['next_after_feed_id']===null,'terminal page does not advertise continuation');
email_assert($GLOBALS['opts']===$before,'paged observation does not change company options');
$wpdb->rows=null;$page=$c::scan_legacy(200,200);
email_assert($page['next_after_feed_id']===null&&$page['page_observation_complete']===false,'database failure cannot advance page cursor');
$wpdb->paged=false;
$wpdb->rows=[['id'=>42,'form_id'=>6,'value'=>$raw]];
$page=$c::scan_legacy(0,200);
email_assert($page['page_observation_complete']===true&&$page['form_inventory_complete']===false,'single page remains observational');
// Explicit page plans classify only policy-owned routing fields, not editor content.
MAD4B_SCP_Company_Communication::$routing='enabled';
$cfg=MAD4B_SCP_Company_Communication::config();
$settings=['name'=>'Booking Request','enabled'=>false,'mad4b_native_owner'=>'reservation_company_v1',
 'sendTo'=>['type'=>'email','email'=>'ops@wayfatours.com','field'=>'','routing'=>[]],
 'fromName'=>$cfg['company_display_name'],'fromEmail'=>$cfg['transactional_from_email'],'replyTo'=>$cfg['traveler_reply_to'],
 'subject'=>'Native custom subject','message'=>'Native custom body'];
$raw=json_encode($settings);
$wpdb->rows=[['id'=>42,'form_id'=>6,'value'=>$raw]];
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries'][0]['source_sha256']=hash('sha256',$raw);
$before=$GLOBALS['opts'];
$plan=$c::scan_legacy(0,200)['managed_feeds'][0]['policy_comparison']??[];
email_assert(($plan['state']??null)==='NO_OP','exact binding and matching policy fields need no native write');
email_assert($plan['changed_fields']===[]&&$plan['mutation_authorized']===false,'no-op never grants mutation');
$settings['fromName']='Old company display';
$raw=json_encode($settings);
$wpdb->rows[0]['value']=$raw;
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries'][0]['source_sha256']=hash('sha256',$raw);
$before=$GLOBALS['opts'];
$plan=$c::scan_legacy(0,200)['managed_feeds'][0]['policy_comparison'];
email_assert($plan['state']==='REVIEW_REQUIRED'&&$plan['changed_fields']===['fromName'],'exact feed policy drift classified without proposing editor field changes');
email_assert(!isset($plan['desired_values'])&&$GLOBALS['opts']===$before,'no recipients or replacement payload exposed; binding untouched');
$settings['subject']='Different native subject';
$wpdb->rows[0]['value']=json_encode($settings);
$plan=$c::scan_legacy(0,200)['managed_feeds'][0]['policy_comparison'];
email_assert($plan['state']==='BINDING_REVIEW_REQUIRED','changed native bytes cannot be auto-rebound');
MAD4B_SCP_Company_Communication::$routing='disabled';
$plan=$c::scan_legacy(0,200)['managed_feeds'][0]['policy_comparison'];
email_assert($plan['state']==='POLICY_DISABLED'&&$plan['mutation_authorized']===false,'disabled policy is not a repair request');
MAD4B_SCP_Company_Communication::$routing='enabled';
$settings['fromName']=$cfg['company_display_name'];
$settings['sendTo']=['routing'=>[],'field'=>'','email'=>'ops@wayfatours.com','type'=>'email'];
$raw=json_encode($settings);
$wpdb->rows[0]['value']=$raw;
$binding=$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries'][0];
$binding['source_sha256']=hash('sha256',$raw);
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=[$binding];
$plan=$c::scan_legacy(0,200)['managed_feeds'][0]['policy_comparison'];
email_assert($plan['state']==='NO_OP','JSON object key order alone never requires a native write');
$other=$binding;$other['form_id']=999;$other['notification_name']='Other';
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=array_merge([$binding],array_fill(0,200,$other),[$binding]);
$before=$GLOBALS['opts'];
$page=$c::scan_legacy(0,200);
email_assert($page['managed_feeds'][0]['binding_state']==='AMBIGUOUS','duplicate outside runtime binding window detected by full observation');
email_assert($page['managed_feeds'][0]['policy_comparison']['state']==='BINDING_REVIEW_REQUIRED','ambiguous full registry never classified no-op');
email_assert($page['binding_entries_observed']===202&&$page['binding_runtime_window_truncated']===true,'diagnostic registry count distinct from runtime limit');
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=array_merge(array_fill(0,200,$other),[$binding]);
$before=$GLOBALS['opts'];
$page=$c::scan_legacy(0,200);
email_assert($page['managed_feeds'][0]['binding_state']==='OUTSIDE_RUNTIME_BINDING_WINDOW','exact binding beyond runtime window is not an executable match');
email_assert(count($c::bindings())===200&&$GLOBALS['opts']===$before,'original runtime binding window and stored options unchanged');
// Runtime uses full registry ambiguity detection but retains its admitted window.
$notice=$settings;$notice['enabled']=true;
$wpdb->record=json_encode($notice);
$binding['source_sha256']=hash('sha256',$wpdb->record);
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=[$binding];
email_assert($c::fluent_form_recipient('legacy@example.com',$notice,[],$form)==='ops@wayfatours.com','managed exact enabled native notice still routes');
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=array_merge([$binding],array_fill(0,200,$other),[$binding]);
email_assert($c::fluent_form_recipient('legacy@example.com',$notice,[],$form)==='','duplicate beyond execution window denies routing');
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=array_merge(array_fill(0,200,$other),[$binding]);
email_assert($c::fluent_form_recipient('legacy@example.com',$notice,[],$form)==='','outside admitted window remains denied');
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=[$binding];
$field=$notice;$field['sendTo']['type']='field';
email_assert($c::fluent_form_recipient('traveler@example.com',$field,[],$form)==='','managed notice cannot use traveler field');
$traveler=$field;unset($traveler['mad4b_native_owner']);
email_assert($c::fluent_form_recipient('traveler@example.com',$traveler,[],$form)==='traveler@example.com','unrelated native traveler field stays functional');
$wrong=$binding;$wrong['event']='traveler_support';
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=[$wrong];
email_assert($c::fluent_form_recipient('legacy@example.com',$notice,[],$form)==='','managed owner event mismatch denied');
$GLOBALS['opts'][$c::BINDINGS_OPTION]['entries']=[$binding];
$wrong=$notice;$wrong['mad4b_native_owner']='company_contact_v1';
email_assert($c::fluent_form_recipient('legacy@example.com',$wrong,[],$form)==='','managed owner mismatch denied');
$wrong=$notice;unset($wrong['mad4b_native_owner']);
email_assert($c::fluent_form_recipient('legacy@example.com',$wrong,[],$form)==='','persisted managed identity cannot be hidden');
echo 'PASS: COMPANY_EMAIL_ROUTING '.($GLOBALS['checks']??0).
 ' original cross-company and no-send preview checks'.PHP_EOL;
