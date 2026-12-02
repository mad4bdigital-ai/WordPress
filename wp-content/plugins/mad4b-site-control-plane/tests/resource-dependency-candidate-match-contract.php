<?php
// Standalone candidate matching regression.
define('ABSPATH', __DIR__);
require __DIR__.'/../includes/class-mad4b-scp-resource-dependency-identity.php';
function row($id,$key,$state='unique_dependency_candidate',$review=false,$opaque=false,$family='query') {
 return array('family'=>$family,'local_id'=>$id,'candidate_key'=>$key,'state'=>$state,'dependency_review_required'=>$review,'opaque_dynamic_configuration'=>$opaque);
}
function check_match($label,$source,$target,$state,$id=null) {
 $result=MAD4B_SCP_Resource_Dependency_Identity::match_candidates(array('source'=>$source),$target)['source'];
 if($result['state']!==$state || $result['target_candidate_id']!==$id || $result['write_qualified'] || $result['cross_site_identity_verified']) throw new RuntimeException($label);
 echo 'PASS '.$label.PHP_EOL;
}
check_match('different local ID same candidate',row('1','a'),array(row('90','a')),'unique_semantic_candidate','90');
check_match('same ID different candidate',row('1','a'),array(row('1','b')),'no_matching_candidate');
check_match('duplicate target',row('1','a'),array(row('90','a'),row('91','a')),'ambiguous');
check_match('ambiguous source',row('1','a','ambiguous'),array(row('90','a')),'ambiguous');
check_match('missing dependency',row('1',null,'dependency_unresolved',true),array(),'source_unresolved');
check_match('target dependency review',row('1','a'),array(row('90','a','unique_dependency_candidate',true)),'target_review_required');
check_match('opaque expression',row('1','a','unique_dependency_candidate',false,true),array(row('90','a')),'source_unresolved');
check_match('family isolation',row('1','a'),array(row('90','a','unique_dependency_candidate',false,false,'relation')),'no_matching_candidate');
