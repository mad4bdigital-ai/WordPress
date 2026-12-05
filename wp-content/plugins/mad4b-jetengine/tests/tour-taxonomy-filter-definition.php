<?php
/** Read-only definition observations; no WordPress runtime or database. */
define('ABSPATH','/fixture/');
$GLOBALS['taxonomies']=[
 'destinations'=>(object)['public'=>true,'show_ui'=>true],
 'tour-styles'=>(object)['public'=>true,'show_ui'=>true],
 'private_field'=>(object)['public'=>false,'show_ui'=>false],
];
$GLOBALS['posts']=[];
$GLOBALS['meta']=[];
function get_object_taxonomies($type,$output){
 if($type!=='tours-and-activities'||$output!=='objects')throw new RuntimeException('unexpected registry');
 return $GLOBALS['taxonomies'];
}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
require dirname(__DIR__).'/modules/functional-modes/class-tour-preview-filter-registry.php';
$c=MAD4B_JetEngine_Tour_Preview_Filter_Registry_V1::class;
$n=0;
function check($ok,$name){global $n;if(!$ok)throw new RuntimeException($name);++$n;echo "PASS ".$name.PHP_EOL;}
function fixture($id,$meta=[],$status='publish',$post_type='jet-smart-filters'){
 $GLOBALS['posts'][$id]=(object)['post_type'=>$post_type,'post_status'=>$status];
 $GLOBALS['meta'][$id]=array_replace(['_data_source'=>'taxonomies','_filter_type'=>'checkboxes',
  '_source_taxonomy'=>'destinations','_query_var'=>'_tax_query::destinations','_terms_relational_operator'=>'OR'],$meta);
}
fixture(17);fixture(999);
$a=$c::taxonomy_filter_definition(17);$b=$c::taxonomy_filter_definition(999);
check(is_array($a)&&$a['definition']['taxonomy']==='destinations','registered native taxonomy');
check($a['definition_sha256']===$b['definition_sha256']&&$a['filter_id']!==$b['filter_id'],'definition independent of numeric IDs');
check($a['binding_verified']===false,'definition does not imply rendered binding');
fixture(999,['_terms_relational_operator'=>'AND']);$b=$c::taxonomy_filter_definition(999);
check($a['definition_sha256']===$b['definition_sha256']&&$a['observed_operator']!==$b['observed_operator'],'operator drift observable without altering identity');
fixture(999,['_source_taxonomy'=>'tour-styles','_query_var'=>'_tax_query::tour-styles']);
check($a['definition_sha256']!==$c::taxonomy_filter_definition(999)['definition_sha256'],'distinct taxonomy definition');
fixture(999,['_filter_type'=>'radio']);
check($a['definition_sha256']!==$c::taxonomy_filter_definition(999)['definition_sha256'],'distinct filter type');
fixture(999,['_query_var'=>'']);
check($a['definition_sha256']!==$c::taxonomy_filter_definition(999)['definition_sha256'],'implicit query var not equated to explicit');
fixture(999,['_query_var'=>'_tax_query::tour-styles']);
check($c::taxonomy_filter_definition(999)===null,'conflicting taxonomy query');
fixture(999,['_source_taxonomy'=>'missing','_query_var'=>'']);
check($c::taxonomy_filter_definition(999)===null,'unknown taxonomy');
fixture(999,['_source_taxonomy'=>'private_field','_query_var'=>'']);
check($c::taxonomy_filter_definition(999)===null,'nonpublic non-UI taxonomy');
fixture(999,['_data_source'=>'custom_fields']);
check($c::taxonomy_filter_definition(999)===null,'non-taxonomy filter excluded');
fixture(999,['_filter_type'=>['checkboxes']]);
check($c::taxonomy_filter_definition(999)===null,'malformed filter type');
fixture(999,['_terms_relational_operator'=>['OR']]);
check($c::taxonomy_filter_definition(999)===null,'malformed operator');
fixture(999,[],'draft');
check($c::taxonomy_filter_definition(999)===null,'draft outside observation scope');
fixture(999,[],'publish','page');
check($c::taxonomy_filter_definition(999)===null,'wrong post type');
check($c::taxonomy_filter_definition(0)===null&&$c::taxonomy_filter_definition(9999)===null,'missing identity');
echo "PASS ".$n." definition observation assertions".PHP_EOL;
