<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-glossary-store-intelligence.php';
function gsi_check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$s=MAD4B_SCP_Glossary_Store_Intelligence::discover();
gsi_check(!is_wp_error($s)&&!$s['write_qualified'],'native registry discovered');
$total=0;$options=0;$last=null;
foreach($s['families'] as $family=>$desc){
    $d=MAD4B_SCP_Glossary_Store_Intelligence::provider($family);
    $rows=$d->get_raw();
    foreach($rows as $row){
        $i=array('family'=>$family,'id'=>(string)$row['id']);
        $r=MAD4B_SCP_Glossary_Store_Intelligence::read($i);
        if(is_wp_error($r)||$r['definition_sha256']!==hash('sha256',serialize($row)))throw new RuntimeException('definition mismatch');
        $total++;$options+=$r['option_count'];
        $i+=array('expected_sha256'=>$r['definition_sha256'],'mode'=>'name','value'=>'Fixture preview');
        $p=MAD4B_SCP_Glossary_Store_Intelligence::plan($i);
        if(is_wp_error($p)||!$p['changed']||$p['write_qualified'])throw new RuntimeException('preview failed');
        $after=MAD4B_SCP_Glossary_Store_Intelligence::read($i);
        if($after['definition_sha256']!==$r['definition_sha256'])throw new RuntimeException('unexpected mutation');
        $last=$i;
    }
    gsi_check(count($rows)===$desc['definition_count'],'all '.$family.' definitions read and previewed');
}
gsi_check(is_array($last),'preview sample available');
$i=$last;$i['expected_sha256']=str_repeat('0',64);gsi_check(is_wp_error(MAD4B_SCP_Glossary_Store_Intelligence::plan($i)),'stale rejected');
$i=$last;$i['mode']='type';gsi_check(is_wp_error(MAD4B_SCP_Glossary_Store_Intelligence::plan($i)),'storage migration not admitted');
$uid=get_current_user_id();wp_set_current_user(0);try{gsi_check(is_wp_error(MAD4B_SCP_Glossary_Store_Intelligence::discover()),'anonymous denied');}finally{wp_set_current_user($uid);}
echo 'TOTAL='.$total.' OPTIONS='.$options.PHP_EOL;
