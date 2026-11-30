<?php
if ( ! defined( 'ABSPATH' ) ) exit(1);
require_once dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-jetengine-definition-schema.php';
require_once dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-jetengine-definition-plan.php';
function je_plan_assert($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$inventory=MAD4B_SCP_JetEngine_Definition_Plan::inventory();
$schema=MAD4B_SCP_JetEngine_Definition_Schema::discover();
je_plan_assert(!is_wp_error($inventory)&&!is_wp_error($schema),'native providers and schema resolved');
foreach($inventory['resources'] as $kind=>$rows) {
    if(!$rows)continue;
    foreach($rows as $row){
        $actual=MAD4B_SCP_JetEngine_Definition_Plan::read(array('resource_kind'=>$kind,'resource_id'=>$row['id']));
        if(is_wp_error($actual)||$actual['definition_sha256']!==$row['definition_sha256'])throw new RuntimeException('inventory readback mismatch '.$kind);
    }
    je_plan_assert(true,'all native definitions read '.$kind.' ('.count($rows).')');
    $id=$rows[0]['id'];
    $r=MAD4B_SCP_JetEngine_Definition_Plan::read(array('resource_kind'=>$kind,'resource_id'=>$id));
    je_plan_assert(!is_wp_error($r)&&$r['definition_sha256']===$rows[0]['definition_sha256'],'exact native read '.$kind.' ('.count($rows).')');
    $input=array('resource_kind'=>$kind,'resource_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array('qa_dynamic_candidate_8261'),'settings'=>array('type'=>'text','title'=>'QA candidate'));
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);
    je_plan_assert(!is_wp_error($p)&&$p['changed']&&!$p['write_qualified'],'native plan '.$kind);
    $after=MAD4B_SCP_JetEngine_Definition_Plan::read($input);
    je_plan_assert(!is_wp_error($after)&&$after['definition_sha256']===$r['definition_sha256'],'no write '.$kind);
}
$r=MAD4B_SCP_JetEngine_Definition_Plan::read(array('resource_kind'=>'post_type','resource_id'=>$inventory['resources']['post_type'][0]['id']));
$i=array('resource_kind'=>'post_type','resource_id'=>$r['resource_id'],'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array('qa_dynamic_candidate_8261'),'settings'=>array('title'=>'QA candidate','type'=>'text'));
foreach($schema['field_types'] as $type) {
    $i['settings']['type']=$type['value'];
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($i);
    je_plan_assert(!is_wp_error($p)&&$p['changed']&&$p['candidate_preserves_other_fields']&&!$p['write_qualified'],'generic plan '.$type['value']);
}
$i['expected_sha256']=str_repeat('0',64);
je_plan_assert(is_wp_error(MAD4B_SCP_JetEngine_Definition_Plan::plan($i)),'stale definition rejected');
$i['expected_sha256']=$r['definition_sha256'];
$i['settings']['type']='qa_unknown_type';
je_plan_assert(is_wp_error(MAD4B_SCP_JetEngine_Definition_Plan::plan($i)),'unregistered type rejected');
$i['settings']['type']='text';
$i['settings']['id']=987;
je_plan_assert(is_wp_error(MAD4B_SCP_JetEngine_Definition_Plan::plan($i)),'identity override rejected');

$i['settings']=array('type'=>'select','title'=>'QA','options_source'=>'qa_unknown_source');
je_plan_assert(is_wp_error(MAD4B_SCP_JetEngine_Definition_Plan::plan($i)),'unregistered option source rejected');
$nested_tested=false;
foreach($inventory['resources']['meta_box'] as $box){
    $r=MAD4B_SCP_JetEngine_Definition_Plan::read(array('resource_kind'=>'meta_box','resource_id'=>$box['id']));
    foreach($r['fields'] as $f){
        if(($f['type']??'')!=='repeater'||empty($f['repeater-fields']))continue;
        foreach($f['repeater-fields'] as $child){
            if(!in_array($child['type']??'',array_column($schema['repeater_types'],'value'),true))continue;
            $input=array('resource_kind'=>'meta_box','resource_id'=>$box['id'],'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array($f['name'],$child['name']),'settings'=>array('title'=>'QA changed label'));
            $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);
            je_plan_assert(!is_wp_error($p)&&$p['action']==='patch'&&$p['candidate_preserves_other_fields'],'nested patch preserves siblings and parent');
            $after=MAD4B_SCP_JetEngine_Definition_Plan::read($input);
            je_plan_assert($after['definition_sha256']===$r['definition_sha256'],'nested preview does not write');
            $nested_tested=true;break 3;
        }
    }
}
je_plan_assert($nested_tested,'real nested field exercised');
