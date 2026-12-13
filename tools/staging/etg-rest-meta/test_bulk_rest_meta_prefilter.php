<?php
// Standalone fixture: no WordPress, database, HTTP, or installed snippet mutation.
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
$GLOBALS['hooks'] = [];
$GLOBALS['registered'] = ['post'=>[], 'term'=>[]];
$GLOBALS['primed'] = [];
$GLOBALS['can_edit'] = false;
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function add_action($hook,$cb,$priority=10) { $GLOBALS['hooks'][$hook][$priority][]=$cb; }
function current_user_can($cap) { return $cap==='edit_posts' && $GLOBALS['can_edit']; }
function post_type_exists($type) { return isset($GLOBALS['wp_post_types'][$type]); }
function post_type_supports($type,$support) { return false; }
function add_post_type_support($type,$support) { $GLOBALS['supports'][$type]=$support; }
function register_post_meta($sub,$key,$args) { $GLOBALS['registered']['post'][$sub][$key]=$args; }
function register_term_meta($sub,$key,$args) { $GLOBALS['registered']['term'][$sub][$key]=$args; }
function update_meta_cache($kind,$ids) { $GLOBALS['primed'][$kind]=$ids; }
function get_post_meta($id,$key,$single) { return $GLOBALS['values']['post'][$id][$key]??''; }
function get_term_meta($id,$key,$single) { return $GLOBALS['values']['term'][$id][$key]??''; }
final class FixtureDB {
 public $posts='wp_posts', $postmeta='wp_postmeta', $termmeta='wp_termmeta', $term_taxonomy='wp_term_taxonomy';
 public $queries=[];
 public function prepare($sql,$args) { return [$sql,$args]; }
 public function get_results($query,$mode) {
  [$sql,$args]=$query; $this->queries[]=$query;
  check($mode===ARRAY_A && str_contains($sql,'GROUP BY') && str_contains($sql,'MIN('),'Grouped inventory required');
  $kind=str_contains($sql,'p.post_type')?'post':'term';$col=$kind==='post'?'post_type':'taxonomy';
  return array_values(array_filter($GLOBALS['rows'][$kind],fn($r)=>in_array($r[$col],$args,true)));
 }
}
function obj($public) {return (object)['public'=>$public,'show_in_rest'=>false];}
$wp_post_types=['tours-and-activities'=>obj(true),'attachment'=>obj(true),'page'=>obj(true),'hidden'=>obj(false)];
$wp_taxonomies=['destination'=>obj(true),'hidden_tax'=>obj(false)];
$wpdb=new FixtureDB();
$rows=['post'=>[
 ['post_type'=>'tours-and-activities','meta_key'=>'custom_extra_items','sample_id'=>10],
 ['post_type'=>'tours-and-activities','meta_key'=>'custom_price','sample_id'=>11],
 ['post_type'=>'tours-and-activities','meta_key'=>'_wpml_import_language_code','sample_id'=>11],
 ['post_type'=>'tours-and-activities','meta_key'=>'_edit_lock','sample_id'=>99],
 ['post_type'=>'tours-and-activities','meta_key'=>'secret_token','sample_id'=>99],
 ['post_type'=>'attachment','meta_key'=>'custom_media_label','sample_id'=>12],
 ['post_type'=>'hidden','meta_key'=>'custom_secret','sample_id'=>98],
 ],'term'=>[
 ['taxonomy'=>'destination','meta_key'=>'custom_label','sample_id'=>20],
 ['taxonomy'=>'destination','meta_key'=>'jet_related','sample_id'=>20],
 ['taxonomy'=>'destination','meta_key'=>'_private','sample_id'=>97],
 ['taxonomy'=>'hidden_tax','meta_key'=>'custom_hidden','sample_id'=>96],
 ]];
$values=['post'=>[10=>['custom_extra_items'=>['mixed']],11=>['custom_price'=>'12.5','_wpml_import_language_code'=>'en'],12=>['custom_media_label'=>'caption']],
 'term'=>[20=>['custom_label'=>'label','jet_related'=>['a','b']]]];
$are_profile = ($argv[1] ?? '') === '--are';
check($argc === 1 || ($are_profile && $argc === 3),'Expected default or --are <rendered-source>');
$source=file_get_contents($are_profile ? $argv[2] : __DIR__.'/bulk-rest-meta-exposure-v1.2.2.snippet');
check(hash('sha256',$source)===($are_profile ? 'df72b5a21acedb1ac43b2f58c822527d1023bf5db169a53c1019286361dd2f92' : '2ba0d6ebcd9d451cf81c74dc903ce17150e1fb01a77a3c7fe0cc3006a3c34d49'),'Exact candidate bytes');
eval($source);
foreach(['init','rest_api_init'] as $hook) {ksort($hooks[$hook]);foreach($hooks[$hook] as $callbacks)foreach($callbacks as $cb)$cb();}
check(count($wpdb->queries)===2,'Exactly two grouped queries');
check(array_slice($wpdb->queries[0][1],0,3)===['tours-and-activities','attachment','page'],'Public post types discovered dynamically');
check($wpdb->queries[1][1][0]==='destination','Public taxonomies discovered dynamically');
foreach ($wpdb->queries as [$sql,$args]) {
 check(str_contains($sql,'meta_key IN (') && str_contains($sql,'LEFT(') && str_contains($sql,' AND ('),'SQL prefilter applied before grouping');
 check(substr_count($sql,'%s')+substr_count($sql,'%d')===count($args),'Bound placeholder parity');
 check(in_array('custom_',$args,true)&&in_array(7,$args,true),'Literal underscore prefix, length bound');
}
check($wp_post_types['attachment']->show_in_rest && !$wp_post_types['hidden']->show_in_rest,'Public route behavior');
$extra = $registered['post']['tours-and-activities']['custom_extra_items'];
check($extra['type']===($are_profile ? 'array' : 'string'),'Site-specific legacy field contract');
if ($are_profile) check($extra['show_in_rest']['schema']['items']['type']==='string','ARE array item schema preserved');
check($registered['post']['tours-and-activities']['custom_price']['type']==='number','Numeric inference');
check($registered['post']['tours-and-activities']['_wpml_import_language_code']['type']==='string','WPML allowed key');
check($registered['post']['attachment']['custom_media_label']['type']==='string','No blanket attachment exclusion');
check(!isset($registered['post']['hidden'])&&!isset($registered['post']['tours-and-activities']['secret_token'])&&!isset($registered['post']['tours-and-activities']['_edit_lock']),'Excluded/private data stays excluded');
check($registered['post']['page']['_elementor_data']['type']==='string'&&count($registered['post']['page'])===6,'Explicit Elementor fields preserved');
check($registered['term']['destination']['jet_related']['show_in_rest']['schema']['items']['type']==='string','Array schema');
check(!isset($registered['term']['hidden_tax'])&&!isset($registered['term']['destination']['_private']),'Term restrictions');
check($primed['post']===[10,11,12]&&$primed['term']===[20],'Prime only eligible sample IDs');
foreach($registered as $types)foreach($types as $keys)foreach($keys as $args)check($args['auth_callback']==='areg_rest_meta_can_edit','Auth callback unchanged');
check(!areg_rest_meta_can_edit(),'Unauthorized editing denied');
$GLOBALS['can_edit']=true;check(areg_rest_meta_can_edit(),'Existing editor capability respected');
echo "PASS: exact candidate source, grouped discovery, eligible-only cache priming, schema and auth contract (SQL predicate and registered field assertions)\n";
