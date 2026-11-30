<?php
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
require_once dirname(__DIR__).'/includes/class-mad4b-scp-cache-event-contract.php';
function cec_check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$c='MAD4B_SCP_Cache_Event_Contract';
$e=$c::observe('updated_post_meta',array(10,21,'rows','fixture private value'),array('owner_slug'=>'fixture'));
cec_check($e['kind']==='post_meta'&&$e['object_id']==='21'&&!str_contains(serialize($e),'fixture private value'),'metadata event has identity not value');
cec_check(is_wp_error($c::observe('updated_post_meta',array(10,21,'rows'))),'missing owner rejected');
cec_check(is_wp_error($c::observe('updated_post_meta',array(10,-1,'rows'),array('owner_slug'=>'fixture'))),'invalid identity rejected');
$t=$c::observe('set_object_terms',array(21,array(2),array(3),'category',false,array(4)));
cec_check($t['kind']==='taxonomy'&&$t['key']==='category'&&$t['operation']==='assign','taxonomy assignment');
$t=$c::observe('edited_term',array(2,3,'category'));
cec_check($t['operation']==='update'&&$t['object_id']==='2','term edit');
$r=$c::observe('jet-engine/relation/update-all-meta/after',array(21,22,array('secret'=>'not emitted')),array('relation_id'=>4));
cec_check($r['kind']==='relation'&&$r['key']==='4'&&$r['parent_id']==='21'&&!str_contains(serialize($r),'not emitted'),'relation meta event identity only');
$x=$c::observe('jet-engine/custom-content-types/created-item/fixture',array(array('_ID'=>null),7));
cec_check($x['operation']==='create'&&$x['object_id']==='7','native CCT create ID argument');
$x=$c::observe('jet-engine/custom-content-types/updated-item/fixture',array(array('_ID'=>7,'secret'=>'not emitted'),array()));
cec_check($x['possible_create_duplicate']&&!str_contains(serialize($x),'not emitted'),'CCT update may duplicate create');
$x=$c::observe('jet-engine/custom-content-types/delete-item/fixture',array(7,array('_ID'=>7)));
cec_check($x['operation']==='delete'&&$x['object_id']==='7','CCT deletion ID');
cec_check(is_wp_error($c::observe('jet-engine/custom-content-types/update-item/fixture',array(array('_ID'=>7)))),'before-write event excluded');
$idx=MAD4B_SCP_Query_Cache_Source_Resolution::index(array('post_type'=>array(array('id'=>'1','slug'=>'fixture','meta_fields'=>serialize(array(array('name'=>'rows','type'=>'repeater')))))),array());
$items=array(array('id'=>'1','cache_configured'=>true,'dependencies'=>array(array('kind'=>'post_meta','key'=>'rows'))),array('id'=>'2','cache_configured'=>true,'dependencies'=>array(array('kind'=>'repeater_source_candidate','key'=>'fixture::rows'))),array('id'=>'3','cache_configured'=>true,'dependencies'=>array(array('kind'=>'repeater_source_candidate','key'=>'another::rows'))),array('id'=>'4','cache_configured'=>false,'dependencies'=>array(array('kind'=>'query','key'=>'2'))),array('id'=>'5','cache_configured'=>true,'dependencies'=>array(array('kind'=>'query','key'=>'4'))));
$p=$c::preview($e,$items,$idx);
cec_check($p['observed_query_ids']===array('1','2','4','5'),'owner match plus broad predicate and transitive dependencies');
cec_check($p['configured_cached_query_ids']===array('1','2','5'),'cached candidates only');
cec_check(!$p['commit_verified']&&!$p['coverage_complete']&&!$p['authorizing'],'observation never confirms commit or authorizes invalidation');
echo 'EVENT_CONTRACT=PASS'.PHP_EOL;
