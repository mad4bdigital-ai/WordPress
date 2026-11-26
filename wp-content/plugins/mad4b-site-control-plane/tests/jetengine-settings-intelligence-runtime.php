<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jetengine-settings-intelligence.php';
function jsi_check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$s=MAD4B_SCP_JetEngine_Settings_Intelligence::discover();
jsi_check(!is_wp_error($s)&&!$s['write_qualified'],'schema discovered');
$j=jet_engine();
jsi_check(count($s['modules'])===count($j->modules->get_all_modules()),'native module registry covered');
jsi_check(count($s['controls'])===8,'rendered editor bindings covered');
$n=0;$m=0;
foreach($s['controls'] as $k=>$d){
    $i=array('family'=>'settings','key'=>$k,'value'=>$d['boolean']?true:'slick','schema_sha256'=>$s['schema_sha256'],'expected_sha256'=>$s['settings_sha256']);
    $p=MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i);
    if($d['protected']){if(!is_wp_error($p))throw new RuntimeException('protected admitted');continue;}
    if(is_wp_error($p)||$p['write_qualified'])throw new RuntimeException('settings preview failed');
    ++$n;
}
foreach($s['modules'] as $k=>$d){
    $i=array('family'=>'modules','key'=>$k,'value'=>!$d['configured'],'schema_sha256'=>$s['schema_sha256'],'expected_sha256'=>$s['modules_sha256']);
    $p=MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i);
    if($d['kind']==='external'&&!$d['plugin_active']&&!$d['configured']){if(!is_wp_error($p))throw new RuntimeException('missing dependency admitted');continue;}
    if(is_wp_error($p)||!$p['changed']||!$p['requires_fresh_runtime_verification']||$p['write_qualified'])throw new RuntimeException('module preview failed');
    ++$m;
}
jsi_check($n===6,'six ordinary settings previewed');
jsi_check($m>0,'module change plans verified: '.$m);
$after=MAD4B_SCP_JetEngine_Settings_Intelligence::discover();
jsi_check($after===$s,'live option and runtime states unchanged');
$i['expected_sha256']=str_repeat('0',64);jsi_check(is_wp_error(MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i)),'stale option rejected');
$i['expected_sha256']=$s['modules_sha256'];$i['key']='fixture_unknown';jsi_check(is_wp_error(MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i)),'unknown module rejected');
$i=array('family'=>'settings','key'=>'slider_library','value'=>'fixture_unknown','schema_sha256'=>$s['schema_sha256'],'expected_sha256'=>$s['settings_sha256']);jsi_check(is_wp_error(MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i)),'invalid native option rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{jsi_check(is_wp_error(MAD4B_SCP_JetEngine_Settings_Intelligence::discover()),'anonymous denied');}finally{wp_set_current_user($uid);}
echo 'MODULE_PLANS='.$m.' SETTINGS_PLANS='.$n.PHP_EOL;
