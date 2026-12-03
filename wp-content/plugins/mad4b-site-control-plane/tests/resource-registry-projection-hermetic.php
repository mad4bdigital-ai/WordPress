<?php
/** Pure Resource Registry projections. No WordPress bootstrap, JetEngine, DB or site writes. */
define('ABSPATH', __DIR__ . '/');
class WP_Error { private $code; public function __construct($code,$message='',$data=array()){$this->code=$code;} public function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function is_serialized($v){return is_string($v)&&('N;'===$v||(bool)preg_match('/^(?:a|O|s|i|b|d):/',$v));}
function maybe_unserialize($v){return is_serialized($v)?@unserialize($v,array('allowed_classes'=>false)):$v;}
function registry_check($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS '.$label.PHP_EOL;}
function current_user_can($cap,$id=null){return 'manage_options'===$cap||('read_post'===$cap&&in_array((int)$id,array(11,12),true));}
function get_posts($args){$GLOBALS['registry_post_query']=$args;return $GLOBALS['registry_posts']??array();}
function get_post_meta($id){return $GLOBALS['registry_meta'][$id]??array();}
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-registry.php';
$r='MAD4B_SCP_Resource_Registry';
$native=new class { public function get_raw(){return array(
 array('id'=>9,'slug'=>'tour','labels'=>serialize(array('name'=>'Tour')),'args'=>serialize(array('query_type'=>'posts','name'=>'fallback'))),
 array('id'=>10,'slug'=>'','labels'=>serialize(array('name'=>'No slug')),'args'=>serialize(array('type'=>'remote'))),
 array('id'=>11,'slug'=>'filter','labels'=>serialize(array('name'=>'Filter')),'args'=>serialize(array('object_type'=>'term'))),
 );}};
$m=new ReflectionMethod($r,'native_rows');
$rows=$m->invoke(null,$native);
registry_check(count($rows)===3&&$rows[0]['id']==='9'&&$rows[0]['slug']==='tour'&&$rows[0]['name']==='Tour'&&$rows[0]['subtype']==='posts','native provider rows project exact IDs, slug, label and subtype');
registry_check($rows[1]['subtype']==='remote'&&preg_match('/^[a-f0-9]{64}$/D',$rows[0]['definition_sha256']),'native subtype fallback and definition digest are deterministic');
$settings=new ReflectionMethod($r,'setting_rows');
$settings_rows=$settings->invoke(null,array('site_mode'=>true,'api_token'=>'secret','oauth_client_secret'=>'secret','display_limit'=>20,'private_key_path'=>'/tmp/key','nonce_cache'=>array()));
$keys=array_column($settings_rows,'id');
registry_check($keys===array('site_mode','display_limit'),'settings inventory excludes credentials, tokens, nonces and private keys');
registry_check($settings_rows[0]['definition_sha256']===null&&$settings_rows[0]['subtype']==='boolean','settings inventory exposes only key/type and never setting values/digests');

// Native post-backed family projection preserves status but removes editor lock metadata.
$GLOBALS['registry_posts']=array(
 (object)array('ID'=>11,'post_name'=>'tour-one','post_title'=>'Tour One','post_status'=>'publish','post_content'=>'<p>one</p>'),
 (object)array('ID'=>12,'post_name'=>'tour-two','post_title'=>'Tour Two','post_status'=>'draft','post_content'=>'<p>two</p>'),
);
$GLOBALS['registry_meta']=array(
 11=>array('_entry_type'=>array('listing'),'_elementor_data'=>array('{"elements":[]}'),'_elementor_template_type'=>array('header'),'_edit_lock'=>array('lock'),'_edit_last'=>array('7'),'custom'=>array('not_returned')),
 12=>array('_entry_type'=>array('component'),'_elementor_data'=>array('{}'),'_elementor_template_type'=>array('single'),'_edit_lock'=>array('lock')),
);
$posts=new ReflectionMethod($r,'posts');
$listing=$posts->invoke(null,'jet-engine-listing','listing');
registry_check(count($listing)===1&&$listing[0]['id']==='11'&&$listing[0]['status']==='publish','post-backed listing inventory respects exact entry type and native status');
registry_check(!isset($listing[0]['raw_meta'])&&!str_contains(serialize($listing),'_edit_lock')&&!str_contains(serialize($listing),'not_returned'),'post inventory does not expose raw metadata or editor locks');
$elementor=$posts->invoke(null,'elementor_library',null);
registry_check(count($elementor)===2&&$elementor[0]['subtype']==='header'&&$elementor[1]['subtype']==='single','post-backed resource subtype classification is deterministic');
registry_check($GLOBALS['registry_post_query']['post_status']===array('publish','draft','pending','private','future')&&$GLOBALS['registry_post_query']['suppress_filters']===true,'post inventory uses bounded native statuses and no public query filters');

// Mutation discovery is an observation of symbols only, never a grant or writer qualification.
$owner=new class { public function update_definition($id,$args){return true;} public function delete_definition($id){return true;} public function inspect($id){return array();} };
$mutation=new ReflectionMethod($r,'mutation_observation');
$observed=$mutation->invoke(null,array('native_mutation_owner'=>$owner,'storage'=>'native_definition_table'));
registry_check($observed['contract']==='mad4b.resource-mutation-discovery.v1'&&$observed['symbol_count']===2,'mutation observation finds only public mutation-shaped symbols');
registry_check($observed['physical_storage_verified']===false&&$observed['transactional_writer_qualified']===false&&$observed['authorizing']===false,'mutation symbol discovery cannot certify storage or writer authority');
foreach($observed['symbols'] as $symbol){registry_check(!isset($symbol['file'],$symbol['absolute_path'])&&preg_match('/^[a-f0-9]{64}$/D',$symbol['source_sha256']),'mutation observation exposes hashes/shape only, not file paths');}

echo "RESOURCE_REGISTRY_PROJECTION_HERMETIC: PASS".PHP_EOL;

// Inventory request validation must precede native provider discovery and reads.
$GLOBALS['fixture_discovery_calls']=0;
$GLOBALS['fixture_reader_calls']=0;
$GLOBALS['fixture_inventory_rows']=[
 ['id'=>'2','name'=>'second'],
 ['id'=>'1','name'=>'first'],
 ['id'=>'3','name'=>'third'],
];
function apply_filters($hook,$value,...$args){
 if($hook!=='mad4b_scp_resource_family_declarations')return $value;
 ++$GLOBALS['fixture_discovery_calls'];
 $value[]=['family'=>'fixture_inventory','provider'=>'fixture','storage'=>'native_definition_table','reader'=>static function(){
  ++$GLOBALS['fixture_reader_calls'];
  if(!empty($GLOBALS['fixture_change_on_read'])&&$GLOBALS['fixture_reader_calls']===2)$GLOBALS['fixture_inventory_rows'][0]['name']='drift';
  return $GLOBALS['fixture_inventory_rows'];
 }];
 return $value;
}
foreach([['limit'=>0],['limit'=>201],['limit'=>'2'],['offset'=>-1],['offset'=>[]]] as $bad){
 $v=$r::inventory($bad+['family'=>'fixture_inventory']);
 registry_check(is_wp_error($v)&&$v->get_error_code()==='resource_page_invalid','invalid page rejected before provider discovery');
}
registry_check($GLOBALS['fixture_discovery_calls']===0&&$GLOBALS['fixture_reader_calls']===0,'malformed page never invokes native inventory');
$v=$r::inventory(['family'=>'fixture_inventory','offset'=>1]);
registry_check(is_wp_error($v)&&$v->get_error_code()==='resource_snapshot_stale'&&$GLOBALS['fixture_discovery_calls']===0,'missing continuation snapshot refused before discovery');
$v=$r::inventory(['family'=>'fixture_inventory','offset'=>1,'snapshot_sha256'=>'invalid']);
registry_check(is_wp_error($v)&&$v->get_error_code()==='resource_snapshot_stale'&&$GLOBALS['fixture_reader_calls']===0,'malformed continuation snapshot refused before read');
$page=$r::inventory(['family'=>'fixture_inventory','limit'=>2,'snapshot_sha256'=>null]);
registry_check(array_column($page['items'],'id')===['1','2']&&$page['next_offset']===2&&$page['total']===3&&!$page['write_qualified'],'initial inventory stable and sorted');
$next=$r::inventory(['family'=>'fixture_inventory','limit'=>2,'offset'=>2,'snapshot_sha256'=>$page['snapshot_sha256']]);
registry_check(array_column($next['items'],'id')===['3']&&$next['next_offset']===null&&$next['snapshot_sha256']===$page['snapshot_sha256'],'valid continuation retains snapshot');
$GLOBALS['fixture_inventory_rows'][0]['name']='changed';
$v=$r::inventory(['family'=>'fixture_inventory','offset'=>2,'snapshot_sha256'=>$page['snapshot_sha256']]);
registry_check(is_wp_error($v)&&$v->get_error_code()==='resource_snapshot_stale','changed native inventory rejects old snapshot');
echo "RESOURCE_REGISTRY_PAGE_PREFLIGHT: PASS\n";

// Higher-level read projections reject impossible pages before scanning providers.
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-portable-identity.php';
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-reference-review.php';
$portable=MAD4B_SCP_Resource_Portable_Identity::class;
$review=MAD4B_SCP_Resource_Reference_Review::class;
$GLOBALS['fixture_discovery_calls']=0;
$GLOBALS['fixture_reader_calls']=0;
foreach([['limit'=>0],['limit'=>201],['offset'=>-1],['offset'=>1],['offset'=>1,'snapshot_sha256'=>'invalid'],['snapshot_sha256'=>[]]] as $bad){
 $v=$portable::inventory($bad+['family'=>'fixture_inventory']);
 registry_check(is_wp_error($v),'invalid portable page rejected');
}
registry_check($GLOBALS['fixture_discovery_calls']===0&&$GLOBALS['fixture_reader_calls']===0,'portable preflight avoids native discovery');
foreach([['limit'=>0],['offset'=>-1],['offset'=>1],['offset'=>1,'review_sha256'=>'invalid'],['snapshot_sha256'=>[]]] as $bad){
 $v=$review::inspect($bad);
 registry_check(is_wp_error($v),'invalid reference review page rejected');
}
registry_check($GLOBALS['fixture_discovery_calls']===0&&$GLOBALS['fixture_reader_calls']===0,'reference preflight avoids graph discovery');
$page=$portable::inventory(['family'=>'fixture_inventory','limit'=>2,'snapshot_sha256'=>null]);
registry_check(!is_wp_error($page)&&$page['total']===3&&count($page['items'])===2&&$page['next_offset']===2&&!$page['authorizing'],'portable initial page retains native census');
$next=$portable::inventory(['family'=>'fixture_inventory','limit'=>2,'offset'=>2,'snapshot_sha256'=>$page['snapshot_sha256']]);
registry_check(!is_wp_error($next)&&$next['next_offset']===null&&$next['items'][0]['local_id']==='3','portable exact snapshot continuation');
$GLOBALS['fixture_inventory_rows'][0]['name']='changed again';
registry_check(is_wp_error($portable::inventory(['family'=>'fixture_inventory','offset'=>2,'snapshot_sha256'=>$page['snapshot_sha256']])),'portable continuation detects native drift');
echo "RESOURCE_PROJECTION_PAGE_PREFLIGHT: PASS\n";

// One complete family projection must not scan all resources once per page.
$GLOBALS['fixture_inventory_rows']=array_map(static function($i){return ['id'=>(string)$i,'name'=>'Resource '.$i];},range(1,601));
$GLOBALS['fixture_reader_calls']=0;
$large=$portable::inventory(['family'=>'fixture_inventory','limit'=>200]);
registry_check(!is_wp_error($large)&&$large['total']===601&&count($large['items'])===200,'large portable census retains complete count');
registry_check($GLOBALS['fixture_reader_calls']===2,'large internal census uses two observations instead of four full scans');
$GLOBALS['fixture_reader_calls']=0;
$next=$portable::inventory(['family'=>'fixture_inventory','offset'=>200,'limit'=>200,'snapshot_sha256'=>$large['snapshot_sha256']]);
registry_check(!is_wp_error($next)&&$next['snapshot_sha256']===$large['snapshot_sha256']&&$GLOBALS['fixture_reader_calls']===2,'external continuation observes fresh source');
$GLOBALS['fixture_change_on_read']=true;
$GLOBALS['fixture_reader_calls']=0;
$changed=$portable::inventory(['family'=>'fixture_inventory','limit'=>200]);
unset($GLOBALS['fixture_change_on_read']);
registry_check(is_wp_error($changed)&&$changed->get_error_code()==='resource_snapshot_stale','drift between full observations remains rejected');
$GLOBALS['fixture_inventory_rows']=[['id'=>'1'],['id'=>'1']];
registry_check(is_wp_error($portable::inventory(['family'=>'fixture_inventory'])),'complete observation rejects duplicate IDs');
echo "RESOURCE_SHARED_DISCOVERY: PASS\n";
