<?php
if ( ! defined( 'ABSPATH' ) ) exit(1);
require_once dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-jetengine-definition-schema.php';
require_once dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-jetengine-definition-plan.php';
function je_preflight_assert($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$i=MAD4B_SCP_JetEngine_Definition_Plan::inventory();
$s=MAD4B_SCP_JetEngine_Definition_Schema::discover();
je_preflight_assert(!is_wp_error($i)&&!is_wp_error($s),'native inventory and schema resolved');
$total=$verified=$blocked=0;
foreach($i['resources'] as $kind=>$rows){
    $ok=0;$unmatched=0;
    foreach($rows as $r){
        $input=array('resource_kind'=>$kind,'resource_id'=>$r['id'],'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'field_path'=>array('qa_dynamic_preflight_8261'),'settings'=>array('type'=>'number','title'=>'QA','step_value'=>0.01),'include_preflight'=>true);
        $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);
        if(is_wp_error($p))throw new RuntimeException('plan '.$kind.' '.$p->get_error_code());
        $f=$p['native_preflight'];
        if(!$f['payload_ready']||!$f['payload_sha256']||!$f['endpoint_callback_sha256']||$f['write_qualified'])throw new RuntimeException('preflight contract '.$kind);
        if($f['rest_route_verified']){$ok++;$verified++;}
        elseif(!$f['native_id_matches_route']&&in_array('native_route_identity_unmatched',$f['blockers'],true)){$unmatched++;$blocked++;}
        else throw new RuntimeException('unexpected route blocker '.$kind);
        if($kind==='content_type'){
            if(($f['storage']['projected_column_delta']['add']['qa_dynamic_preflight_8261']??'')!=='DECIMAL(12,2)'||!$f['storage']['review_required'])throw new RuntimeException('CCT decimal projection missing');
        }
        $after=MAD4B_SCP_JetEngine_Definition_Plan::read($input);
        if(is_wp_error($after)||$after['definition_sha256']!==$r['definition_sha256'])throw new RuntimeException('definition changed during preflight');
        $total++;
    }
    je_preflight_assert($ok+$unmatched===count($rows),'all '.$kind.' preflights: '.count($rows).', verified routes '.$ok.', unmatched '.$unmatched);
}
je_preflight_assert($total===$verified+$blocked,'all resources classified: '.$total);
if(!empty($i['resources']['content_type'])){
    $r=$i['resources']['content_type'][0];
    $input=array('resource_kind'=>'content_type','resource_id'=>$r['id'],'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'field_path'=>array('qa_dynamic_preflight_8261'),'settings'=>array('type'=>'number','title'=>'QA','step_value'=>1),'include_preflight'=>true);
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);
    je_preflight_assert(!is_wp_error($p)&&($p['native_preflight']['storage']['projected_column_delta']['add']['qa_dynamic_preflight_8261']??'')==='BIGINT','integer column projection');
    $input['settings']=array('type'=>'media','title'=>'QA','value_format'=>'url');
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);
    je_preflight_assert(!is_wp_error($p)&&($p['native_preflight']['storage']['projected_column_delta']['add']['qa_dynamic_preflight_8261']??'')==='TEXT','media URL column projection');
}
