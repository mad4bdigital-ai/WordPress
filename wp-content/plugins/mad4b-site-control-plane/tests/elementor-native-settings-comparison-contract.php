<?php
// Standalone comparison regression; no database or network access.
define('ABSPATH', __DIR__);
class MAD4B_SCP_Adapter_Base {}
require __DIR__ . '/../includes/adapters/class-mad4b-scp-elementor-adapter.php';
$cases = array(
 array('responsive', array('hide_mobile'=>'yes'), array('hide_mobile'=>''), array(array('setting'=>'hide_mobile','kind'=>'value_drift'))),
 array('carousel', array('autoplay'=>'yes','speed'=>5000), array('autoplay'=>'no','speed'=>3000), array(array('setting'=>'autoplay','kind'=>'value_drift'),array('setting'=>'speed','kind'=>'value_drift'))),
 array('map order', array('margin'=>array('top'=>1,'bottom'=>2)), array('margin'=>array('bottom'=>2,'top'=>1)), array()),
 array('list order', array('items'=>array(1,2)), array('items'=>array(2,1)), array(array('setting'=>'items','kind'=>'value_drift'))),
 array('missing vs null', array('a'=>null), array('b'=>null), array(array('setting'=>'a','kind'=>'source_only'),array('setting'=>'b','kind'=>'target_only'))),
 array('globals', array('__globals__'=>array('color'=>'a')), array('__globals__'=>array('color'=>'b')), array(array('setting'=>'__globals__','kind'=>'value_drift')))
);
foreach ($cases as [$name,$source,$target,$expected]) {
 if (MAD4B_SCP_Elementor_Adapter::compare_native_settings($source,$target)!==$expected) { fwrite(STDERR,'FAIL '.$name.PHP_EOL); exit(1); }
 echo 'PASS '.$name.PHP_EOL;
}
$controls = array('spacing_tablet'=>array('type'=>'dimensions','responsive'=>array('max'=>'tablet'),'condition'=>array('layout'=>'grid')), 'title'=>array('type'=>'text'));
$source = array('__dynamic__'=>array('title'=>'source-binding'));
$target = array('__globals__'=>array('title'=>'target-binding'));
$meta = MAD4B_SCP_Elementor_Adapter::describe_native_control('spacing_tablet',$controls,$source,$target);
if (!$meta['registered'] || !$meta['responsive'] || !$meta['conditional'] || $meta['type']!=='dimensions' || $meta['write_qualified']) exit(1);
echo 'PASS registered responsive conditional control'.PHP_EOL;
$meta = MAD4B_SCP_Elementor_Adapter::describe_native_control('title',$controls,$source,$target);
if (!$meta['dynamic_bound'] || !$meta['global_bound'] || $meta['authority']!=='unresolved') exit(1);
echo 'PASS source and target bindings'.PHP_EOL;
$meta = MAD4B_SCP_Elementor_Adapter::describe_native_control('unknown',array(),$source,$target);
if ($meta['registered'] || $meta['responsive']!==null || $meta['conditional']!==null || $meta['write_qualified']) exit(1);
echo 'PASS unavailable provider remains unknown'.PHP_EOL;
$registry = array('macros'=>array('query_results'),'macro_args'=>array('query_results'=>array('query_id')),'conditions'=>array('query-has-items'));
$source = array('text'=>'%query_results|16|ids%');
$target = array('text'=>'%query_results|83|ids%');
$evidence = MAD4B_SCP_Elementor_Adapter::describe_setting_references('text',$source,$target,$registry);
if ($evidence['source']['reference_count']!==1 || $evidence['target']['reference_count']!==1 || $evidence['source']['references'][0]['local_id']!=='16' || $evidence['target']['references'][0]['local_id']!=='83' || $evidence['write_qualified'] || $evidence['identity_state']!=='unresolved') exit(1);
echo 'PASS independent reference evidence'.PHP_EOL;
$evidence = MAD4B_SCP_Elementor_Adapter::describe_setting_references('conditions',array('conditions'=>array(array('jedv_condition'=>'query-has-items','query_id'=>'17'))),array(),$registry);
if ($evidence['source']['reference_count']!==1 || $evidence['target']['reference_count']!==0) exit(1);
echo 'PASS nested source-only visibility reference'.PHP_EOL;
$evidence = MAD4B_SCP_Elementor_Adapter::describe_setting_references('title',array('__dynamic__'=>array('title'=>'[elementor-tag invalid]')),array(),$registry);
if ($evidence['source']['opaque_count']!==1 || $evidence['complete_coverage']) exit(1);
echo 'PASS opaque dynamic binding remains unresolved'.PHP_EOL;
$source = array('text'=>'%query_results|16|ids%');
$target = array('text'=>'%query_results|83|ids%');
$evidence = MAD4B_SCP_Elementor_Adapter::describe_setting_references('text',$source,$target,$registry);
$matches = array('query:16'=>array('state'=>'unique_semantic_candidate','target_candidate_id'=>'83'));
$check = static function($label,$evidence,$matches,$expected) {
 $result = MAD4B_SCP_Elementor_Adapter::correlate_reference_candidates($evidence,$matches);
 if ($result['items'][0]['state']!==$expected || $result['write_qualified'] || $result['cross_site_identity_verified']) throw new RuntimeException($label);
 echo 'PASS '.$label.PHP_EOL;
};
$check('semantic candidate aligned',$evidence,$matches,'semantic_candidate_aligned');
$matches['query:16']['target_candidate_id']='84';
$check('semantic candidate differs',$evidence,$matches,'semantic_candidate_differs');
$check('missing identity evidence',$evidence,array(),'identity_evidence_missing');
$duplicate=$evidence;$duplicate['target']['references'][]=$duplicate['target']['references'][0];
$check('ambiguous reference path',$duplicate,$matches,'ambiguous_reference_path');
$missing=$evidence;$missing['target']['references']=array();
$check('missing target reference',$missing,$matches,'target_reference_missing');
$resource = static function($id,$key) { return array('family'=>'query','local_id'=>$id,'candidate_key'=>$key,'state'=>'unique_dependency_candidate','dependency_review_required'=>false,'opaque_dynamic_configuration'=>false); };
$src = array('query:16'=>$resource('16','semantic-a'));
$dst = array('query:83'=>$resource('83','semantic-a'));
$compare = static function($source,$target,$src,$dst) use ($registry) { return MAD4B_SCP_Elementor_Adapter::compare_cross_site_settings($source,$target,$src,$dst,$registry); };
$r=$compare(array('text'=>'%query_results|16|ids%'),array('text'=>'%query_results|83|ids%'),$src,$dst);
if ($r['items'][0]['reference_correlation']['items'][0]['state']!=='semantic_candidate_aligned' || $r['raw_settings_equal'] || $r['write_qualified']) throw new RuntimeException('cross site alignment');
echo 'PASS cross-site reference alignment'.PHP_EOL;
$r=$compare(array('text'=>'%query_results|16|ids%'),array('text'=>'%query_results|16|ids%'),$src,$dst+array('query:16'=>$resource('16','semantic-b')));
if (!$r['raw_settings_equal'] || $r['items'][0]['reference_correlation']['items'][0]['state']!=='semantic_candidate_differs') throw new RuntimeException('same ID drift');
echo 'PASS equal raw settings with different semantic reference'.PHP_EOL;
$r=$compare(array('title'=>'same'),array('title'=>'same'),$src,$dst);
if ($r['items'] || !$r['raw_settings_equal'] || $r['cross_site_identity_verified']) throw new RuntimeException('ordinary equality');
echo 'PASS ordinary settings equality does not attest identity'.PHP_EOL;

$classification_cases = [
    ['shared reference language', ['mad4b_reconciliation_policy'=>'shared_presentation'], [], [], true, 'shared_presentation', 'compare_presentation'],
    ['nondefault source', ['mad4b_reconciliation_policy'=>'shared_presentation'], [], [], false, 'shared_presentation', 'review'],
    ['preserve translated content', ['mad4b_reconciliation_policy'=>'translatable_content'], [], [], true, 'translatable_content', 'preserve'],
    ['preserve tenant settings', ['mad4b_reconciliation_policy'=>'site_specific_configuration'], [], [], true, 'site_specific_configuration', 'preserve'],
    ['preserve native global kit', ['type'=>'color'], ['__globals__'=>['x'=>'color-id']], [], true, 'brand_specific_configuration', 'preserve'],
    ['language specific requires mapping', ['mad4b_reconciliation_policy'=>'language_specific_reference'], [], [], true, 'language_specific_reference', 'review_mapping'],
    ['typed dynamic reference', ['type'=>'text'], [], ['source'=>['reference_count'=>1]], true, 'dynamic_resource_reference', 'review_mapping'],
    ['opaque reference blocks presentation', ['mad4b_reconciliation_policy'=>'shared_presentation'], [], ['source'=>['opaque_count'=>1]], true, 'shared_presentation', 'review'],
    ['unregistered unknown', null, [], [], true, 'unknown_control', 'review'],
    ['style type alone not authority', ['tab'=>'style','type'=>'color'], [], [], true, 'unknown_control', 'review'],
];
foreach ($classification_cases as [$label,$definition,$values,$refs,$default,$kind,$action]) {
    $controls = $definition===null ? [] : ['x'=>$definition];
    $meta = MAD4B_SCP_Elementor_Adapter::describe_native_control('x',$controls,$values,[]);
    $result = MAD4B_SCP_Elementor_Adapter::classify_reconciliation_control('x',$controls,$meta,$refs,['is_default_language'=>$default],['state'=>'resolved']);
    if ($result['classification']!==$kind || $result['recommended_action']!==$action || $result['write_qualified']!==false) throw new RuntimeException($label.': '.json_encode($result));
    echo 'PASS '.$label.PHP_EOL;
}

$scanner = 'MAD4B_SCP_Dynamic_Expression_Intelligence';
$r = $scanner::scan('[listing_grid id="83"]',['shortcodes'=>['listing_grid']]);
if ($r['opaque_count']!==1 || ($r['shortcodes']['registered:listing_grid']??0)!==1 || $r['references']) throw new RuntimeException('shortcode evidence');
echo 'PASS registered shortcode retained for review'.PHP_EOL;
$r = $scanner::scan('[unknown_provider id="83"]',[]);
if ($r['opaque_count']!==1 || ($r['shortcodes']['unregistered:unknown_provider']??0)!==1) throw new RuntimeException('unknown shortcode');
echo 'PASS unknown shortcode retained for review'.PHP_EOL;
$r = $scanner::scan('%unknown_macro|83|ids%',[]);
if ($r['opaque_count']!==1 || $r['references']) throw new RuntimeException('unknown macro');
echo 'PASS unknown parameterized macro retained'.PHP_EOL;
$r = $scanner::scan(['jedv_condition'=>'unknown-condition','query_id'=>83],[]);
if ($r['opaque_count']!==1 || $r['references']) throw new RuntimeException('unknown condition');
echo 'PASS unknown visibility condition retained'.PHP_EOL;
$targetOnly=MAD4B_SCP_Elementor_Adapter::describe_setting_references('text',[],['text'=>'%query_results|83|ids%'],$registry);
$r=MAD4B_SCP_Elementor_Adapter::correlate_reference_candidates($targetOnly,[]);
if ($r['items'][0]['state']!=='target_only_reference') throw new RuntimeException('target only');
echo 'PASS target-only reference correlation'.PHP_EOL;
$duplicate=$evidence;$duplicate['source']['references'][]=$duplicate['source']['references'][0];
$r=MAD4B_SCP_Elementor_Adapter::correlate_reference_candidates($duplicate,['query:16'=>['state'=>'unique_semantic_candidate','target_candidate_id'=>'83']]);
if ($r['items'][0]['state']!=='ambiguous_reference_path') throw new RuntimeException('source duplicate');
echo 'PASS ambiguous source reference path'.PHP_EOL;

$optionRef=static fn($id,$name,$type,$state='definition_matched')=>['family'=>'options_page','local_id'=>$id,'path'=>['title','tag_settings','option_field'],'field_name'=>$name,'field_type'=>$type,'field_state'=>$state,'storage_mode_candidate'=>'options_default'];
$optionMatches=['options_page:7'=>['state'=>'unique_semantic_candidate','target_candidate_id'=>'19']];
$optionEvidence=['source'=>['references'=>[$optionRef('7','phone','text')]],'target'=>['references'=>[$optionRef('19','phone','text')]]];
$check('option page and field candidate aligned',$optionEvidence,$optionMatches,'semantic_candidate_aligned');
$changed=$optionEvidence;$changed['target']['references'][0]=$optionRef('19','fax','text');
$check('option field name differs on matching page',$changed,$optionMatches,'option_field_name_differs');
$changed['target']['references'][0]=$optionRef('19','phone','number');
$check('option field type differs on matching page',$changed,$optionMatches,'option_field_type_differs');
$changed['target']['references'][0]=$optionRef('19','phone',null,'unresolved');
$check('unresolved target field not aligned',$changed,$optionMatches,'option_field_identity_unresolved');
$changed=$optionEvidence;unset($changed['source']['references'][0]['field_state']);
$check('older page-only evidence not treated as field match',$changed,$optionMatches,'option_field_identity_unresolved');
$changed=$optionEvidence;$changed['target']['references'][0]=$optionRef('20','phone','text');
$check('field match cannot replace page semantic identity',$changed,$optionMatches,'semantic_candidate_differs');
$r=MAD4B_SCP_Elementor_Adapter::correlate_reference_candidates($optionEvidence,$optionMatches);
if(($r['items'][0]['field_comparison']['state']??null)!=='definition_candidate_aligned'||($r['items'][0]['field_comparison']['storage_verified']??true)!==false)throw new RuntimeException('option field diagnostics');
echo 'PASS field comparison retains storage uncertainty'.PHP_EOL;

foreach(['options_default','options_separate_prefixed','options_separate_unprefixed'] as $mode){
 $pair=$optionEvidence;
 $pair['source']['references'][0]['storage_mode_candidate']=$mode;
 $pair['target']['references'][0]['storage_mode_candidate']=$mode;
 $check('same saved storage mode '.$mode,$pair,$optionMatches,'semantic_candidate_aligned');
 $r=MAD4B_SCP_Elementor_Adapter::correlate_reference_candidates($pair,$optionMatches);
 if(($r['items'][0]['field_comparison']['storage_comparison']['state']??null)!=='configuration_candidate_aligned'||$r['items'][0]['field_comparison']['storage_verified']!==false)throw new RuntimeException('storage observation is advisory');
}
$pair=$optionEvidence;
$pair['target']['references'][0]['storage_mode_candidate']='options_separate_prefixed';
$check('grouped and separate modes differ',$pair,$optionMatches,'option_storage_configuration_differs');
$pair['source']['references'][0]['storage_mode_candidate']='options_separate_unprefixed';
$check('separate prefix configuration differs',$pair,$optionMatches,'option_storage_configuration_differs');
foreach(['unresolved','external',null,[]] as $mode){
 $pair=$optionEvidence;$pair['target']['references'][0]['storage_mode_candidate']=$mode;
 $check('unknown storage configuration remains unresolved',$pair,$optionMatches,'option_storage_configuration_unresolved');
}
$pair=$optionEvidence;unset($pair['source']['references'][0]['storage_mode_candidate']);
$check('historical field-only evidence requires storage review',$pair,$optionMatches,'option_storage_configuration_unresolved');
$pair['target']['references'][0]['field_type']='number';
$check('field type mismatch remains primary',$pair,$optionMatches,'option_field_type_differs');
