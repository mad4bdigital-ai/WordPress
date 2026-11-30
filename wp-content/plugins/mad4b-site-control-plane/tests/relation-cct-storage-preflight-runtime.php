<?php
if (!defined('ABSPATH')) exit(1);
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jetengine-definition-schema.php';
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jetengine-definition-plan.php';
function rcs_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$schema=MAD4B_SCP_JetEngine_Definition_Schema::discover();
$inventory=MAD4B_SCP_JetEngine_Definition_Plan::inventory();
$ctx=MAD4B_SCP_JetEngine_Definition_Preflight::relation_editor_contract();
rcs_check(count($ctx['allowed_types'])===10&&count($ctx['disabled'])===12,'native relation editor context');
$stats=array('relations'=>0,'types'=>array(),'modes'=>array(),'registered'=>0,'edges'=>0,'metadata'=>0,'unresolved_counts'=>0,'ccts'=>0,'columns'=>0);
$last=null;
foreach($inventory['resources']['relation'] as $row){
    $i=array('resource_kind'=>'relation','resource_id'=>$row['id'],'expected_sha256'=>$row['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array('qa_storage_preview'),'settings'=>array('type'=>'text','title'=>'QA'),'include_preflight'=>true);
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($i);
    if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
    $e=$p['native_preflight']['storage']['relation_evidence'];
    $stats['relations']++;$stats['types'][$e['type']]=($stats['types'][$e['type']]??0)+1;$stats['modes'][$e['mode']]=($stats['modes'][$e['mode']]??0)+1;$stats['registered']+=(int)$e['runtime_registered'];
    foreach(array('edges','metadata') as $role){
        $n=$e['tables'][$role]['row_count']??null;
        if(is_int($n))$stats[$role]+=$n;else $stats['unresolved_counts']++;
    }
    $after=MAD4B_SCP_JetEngine_Definition_Plan::read($i);
    if($after['definition_sha256']!==$row['definition_sha256']||$p['write_qualified'])throw new RuntimeException('unexpected mutation or qualification');
    $last=$i;
}
rcs_check($stats['relations']===count($inventory['resources']['relation']),'all native relation definitions inspected');
foreach($ctx['allowed_types'] as $type){
    $i=$last;$i['settings']=array('type'=>$type,'title'=>'QA');
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($i);
    if(is_wp_error($p)||$p['write_qualified'])throw new RuntimeException('context type preview '.$type);
}
rcs_check(true,'all ten declared relation field types planned');
$i=$last;$i['settings']=array('type'=>'repeater','title'=>'QA');$p=MAD4B_SCP_JetEngine_Definition_Plan::plan($i);
rcs_check(is_wp_error($p)&&$p->get_error_code()==='jetengine_relation_type_unqualified','unsupported relation type rejected');
$i=$last;$i['settings']['width']='50%';$p=MAD4B_SCP_JetEngine_Definition_Plan::plan($i);
rcs_check(is_wp_error($p)&&$p->get_error_code()==='jetengine_relation_control_disabled','disabled relation control rejected');
foreach($inventory['resources']['content_type'] as $row){
    $i=array('resource_kind'=>'content_type','resource_id'=>$row['id'],'expected_sha256'=>$row['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array('qa_storage_preview'),'settings'=>array('type'=>'number','title'=>'QA','step_value'=>0.01),'include_preflight'=>true);
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($i);
    if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
    $s=$p['native_preflight']['storage'];
    if(!$s['ddl_possible']||$s['transactional_rollback_sufficient']||($s['projected_column_delta']['add']['qa_storage_preview']??null)!=='DECIMAL(12,2)')throw new RuntimeException('CCT migration classification');
    $stats['ccts']++;$stats['columns']+=$s['physical_column_evidence']['column_count']??0;
    $after=MAD4B_SCP_JetEngine_Definition_Plan::read($i);
    if($after['definition_sha256']!==$row['definition_sha256'])throw new RuntimeException('CCT definition changed');
}
rcs_check($stats['ccts']===count($inventory['resources']['content_type']),'all CCT storage preflights classified without writes');
echo 'STATS='.wp_json_encode($stats).PHP_EOL;
