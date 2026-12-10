<?php
/** Hermetic comparison of local refs; no selected option or release mutation. */
define('ABSPATH',__DIR__);
function add_action(...$args){}
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
require dirname(__DIR__,3).'/wp-content/mu-plugins/532-mad4b-release-source-admission.php';
$c=MAD4B_Release_Source_Admission::class;
$master=str_repeat('a',40);$other=str_repeat('b',40);
$now=time();
$raw=['contract'=>'mad4b.local-source-branch-catalog.v1','observed_at'=>$now,'observation_only'=>true,'authorizing'=>false,'branches'=>[['reference'=>'master','head'=>$master],['reference'=>'fix/old','head'=>$other]]];
$catalog=$c::validate_branch_catalog($raw,$now);
$req=['type'=>'local_integration','reference'=>'master'];
$cases=[
 ['current master',$req,$master,$catalog,'MASTER_CURRENT',$master],
 ['changed observation',$req,$other,$catalog,'MASTER_OBSERVATION_CHANGED',$master],
 ['different ref same commit',['type'=>'local_integration','reference'=>'fix/old'],$master,$catalog,'OTHER_REF_SAME_COMMIT',$master],
 ['different ref different commit',['type'=>'local_integration','reference'=>'fix/old'],$other,$catalog,'OTHER_REF_DIFFERENT_COMMIT',$master],
 ['pinned comparison',['type'=>'local_integration','reference'=>'master@'.$other],$other,$catalog,'PINNED_COMPARISON_PRESERVED',$master],
 ['unselected',[],'',$catalog,'LOCAL_MASTER_AVAILABLE_NOT_SELECTED',$master],
 ['github master',['type'=>'github_master','reference'=>''],'',$catalog,'LOCAL_MASTER_AVAILABLE_NOT_SELECTED',$master],
 ['unknown selected head',$req,'',$catalog,'AWAITING_SELECTED_HEAD',$master],
 ['stale catalog',$req,$master,$c::validate_branch_catalog($raw,$now+661),'AWAITING_MASTER_OBSERVATION',''],
 ['missing master',$req,$master,$c::validate_branch_catalog(array_replace($raw,['branches'=>[['reference'=>'fix/old','head'=>$other]]]),$now),'AWAITING_MASTER_OBSERVATION',''],
 ['invalid authority',$req,$master,$c::validate_branch_catalog(array_replace($raw,['authorizing'=>true]),$now),'AWAITING_MASTER_OBSERVATION',''],
];
foreach($cases as [$label,$selection,$head,$evidence,$state,$sha]){
    $before=$selection;
    $r=$c::master_source_observation($selection,$head,$evidence);
    if($r!==['state'=>$state,'master_head'=>$sha,'observation_only'=>true,'authorizing'=>false]||$selection!==$before)
        throw new RuntimeException($label);
    echo "PASS $label\n";
}
