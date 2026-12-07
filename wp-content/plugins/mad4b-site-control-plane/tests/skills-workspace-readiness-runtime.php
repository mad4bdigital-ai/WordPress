<?php
/* Hermetic behavioral coverage: local authoring is independent of managed catalog readiness. */
define('ABSPATH', __DIR__.'/');
require_once __DIR__.'/../includes/class-mad4b-scp-skills-admin-ui.php';
$cases = [
 [['editor_enabled'=>true,'storage_writable'=>true,'catalog_enabled'=>false],[], 'ready','not_enabled'],
 [['editor_enabled'=>true,'storage_writable'=>false,'catalog_enabled'=>true],['ready'=>false], 'storage_unavailable','verification_required'],
 [['editor_enabled'=>false,'storage_writable'=>true,'catalog_enabled'=>true],['ready'=>true,'build_identity_current'=>true], 'disabled','verified'],
 [['editor_enabled'=>true,'storage_writable'=>true,'catalog_enabled'=>true],['ready'=>true,'build_identity_current'=>false], 'ready','verification_required'],
];
foreach ($cases as [$status,$certificate,$local,$managed]) {
 $result=MAD4B_SCP_Skills_Admin_UI::workspace_readiness($status,$certificate);
 if($result['local_authoring']!==$local||$result['managed_catalog']!==$managed||$result['authorizing']!==false)throw new RuntimeException('Skills workspace policy regression');
}
echo "PASS Skills workspace independent runtime (4 cases)\n";

/* Exercise the real page-to-provider dispatch before unrelated page rendering. */
class FixturePageStop extends RuntimeException {}
class WP_Error { public function __construct($code,$message='') {} }
function is_wp_error($v) { return $v instanceof WP_Error; }
function current_user_can($cap) { return $cap==='manage_options' && $GLOBALS['fixture_admin']; }
function esc_html__($s,$domain='') { return $s; }
function wp_die($message) { throw new FixturePageStop('denied'); }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_-]/','',strtolower($s)); }
function sanitize_text_field($s) { return trim($s); }
function wp_unslash($s) { return $s; }
function check_admin_referer($action,$name) {
 if ($action!=='external_skill_sources'||$name!=='external_skill_sources_nonce'||($_POST[$name]??'')!=='fixture-valid') throw new FixturePageStop('nonce');
}
function get_option($key,$default=false) {
 if ($key!==SCP_External_Skill_Sources::OPTION) throw new RuntimeException('Unexpected option read');
 return $GLOBALS['fixture_sources'];
}
function update_option($key,$value,$autoload=false) {
 if ($key!==SCP_External_Skill_Sources::OPTION) throw new RuntimeException('Unexpected option write');
 $GLOBALS['fixture_sources']=$value;
 ++$GLOBALS['fixture_writes'];
 return true;
}
class MAD4B_SCP_Admin_Experience {
 public static function request_string($input,$key) { return is_string($input[$key]??null)?$input[$key]:''; }
}
class MAD4B_SCP_Skill_Registry {
 public static function status() { throw new FixturePageStop('render'); }
}
require_once __DIR__.'/../includes/class-external-skill-sources.php';
$GLOBALS['fixture_sources']=[]; $GLOBALS['fixture_writes']=0;
function dispatch_source_fixture($post,$admin,$stop,$writes) {
 $_POST=$post; $GLOBALS['fixture_admin']=$admin;
 try { MAD4B_SCP_Skills_Admin_UI::render_page(); }
 catch (FixturePageStop $e) {
  if ($e->getMessage()!==$stop||$GLOBALS['fixture_writes']!==$writes) throw new RuntimeException('Unexpected page dispatch outcome: '.$e->getMessage());
  return;
 }
 throw new RuntimeException('Page dispatch did not reach expected boundary');
}
$add=['mad4b_skill_action'=>'source_add','source_repository'=>'fixture/project','source_ref'=>'main','external_skill_sources_nonce'=>'fixture-valid'];
dispatch_source_fixture($add,false,'denied',0);
$bad=$add; unset($bad['external_skill_sources_nonce']);
dispatch_source_fixture($bad,true,'nonce',0);
dispatch_source_fixture($add,true,'render',1);
$sources=SCP_External_Skill_Sources::sources();
if (count($sources)!==1||$sources[0]['repository']!=='fixture/project') throw new RuntimeException('Source add was not delegated');
$remove=['mad4b_skill_action'=>'source_remove','source_id'=>$sources[0]['id'],'external_skill_sources_nonce'=>'fixture-valid'];
dispatch_source_fixture($remove,false,'denied',1);
$bad=$remove; unset($bad['external_skill_sources_nonce']);
dispatch_source_fixture($bad,true,'nonce',1);
dispatch_source_fixture($remove,true,'render',2);
if (SCP_External_Skill_Sources::sources()!==[]) throw new RuntimeException('Source removal was not delegated');
unset($_POST);
echo "PASS Skills admin source dispatch (6 cases)\n";
