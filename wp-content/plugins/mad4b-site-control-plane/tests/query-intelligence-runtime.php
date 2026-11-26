<?php
if ( ! defined( 'ABSPATH' ) ) exit(1);
require_once dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-query-intelligence.php';
function qi_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$s=MAD4B_SCP_Query_Intelligence::discover();
qi_check(!is_wp_error($s)&&!$s['write_qualified'],'schema discovered');
$m=\Jet_Engine\Query_Builder\Manager::instance();
qi_check(count($s['types'])===count($m->editor->get_types()),'all runtime types');
$n=$d=0;
foreach($s['types'] as $type){if(empty($type['template_present']))throw new RuntimeException('template missing '.$type['id']);$n+=count($type['bindings']['query']);$d+=count($type['bindings']['dynamicQuery']);}
echo 'DIRECT_BINDINGS='.$n.' DYNAMIC_BINDINGS='.$d.PHP_EOL;
qi_check(count($s['shared_control_evidence'])===3,'shared editor evidence');
$rows=$m->data->get_raw();$ids=array();$tested=array();$nested=false;$dynamic=false;
foreach($rows as $row){
    $id=(string)$row['id'];$r=MAD4B_SCP_Query_Intelligence::read(array('query_id'=>$id));
    if(is_wp_error($r)||$r['definition_sha256']!==hash('sha256',serialize($row)))throw new RuntimeException('read mismatch');
    $ids[$id]=true;
    $type=$r['query_type'];$args=maybe_unserialize($row['args']);
    foreach(array('query'=>$type,'dynamicQuery'=>'__dynamic_'.$type) as $scope=>$root){
        foreach($s['types'][$type]['bindings'][$scope]??array() as $binding){
            if(preg_match('/password|secret|token|credential|api.key|private.key|nonce|authorization/i',$binding))continue;
            $parts=explode('.',str_replace('[]','.0',$binding));$cur=$args[$root]??array();$path=array($scope);$valid=true;
            foreach($parts as $part){$part=ctype_digit($part)?(int)$part:$part;$path[]=$part;if(!is_array($cur)||!array_key_exists($part,$cur)){$valid=false;break;}$cur=$cur[$part];}
            if(!$valid||is_array($cur)||is_object($cur))continue;
            if(isset($tested[$type])&&!(count($path)>2&&!$nested)&&!($scope==='dynamicQuery'&&!$dynamic))continue;
            $i=array('query_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'path'=>$path,'value'=>$cur);
            $p=MAD4B_SCP_Query_Intelligence::plan($i);
            if(is_wp_error($p)||$p['changed']||$p['write_qualified'])throw new RuntimeException('no-op planning failed '.$type.' '.$binding);
            $i['value']=is_bool($cur)?!$cur:'fixture_preview_only';
            $p=MAD4B_SCP_Query_Intelligence::plan($i);
            if(is_wp_error($p)||!$p['changed']||$p['native_execution_performed'])throw new RuntimeException('changed planning failed');
            $after=MAD4B_SCP_Query_Intelligence::read($i);
            if($after['definition_sha256']!==$r['definition_sha256'])throw new RuntimeException('unexpected write');
            $tested[$type]=true;if(count($path)>2)$nested=true;if($scope==='dynamicQuery')$dynamic=true;
            $last=$i;
        }
    }
}
qi_check(count($ids)===count($rows),'all stored query definitions inspected '.count($ids));
qi_check(count($tested)===count(array_filter($s['types'],static function($t){return $t['stored_count']>0;})),'all stored query types planned '.count($tested));
qi_check($nested,'nested clause preview');qi_check($dynamic,'dynamic argument preview');
$i=$last;$i['expected_sha256']=str_repeat('0',64);qi_check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($i)),'stale definition rejected');
$i=$last;$i['schema_sha256']=str_repeat('0',64);qi_check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($i)),'stale schema rejected');
$i=$last;$i['path']=array('query','not_a_native_control');qi_check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($i)),'unknown control rejected');
$i=$last;$i['value']=array('fixture');qi_check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($i)),'complex replacement not qualified');
$uid=get_current_user_id();wp_set_current_user(0);try{qi_check(is_wp_error(MAD4B_SCP_Query_Intelligence::discover()),'anonymous discovery rejected');}finally{wp_set_current_user($uid);}
