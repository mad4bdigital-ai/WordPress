<?php
/**
 * Original MAD4B Presentation Integrity scan and browser evidence ingestion.
 * Hermetic: no frontend fetch, theme override, SQL mutation or Elementor save.
 */
define('ABSPATH', __DIR__.'/');
define('ARRAY_A', 'ARRAY_A');
define('WP_CLI', true);
define('WP_CONTENT_DIR', '/tmp/mad4b-isolated-wp-content');
$presentation_test_mu_dir = sys_get_temp_dir().'/mad4b-presentation-integrity-'.getmypid();
$presentation_test_fx_dir = $presentation_test_mu_dir.'/currency-data';
$presentation_test_fx_file = $presentation_test_fx_dir.'/public-rates.json';
if (!is_dir($presentation_test_fx_dir) && !mkdir($presentation_test_fx_dir, 0777, true) && !is_dir($presentation_test_fx_dir)) {
 throw new RuntimeException('PRESENTATION_INTEGRITY: could not create isolated FX fixture');
}
if (file_put_contents($presentation_test_fx_file, json_encode([
 'base'=>'USD','rates'=>['EUR'=>0.9],'fetched_at'=>gmdate('c'),'source'=>'hermetic-fixture'
])) === false) {
 throw new RuntimeException('PRESENTATION_INTEGRITY: could not write isolated FX fixture');
}
define('WPMU_PLUGIN_DIR', $presentation_test_mu_dir);
register_shutdown_function(static function() use ($presentation_test_fx_file, $presentation_test_fx_dir, $presentation_test_mu_dir) {
 if (is_file($presentation_test_fx_file)) @unlink($presentation_test_fx_file);
 if (is_dir($presentation_test_fx_dir)) @rmdir($presentation_test_fx_dir);
 if (is_dir($presentation_test_mu_dir)) @rmdir($presentation_test_mu_dir);
});
$GLOBALS['presentation_test_rows'] = [];
$GLOBALS['presentation_test_error'] = '';
$GLOBALS['presentation_test_reads'] = 0;
$GLOBALS['presentation_test_writes'] = 0;
$GLOBALS['wp_filter'] = [];
class TestPresentationDB {
 public $posts='wp_posts', $postmeta='wp_postmeta', $last_error='';
 public function get_var($sql){
  if (strpos($sql,'COUNT(*)') === false) throw new RuntimeException('Unexpected scan query');
  return 0;
 }
 public function prepare($sql,...$args){return $sql;}
 public function get_results($sql,$type=null){
  ++$GLOBALS['presentation_test_reads'];$this->last_error=$GLOBALS['presentation_test_error'];
  if ($this->last_error !== '') return [];
  if (strpos($sql, "p.post_status IN ('publish','private','draft')") !== false
      || strpos($sql, 'p.ID>%d AND p.post_status NOT IN') !== false) {
   return $GLOBALS['presentation_test_rows'];
  }
  return [];
 }
}
$GLOBALS['wpdb'] = new TestPresentationDB();
$GLOBALS['presentation_test_options']=[];
class WP_CLI {
 public static function add_command($name,$cb){}
 public static function line($text){$GLOBALS['presentation_test_cli_lines'][]=$text;}
 public static function error($text,$stop=true){throw new RuntimeException('WP_CLI_ERROR: '.$text);}
}
function get_option($name,$default=null){
 return $GLOBALS['presentation_test_options'][$name]??$default;
}
function update_option($name,$value,$autoload=false){
 ++$GLOBALS['presentation_test_writes'];
 $GLOBALS['presentation_test_options'][$name]=$value;
 return true;
}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function wp_next_scheduled($hook){return time()+300;}
function get_locale(){return 'en_US';}
function home_url($p='/'){return 'https://tours.example.invalid'.$p;}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function get_current_blog_id(){return 1;}
function p_check($ok,$msg){if(!$ok)throw new RuntimeException('PRESENTATION_INTEGRITY: '.$msg);}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
$c='MAD4B_SCP_Presentation_Integrity_V1';
$field = static function($id,$settings){return [
 'id'=>$id, 'widgetType'=>'jet-listing-dynamic-field','settings'=>$settings,'elements'=>[]
];};
$nodes=[
 ['id'=>'container','elements'=>[
  $field('fieldhidden',['dynamic_field_source'=>'query_var','hide_if_empty'=>'yes',
   'dynamic_field_var_name'=>'','field_fallback'=>'[jet-query-count]']),
  $field('fieldmissing',['dynamic_field_source'=>'query_var','hide_if_empty'=>false,
   'dynamic_field_var_name'=>'']),
  $field('fieldlegacy',['dynamic_field_source'=>'query_var','hide_if_empty'=>false,
   'dynamic_field_var_name'=>'','field_fallback'=>'Legacy authored value'])
 ]]
];
$GLOBALS['presentation_test_rows']=[
 ['ID'=>11,'post_type'=>'elementor_library','post_status'=>'publish','elementor_data'=>json_encode($nodes)],
 ['ID'=>12,'post_type'=>'elementor_library','post_status'=>'draft','elementor_data'=>json_encode($nodes)]
];
$r=$c::discover();
p_check($r['complete']===true && $c::covered()===true,'Registered scan must succeed');
p_check($r['counts']['templates']===2 && $r['counts']['dynamic_fields']===6
 && $r['counts']['unreachable_fallback']===2
 && $r['counts']['unbound_empty_fields']===2
 && $r['counts']['intentional_fallback_candidates']===2,
 'Only native JetEngine Dynamic Field source, hide and fallback conditions are classified');
p_check(count($r['issues'])===2 && $r['issues'][0]['severity']==='high'
 && $r['issues'][1]['severity']==='medium',
 'Draft-only findings must not become published issues');
foreach($r['issues'] as $issue)
 p_check($issue['remediation_policy']==='review_original_elementor_design_no_implicit_mutation',
  'Original Elementor visual design remains owner; no automatic CSS repair');
$GLOBALS['presentation_test_rows'] = [
 ['ID'=>14,'post_type'=>'elementor_library','post_status'=>'publish','elementor_data'=>'{invalid']
];
$invalid=$c::discover();
p_check($invalid['complete']===false && $c::covered()===false
 && $invalid['reason']==='elementor_template_invalid_json' && !$invalid['issues'],
 'Malformed Elementor native JSON must fail closed, never certify coverage');
$GLOBALS['presentation_test_rows'] = [];
$GLOBALS['presentation_test_error'] = 'WordPress database failed';
$dbfail=$c::discover();
p_check($dbfail['complete']===false && $dbfail['reason']==='template_inventory_unavailable',
 'Unavailable database inventory is not an empty, complete scan');
p_check($GLOBALS['presentation_test_writes']===0 && $GLOBALS['presentation_test_reads']===6,
 'Native audit may read only; no template, plugin, cache or authorization mutation');
$GLOBALS['presentation_test_error']='';
$GLOBALS['presentation_test_rows']=[];
$c::cli([],[]);
p_check($GLOBALS['presentation_test_writes']===0,
 'Default WordPress CLI presentation audit is read-only, no snapshot by default');
$c::cli([],['persist'=>true]);
p_check($GLOBALS['presentation_test_writes']===1
 && isset($GLOBALS['presentation_test_options']['mad4b_presentation_integrity_last_audit_v1']),
 'Only explicit CLI persist choice may save a presentation readiness report');
p_check($c::browser_covered()===false,
 'Missing live Browser audit must not be reported as observed visual coverage');
echo "PRESENTATION_INTEGRITY: PASS JetEngine, drafts, invalid templates, CLI opt-in, no implicit writes\n";
echo "PRESENTATION_INTEGRITY: PASS\n";

// The existing CLI regression must never treat frontend hook absence as failure.
$beforeWrites=$GLOBALS['presentation_test_writes'];
$r=$c::translation_readiness();
p_check($r['state']==='not_applicable','optional provider absent');
define('ICL_SITEPRESS_VERSION','fixture');
define('ELEMENTOR_PRO_VERSION','fixture');
class FixtureTranslationReadinessWPML {
 public $setup=false,$active=['es'=>[],'en'=>[]],$translatable=true;
 function is_setup_complete(){return $this->setup;}
 function get_active_languages(){return $this->active;}
 function get_default_language(){return 'en';}
 function is_translated_post_type($type){return $type==='elementor_library'&&$this->translatable;}
}
$sitepress=new FixtureTranslationReadinessWPML;
function did_action($h){return 1;}
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function wp_doing_cron(){return false;}
function has_filter($h){return false;}
p_check($c::translation_readiness()['state']==='provider_inventory_unavailable','incomplete provider setup');
$sitepress->setup=true;$sitepress->active=['en'=>[]];
p_check($c::translation_readiness()['state']==='not_applicable','single language');
$sitepress->active=['es'=>[],'en'=>[]];
p_check($c::translation_readiness()['findings']===['wpml_string_translation_not_loaded'],'missing string translation identified');
define('WPML_ST_VERSION','fixture');
$sitepress->translatable=false;
p_check($c::translation_readiness()['findings']===['elementor_library_not_translatable'],'template translation disabled');
$sitepress->translatable=true;
$r=$c::translation_readiness();
p_check($r['state']==='frontend_verification_required'&&!$r['frontend_context']&&!$r['findings'],'CLI cannot assert frontend hook failure');
p_check(!$r['authorizing']&&!$r['runtime_selection_verified'],'provider signals cannot authorize or certify');
p_check($c::discover()['translation_readiness']===$r&&$GLOBALS['presentation_test_writes']===$beforeWrites,'read-only discovery exposes provider readiness');
echo "TRANSLATION_READINESS_REGRESSION_PASS 8\n";

$inventory=$c::document_components(11,[
 ['id'=>'parent','elType'=>'container','settings'=>['private_value'=>'not_exported'],'elements'=>[
   ['id'=>'same','widgetType'=>'future-registered-widget'],
   ['id'=>'same','widgetType'=>'another-widget'],
 ]]
]);
p_check($inventory['complete']&&count($inventory['components'])===3,'Generic container and arbitrary widgets discovered');
[$parent,$first,$second]=$inventory['components'];
p_check($first['component_key']!==$second['component_key']&&$first['parent_key']===$parent['component_key']&&$second['parent_key']===$parent['component_key'],'Repeated IDs remain separate and parent-linked');
p_check(!str_contains(json_encode($inventory),'not_exported'),'Settings values must not appear in inventory');
p_check(!$c::document_components(11,[['id'=>'invalid']])['complete'],'Unsupported malformed element remains incomplete');
function get_post_meta($id,$key,$single){return $GLOBALS['presentation_document_data'][$id]??'';}
$GLOBALS['presentation_document_data']=[11=>json_encode([['id'=>'x','elType'=>'container']]),12=>'{invalid'];
$GLOBALS['presentation_test_rows']=[['ID'=>11,'post_type'=>'page','post_status'=>'publish'],['ID'=>12,'post_type'=>'custom','post_status'=>'publish']];
$page=$c::component_inventory(0,1);
p_check($page['complete']&&!$page['exhausted']&&$page['next_cursor']===11&&$page['documents'][0]['post_type']==='page','Native documents include ordinary pages with explicit continuation');
$page=$c::component_inventory(0,2);
p_check(!$page['complete']&&$page['exhausted']&&count($page['documents'])===2,'Malformed document prevents complete inventory');
echo "PRESENTATION_COMPONENT_INVENTORY: PASS generic discovery, nesting, repeat identity, pagination, invalid documents\n";
