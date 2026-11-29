<?php
/** Exercise actual sealed checkpoint/CAS and provider traversal across many requests. */
define('ABSPATH',__DIR__.'/');
class WP_Error { private $code;private $data; function __construct($c,$m='',$data=[]){ $this->code=$c;$this->data=$data; } function get_error_code(){return $this->code;} function get_error_data(){return $this->data;} }
function is_wp_error($x){return $x instanceof WP_Error;}
// Native WordPress sanitization for synthetic provider reason codes only.
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$s));}
function absint($n){return abs((int)$n);}

function wp_json_encode($x,$f=0){return json_encode($x,$f);}
function wp_salt($x){return 'dedicated-test-only-secret-not-a-real-key';}
function maybe_serialize($x){return $x;}
function wp_cache_delete($x,$g){}
$GLOBALS['store']=array();
function get_option($n,$d=null){return $GLOBALS['store'][$n]??$d;}
function add_option($n,$v,$d='',$a=false){if(isset($GLOBALS['store'][$n]))return false;$GLOBALS['store'][$n]=$v;return true;}
class ScanDB {
 public $options='wp_options'; public $fail=false;
 function prepare($q,...$args){return $args;}
 function query($args){if($this->fail)return 0;list($next,$name,$expected)=$args;if(($GLOBALS['store'][$name]??null)!==$expected)return 0;$GLOBALS['store'][$name]=$next;return 1;}
}
$GLOBALS['wpdb']=new ScanDB;
class MAD4B_SCP_Distributed_Lock {
 static $held=false; static $lost=false;
 static function catalog_name($n){return $n;}
 static function acquire($n){if(self::$held)return new WP_Error('busy');self::$held=true;return true;}
 static function owns($n){return self::$held&&!self::$lost;}
 static function release($n){self::$held=false;}
}
class MAD4B_SCP_Audit {static $ok=true;static $events=array();static function record($n,$d){self::$events[]=$d;return self::$ok;}}
require dirname(__DIR__).'/includes/class-mad4b-scp-drive-scan-continuation.php';
function assert_scan($v,$m){if(!$v)throw new RuntimeException($m);}
$root=array('id'=>'folder-root','name'=>'Brand');$scope=array('checkpoint_owner'=>'site-brand-actor-source','integrity'=>'site-brand-actor-a','source'=>'root-recursive-policy-a','grant'=>'account-a','registry_revision'=>6);
$changed=false;$scope_valid=true;$mode='normal';$normalizations=0;$listings=0;
$provider=static function($action,$data)use(&$changed,&$scope_valid,&$mode,&$normalizations,&$listings){
 if('begin'===$action)return 'private-google-change-token';
 if('verify'===$action)return !$changed;
 if('revalidate'===$action)return $scope_valid;
 if('normalize'===$action){++$normalizations;if('normalize_timeout'===$mode)return new WP_Error('mad4b_google_drive_scan_time_budget_exhausted');return array('file_id'=>$data['id'],'normalized_text'=>'private Brand draft '.$data['id'],'content_complete'=>'incomplete'!==$mode,'content_hash'=>hash('sha256',$data['id']));}
 ++$listings;if('list_timeout'===$mode)return new WP_Error('mad4b_google_drive_scan_time_budget_exhausted');
 $files=array();$offset=''===$data['token']?0:10;
 if('folder-root'===$data['id']){
  if(0===$offset)$files[]=array('id'=>'subfolder','name'=>'Sub','mimeType'=>'application/vnd.google-apps.folder','parents'=>array('folder-root'));
  for($i=$offset;$i<$offset+10;++$i)$files[]=array('id'=>'file-'.$i,'name'=>'Doc '.$i,'mimeType'=>'text/plain','parents'=>array('folder-root'));
 }else for($i=20;$i<25;++$i)$files[]=array('id'=>'file-'.$i,'name'=>'Doc '.$i,'mimeType'=>'text/plain','parents'=>array('subfolder'));
 if('duplicate'===$mode)$files[]=$files[1];
 if('foreign'===$mode)$files[1]['parents']=array('outside-source');
 if('shortcut'===$mode)$files[1]['mimeType']='application/vnd.google-apps.shortcut';
 return array('files'=>$files,'nextPageToken'=>'folder-root'===$data['id']&&0===$offset?'private-page-token':'');
};
$c='MAD4B_SCP_Drive_Scan_Continuation';
$first=$c::run($scope,$root,true,'',false,$provider);
assert_scan(is_array($first)&&!$first['complete'],'initial page must be incomplete');
$before=$normalizations;$replay=$c::run($scope,$root,true,'',false,$provider);
assert_scan($replay===$first&&$normalizations===$before,'duplicate start changed progress');
$prior=$first;$steps=0;
while(!$prior['complete']&&$steps++<40){
 $next=$c::run($scope,$root,true,$prior['scan_cursor'],false,$provider);
 assert_scan(is_array($next),'normal continuation failed');
 $before=$normalizations;$same=$c::run($scope,$root,true,$prior['scan_cursor'],false,$provider);
 assert_scan($same===$next&&$before===$normalizations,'page replay duplicated normalization');
 $prior=$next;
}
assert_scan($prior['complete']&&25===count($prior['assets'])&&25===$normalizations,'multi-folder 25-file scan did not complete exactly once');
$final=$c::run($scope,$root,true,$prior['scan_cursor'],true,$provider);
assert_scan($final===$prior,'final verified inventory changed');
$raw=$GLOBALS['store'][$c::option_name($scope)];
$inspect=new ReflectionMethod($c,'open');if(PHP_VERSION_ID<80100)$inspect->setAccessible(true);
$hashScope=new ReflectionMethod($c,'digest');if(PHP_VERSION_ID<80100)$hashScope->setAccessible(true);
$sealedState=$inspect->invoke(null,$raw,$hashScope->invoke(null,$scope));
assert_scan(($sealedState['folder_parents']??null)===['subfolder'=>'folder-root']&&$sealedState['recursive']===true,'sealed checkpoint retains only observed recursive folder relationships');
assert_scan(!isset($prior['folder_parents'])&&!isset($prior['seen']),'internal folder graph leaked into result');
echo "PASS sealed folder graph and output boundary\n";

assert_scan(false===strpos($raw,'private Brand')&&false===strpos($raw,'private-page-token')&&false===strpos($raw,'private-google-change-token'),'checkpoint leaked content or provider tokens');
assert_scan(false===strpos(json_encode(MAD4B_SCP_Audit::$events),'private'),'audit leaked checkpoint bodies/tokens');
foreach(array('integrity','source','grant','registry_revision')as$key){$other=$scope;$other[$key].='changed';assert_scan(is_wp_error($c::run($other,$root,true,$prior['scan_cursor'],true,$provider)),'cross-site/brand/actor/source/grant/registry resume admitted');}
$changed=true;
assert_scan(is_wp_error($c::run($scope,$root,true,$prior['scan_cursor'],true,$provider)),'provider change admitted final inventory');
assert_scan(is_wp_error($c::run($scope,$root,true,'',false,$provider)),'empty cursor hid provider changes in complete readback');$changed=false;
$scope_valid=false;assert_scan(is_wp_error($c::run($scope,$root,true,$prior['scan_cursor'],true,$provider)),'scope revocation during provider call admitted');$scope_valid=true;
assert_scan(is_wp_error($c::run($scope,$root,true,$first['scan_cursor'],false,$provider)),'stale non-last cursor admitted');
assert_scan(is_wp_error($c::run($scope,$root,true,str_repeat('0',100),false,$provider)),'forged cursor admitted');
$GLOBALS['store'][$c::option_name($scope)]=$raw.'tampered';
assert_scan(is_wp_error($c::run($scope,$root,true,$prior['scan_cursor'],true,$provider)),'tampered ciphertext admitted');
$GLOBALS['store']=array();assert_scan(is_wp_error($c::run($scope,$root,true,$prior['scan_cursor'],true,$provider)),'evicted checkpoint accepted cursor');
foreach(array('duplicate','foreign','shortcut','list_timeout')as$mode){$GLOBALS['store']=array();$result=$c::run($scope,$root,true,'',false,$provider);assert_scan(is_wp_error($result)&&!$GLOBALS['store'],'unsafe provider page persisted');}
$mode='normal';$GLOBALS['store']=array();$result=$c::run($scope,$root,true,'',false,$provider);$baseline=$GLOBALS['store'];
// A complete provider inventory may quarantine one file whose content could
// not be normalized. This is progress, NEVER a complete authorized content
// scan. Timeout/network failures, unlike reviewable incomplete content, must
// fail without advancing the encrypted checkpoint.
$mode='incomplete';
$quarantined=$c::run($scope,$root,true,$result['scan_cursor'],false,$provider);
assert_scan(is_array($quarantined)&&$GLOBALS['store']!==$baseline
 && !empty($quarantined['truncated'])
 && !empty($quarantined['partial_scan_requires_complete_rescan'])
 && empty($quarantined['registry_mutation_performed'])
 && ($quarantined['deferred_count']??0)===1
 && ($quarantined['deferred_files'][0]['status']??'')==='deferred_review_required'
 && empty($quarantined['deferred_files'][0]['content_complete']),
 'Reviewable incomplete file was not quarantined as non-authorizing');
$GLOBALS['store']=$baseline;
$mode='normalize_timeout';
assert_scan(is_wp_error($c::run($scope,$root,true,$result['scan_cursor'],false,$provider))
 && $baseline===$GLOBALS['store'],'Provider timeout advanced checkpoint');

$mode='normal';$GLOBALS['wpdb']->fail=true;
assert_scan(is_wp_error($c::run($scope,$root,true,$result['scan_cursor'],false,$provider))&&$baseline===$GLOBALS['store'],'CAS failure advanced checkpoint');$GLOBALS['wpdb']->fail=false;
MAD4B_SCP_Audit::$ok=false;
assert_scan(is_wp_error($c::run($scope,$root,true,$result['scan_cursor'],false,$provider))&&$baseline===$GLOBALS['store'],'audit failure advanced checkpoint');MAD4B_SCP_Audit::$ok=true;
MAD4B_SCP_Distributed_Lock::$lost=true;
assert_scan(is_wp_error($c::run($scope,$root,true,$result['scan_cursor'],false,$provider))&&$baseline===$GLOBALS['store'],'lost lock advanced checkpoint');MAD4B_SCP_Distributed_Lock::$lost=false;
MAD4B_SCP_Distributed_Lock::$held=true;assert_scan(is_wp_error($c::run($scope,$root,true,$result['scan_cursor'],false,$provider)),'concurrent request entered held checkpoint');MAD4B_SCP_Distributed_Lock::$held=false;
// Re-seal a simulated expired generation with the same real crypto envelope.
$open=new ReflectionMethod($c,'open');if(PHP_VERSION_ID<80100)$open->setAccessible(true);$seal=new ReflectionMethod($c,'seal');if(PHP_VERSION_ID<80100)$seal->setAccessible(true);$digest=new ReflectionMethod($c,'digest');if(PHP_VERSION_ID<80100)$digest->setAccessible(true);
$sha=$digest->invoke(null,$scope);$state=$open->invoke(null,$GLOBALS['store'][$c::option_name($scope)],$sha);$state['expires_at']=time()-1;
$GLOBALS['store'][$c::option_name($scope)]=$seal->invoke(null,$state,$sha);
assert_scan(is_wp_error($c::run($scope,$root,true,$result['scan_cursor'],false,$provider)),'expired checkpoint admitted continuation');
echo "DRIVE_SCAN_CONTINUATION: PASS; sealed multi-request 25-file fixture, not live certification\n";
// Explicit current-generation restart replaces only encrypted diagnostic state.
$GLOBALS['store']=array();$mode='normal';$fresh=$c::run($scope,$root,true,'',false,$provider);
assert_scan(is_wp_error($c::run($scope,$root,true,'forged',false,$provider,true)),'restart accepted a foreign cursor');
$restart=$c::run($scope,$root,true,$fresh['scan_cursor'],false,$provider,true);
assert_scan(is_array($restart)&&$restart['scan_generation']!==$fresh['scan_generation'],'restart did not establish a new generation');
assert_scan(is_wp_error($c::run($scope,$root,true,$fresh['scan_cursor'],false,$provider)),'superseded generation remained resumable');
assert_scan(1===preg_match('/^[a-f0-9]{64}$/D',$restart['scan_generation']),'scan generation does not match original Context receipt format');
// Real planner/apply and native controller consume the same sealed final result.
function sanitize_text_field($x){return (string)$x;}
class MAD4B_SCP_Context_Authority {
 static $revision=6;static $writes=0;
 static function source($id){return array('source_id'=>$id,'provider'=>'google_drive');}
 static function assets(){return array();}
 static function registry_revision(){return self::$revision;}
 static function replace_source_assets($source,$assets,$scan){if($scan['expected_registry_revision']!==self::$revision)return new WP_Error('stale');++self::$revision;++self::$writes;return array('count'=>count($assets));}
}
class MAD4B_SCP_Context_Provider_Gateway {
 static function scan_source($source,$input=array()){
  $scope=$GLOBALS['scope'];$scope['registry_revision']=MAD4B_SCP_Context_Authority::$revision;
  return MAD4B_SCP_Drive_Scan_Continuation::run($scope,$GLOBALS['root'],true,$input['scan_cursor']??'',!empty($input['final_only']),$GLOBALS['provider'],!empty($input['restart_scan']));
 }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-brand-context-builder.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-drive-scan-admin.php';
$GLOBALS['store']=array();$id=str_repeat('a',64);
$plan=MAD4B_SCP_Drive_Scan_Admin::step(array('source_id'=>$id));$steps=0;
while(!$plan['scan_complete']&&$steps++<40)$plan=MAD4B_SCP_Brand_Context_Builder::source_scan_plan(array('source_id'=>$id,'scan_cursor'=>$plan['continuation']['scan_cursor']));
assert_scan($plan['scan_complete']&&0===MAD4B_SCP_Context_Authority::$writes,'planning mutated Context or failed finalization');
$input=array('source_id'=>$id,'scan_operation'=>'apply','scan_cursor'=>$plan['continuation']['scan_cursor'],
 'expected_plan_sha256'=>$plan['plan_sha256'],'expected_provider_inventory_digest'=>$plan['provider_inventory_digest'],'expected_registry_revision'=>6);
assert_scan(is_wp_error(MAD4B_SCP_Drive_Scan_Admin::step($input))&&0===MAD4B_SCP_Context_Authority::$writes,'native unconfirmed Apply wrote assets');
$input['confirm_complete_scan']='1';$forged=$input;$forged['expected_plan_sha256']=str_repeat('0',64);
assert_scan(is_wp_error(MAD4B_SCP_Drive_Scan_Admin::step($forged))&&0===MAD4B_SCP_Context_Authority::$writes,'native forged plan wrote assets');
$applied=MAD4B_SCP_Drive_Scan_Admin::step($input);
assert_scan(!is_wp_error($applied)&&25===$applied['count']&&1===MAD4B_SCP_Context_Authority::$writes,'exact finalized inventory did not reach original Apply');
assert_scan(is_wp_error(MAD4B_SCP_Brand_Context_Builder::source_scan_apply($input))&&1===MAD4B_SCP_Context_Authority::$writes,'post-commit registry change did not invalidate checkpoint replay');
echo "DRIVE_SCAN_PLAN_APPLY_PARITY: PASS; exact plan/registry and native confirmation\n";

echo "DRIVE_SCAN_PLAN_APPLY_PARITY: PASS\n";

// Historical sealed checkpoints must not represent legacy visual markup as text.
// Reuse the actual crypto, provider verification and readback, not a new registry.
$legacyScope=$scope;$legacyScope['checkpoint_owner']='legacy-visual-fixture';
$GLOBALS['store']=array();
$initial=$c::run($legacyScope,$root,true,'',false,$provider);
$legacyName=$c::option_name($legacyScope);
$legacySha=$digest->invoke(null,$legacyScope);
$state=$open->invoke(null,$GLOBALS['store'][$legacyName],$legacySha);
$text=['file_id'=>'text-fixture','mimeType'=>'text/plain','title'=>'Text','content_hash'=>str_repeat('a',64),'content_complete'=>true];
$svg=['file_id'=>'svg-fixture','mimeType'=>'image/svg+xml','title'=>'SVG','normalization_reason'=>'markup_local','content_hash'=>str_repeat('b',64),'content_complete'=>true];
$drawing=['file_id'=>'drawing-fixture','mimeType'=>'application/vnd.google-apps.drawing','title'=>'Drawing','normalization_reason'=>'google_drawing_svg_export','content_hash'=>str_repeat('c',64),'content_complete'=>true];
$state['assets']=[$text,$svg,$drawing];$state['queue']=[];$state['pending']=[];$state['complete']=true;
$state['completed_at']=gmdate('c');
$GLOBALS['store'][$legacyName]=$seal->invoke(null,$state,$legacySha);
$before=$GLOBALS['store'];$events=count(MAD4B_SCP_Audit::$events);$normalBefore=$normalizations;
$observed=$c::run($legacyScope,$root,true,$initial['scan_cursor'],true,$provider);
assert_scan(is_array($observed)&&$observed['inventory_complete']===true&&$observed['complete']===false,'legacy visual checkpoint falsely complete');
assert_scan($observed['assets']===[$text]&&$observed['deferred_count']===2,'legacy visual quarantine removed valid text or missed visual asset');
assert_scan($observed['deferred_files'][0]['normalization_reason']==='visual_media_extraction_required','legacy visual reason not normalized');
assert_scan($GLOBALS['store']===$before&&count(MAD4B_SCP_Audit::$events)===$events&&$normalizations===$normalBefore,'legacy checkpoint readback mutated or rescanned');
$again=$c::run($legacyScope,$root,true,$initial['scan_cursor'],true,$provider);
assert_scan($again===$observed,'legacy checkpoint readback is not idempotent');
$changed=true;
assert_scan(is_wp_error($c::run($legacyScope,$root,true,$initial['scan_cursor'],true,$provider)),'quarantine bypassed provider freshness check');
$changed=false;
// A newly normalized legacy visual is deferred in the same bounded step.
$newScope=$scope;$newScope['checkpoint_owner']='new-legacy-visual-fixture';
$visualProvider=static function($action,$data)use($svg){
 if($action==='begin')return 'fixture-token';
 if($action==='revalidate'||$action==='verify')return true;
 if($action==='list')return ['files'=>[['id'=>'svg-fixture','name'=>'SVG','mimeType'=>'image/svg+xml','parents'=>['folder-root']]],'nextPageToken'=>''];
 if($action==='normalize')return $svg;
 return new WP_Error('unexpected');
};
$first=$c::run($newScope,$root,true,'',false,$visualProvider);
$last=$c::run($newScope,$root,true,$first['scan_cursor'],false,$visualProvider);
assert_scan(is_array($last)&&$last['inventory_complete']===true&&$last['complete']===false&&$last['asset_count']===0&&$last['deferred_count']===1,'new legacy visual not deferred immediately');
$stored=$open->invoke(null,$GLOBALS['store'][$c::option_name($newScope)],$digest->invoke(null,$newScope));
assert_scan(is_array($stored)&&$stored['assets']===[]&&count($stored['deferred'])===1,'new checkpoint stored legacy visual as qualified text');
echo "DRIVE_LEGACY_VISUAL_CHECKPOINT: PASS 8 readback and normalization checks\n";

// Actual provider classifier plus encrypted checkpoint, original plan and Apply.
// Synthetic pages only: no network, live database or credentials.
require dirname(__DIR__).'/includes/class-mad4b-scp-google-drive-context.php';
$method=new ReflectionMethod('MAD4B_SCP_Google_Drive_Context','observe_scan_change_pages');if(PHP_VERSION_ID<80100)$method->setAccessible(true);
$pages=[];for($i=0;$i<18;$i++){
 $items=[];for($j=0;$j<25;$j++)$items[]=['fileId'=>'fixture-change-'.$i.'-'.$j];
 $pages['private-batch-'.$i]=['kind'=>'drive#changeList','changes'=>$items]+
  ($i===17?['newStartPageToken'=>'private-terminal']:['nextPageToken'=>'private-batch-'.($i+1)]);
}
$fetchCalls=[];$extractCalls=0;$listCalls=0;$permit=true;
$fetch=static function($token)use(&$pages,&$fetchCalls){$fetchCalls[]=$token;return $pages[$token]??new WP_Error('missing_fixture');};
$provider=static function($action,$data)use($method,$fetch,&$extractCalls,&$listCalls,&$permit){
 if($action==='begin')return 'private-batch-0';
 if($action==='revalidate')return $permit;
 if($action==='list'){++$listCalls;return ['files'=>[['id'=>'doc-one','name'=>'Doc','mimeType'=>'text/plain','parents'=>['folder-root']]],'nextPageToken'=>''];}
 if($action==='normalize'){++$extractCalls;return ['file_id'=>'doc-one','normalized_text'=>'private evidence','content_hash'=>hash('sha256','private evidence'),'content_complete'=>true];}
 if($action==='verify')return $method->invoke(null,$data['change_token'],$data,$fetch,8,($data['complete']??null)===false);
 return new WP_Error('unexpected');
};
$GLOBALS['store']=[];MAD4B_SCP_Context_Authority::$revision=6;MAD4B_SCP_Context_Authority::$writes=0;
$plan=MAD4B_SCP_Drive_Scan_Admin::step(['source_id'=>$id]);
$next=MAD4B_SCP_Brand_Context_Builder::source_scan_plan(['source_id'=>$id,'scan_cursor'=>$plan['continuation']['scan_cursor']]);
assert_scan(($next['continuation']['change_observation_pending']??null)===true
 &&($next['continuation']['observed_change_pages']??null)===8&&!$next['scan_complete']
 &&!$next['inventory_complete']&&!$next['missing_files_certified'],'native plan fails to expose pending change observation');
$expiry=$next['continuation']['expires_at'];$stored=$GLOBALS['store'];$calls=count($fetchCalls);
assert_scan($extractCalls===1&&$listCalls===1&&$calls===8,'first batch repeated extraction');
assert_scan(strpos(json_encode($stored),'private-batch-')===false&&strpos(json_encode($next),'private-batch-')===false,'pending token leaked');
$replay=MAD4B_SCP_Brand_Context_Builder::source_scan_plan(['source_id'=>$id,'scan_cursor'=>$plan['continuation']['scan_cursor']]);
assert_scan($replay===$next&&$GLOBALS['store']===$stored&&count($fetchCalls)===$calls,'pending replay repeated provider work');
$apply=['source_id'=>$id,'scan_operation'=>'apply','confirm_complete_scan'=>'1','scan_cursor'=>$next['continuation']['scan_cursor'],
 'expected_plan_sha256'=>$next['plan_sha256'],'expected_provider_inventory_digest'=>$next['provider_inventory_digest'],'expected_registry_revision'=>6];
assert_scan(is_wp_error(MAD4B_SCP_Drive_Scan_Admin::step($apply))&&MAD4B_SCP_Context_Authority::$writes===0,'pending changes admitted full apply');
$apply['scan_operation']='apply_partial';$apply['confirm_verified_subset']='1';
assert_scan(is_wp_error(MAD4B_SCP_Drive_Scan_Admin::step($apply))&&MAD4B_SCP_Context_Authority::$writes===0,'pending changes admitted partial apply');
$third=MAD4B_SCP_Brand_Context_Builder::source_scan_plan(['source_id'=>$id,'scan_cursor'=>$next['continuation']['scan_cursor']]);
assert_scan(($third['continuation']['observed_change_pages']??null)===16&&$third['continuation']['expires_at']===$expiry
 &&$extractCalls===1&&$listCalls===1&&count($fetchCalls)===16,'second batch failed to preserve original scan and expiry');
$stored=$GLOBALS['store'];$last=MAD4B_SCP_Brand_Context_Builder::source_scan_plan(['source_id'=>$id,'scan_cursor'=>$third['continuation']['scan_cursor']]);
assert_scan(is_wp_error($last)&&$last->get_error_code()==='mad4b_scan_provider_changed'
 &&($last->get_error_data()['observed_change_count']??null)===450
 &&($last->get_error_data()['observed_page_count']??null)===18,'terminal change summary lost accumulated observations');
assert_scan($GLOBALS['store']===$stored&&$extractCalls===1&&$listCalls===1&&MAD4B_SCP_Context_Authority::$writes===0,
 'terminal change failure rewrote checkpoint or reprocessed content');
echo "PASS sealed change observation: 450 changes, 18 pages, three batches, 9 integration checks\n";

// Large diagnostic inventory: actual encrypted checkpoint and CAS. No real network.
$bulkScope=$scope;$bulkScope['checkpoint_owner']='bulk-deferred-fixture';
$GLOBALS['store']=array();$bulkNormalize=0;$bulkList=0;
$bulkProvider=static function($action,$data)use(&$bulkNormalize,&$bulkList){
 if($action==='begin')return 'bulk-fixture-token';
 if($action==='revalidate'||$action==='verify')return true;
 if($action==='normalize'){++$bulkNormalize;return new WP_Error('unexpected_fetch');}
 if($action==='list'){
  ++$bulkList;$offset=$data['token']===''?0:(int)$data['token'];$files=[];
  for($i=$offset;$i<min($offset+25,525);++$i)$files[]=['id'=>'bulk-'.$i,'name'=>'Large '.$i,'mimeType'=>'application/zip','size'=>'20000000','parents'=>['folder-root']];
  return ['files'=>$files,'nextPageToken'=>$offset+25<525?(string)($offset+25):''];
 }
 return new WP_Error('unexpected');
};
$bulk=$c::run($bulkScope,$root,true,'',false,$bulkProvider);$steps=0;
while(is_array($bulk)&&!$bulk['inventory_complete']&&$steps++<250){
 $prev=$bulk;$bulk=$c::run($bulkScope,$root,true,$prev['scan_cursor'],false,$bulkProvider);
 assert_scan(is_array($bulk),'large inventory continuation failed');
 assert_scan($bulk['deferred_count']-$prev['deferred_count']<=8,'metadata step exceeded work budget');
}
assert_scan(is_array($bulk)&&$bulk['inventory_complete']&&!$bulk['complete']&&$bulk['deferred_count']===525&&$bulk['asset_count']===0,'large inventory truncated or falsely normalized');
assert_scan($bulkNormalize===0&&$bulkList===21,'oversized metadata caused fetch or duplicate listing');
assert_scan($bulk['deferred_intake_triage']['intake_routes']['archive_expansion_and_rights']===525&&$bulk['deferred_intake_triage']['automatic_approval_count']===0&&!$bulk['registry_mutation_performed'],'triage authority or count mismatch');
$triage=$c::deferred_intake_triage([['mime_type'=>'image/svg+xml'],['mime_type'=>'application/vnd.google-apps.drawing'],['mime_type'=>'image/png'],['mime_type'=>'font/woff'],['mime_type'=>'text/csv'],['mime_type'=>'application/x-msdownload'],['mime_type'=>'application/pdf']]);
assert_scan($triage['visual_count']===3&&$triage['asset_count']===7&&$triage['intake_routes']['executable_quarantine']===1&&$triage['published_count']===0,'deferred category mapping failed');
echo "PASS: 525-file sealed inventory, bounded metadata batching, non-authorizing deferred triage\n";
