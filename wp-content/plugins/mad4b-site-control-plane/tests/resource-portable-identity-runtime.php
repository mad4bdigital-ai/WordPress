<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-portable-identity.php';
function pi_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$c='MAD4B_SCP_Resource_Portable_Identity';
$a=array('id'=>'15','slug'=>'tours','name'=>'Tours','subtype'=>'','definition_sha256'=>str_repeat('a',64));
$b=array_replace($a,array('id'=>'990','definition_sha256'=>str_repeat('b',64)));
$x=$c::project('post_type',$a);$y=$c::project('post_type',$b);
pi_check($x['candidate_key']===$y['candidate_key']&&$x['local_id']!==$y['local_id'],'portable candidate independent of local IDs and raw hashes');
pi_check(!$x['portable_identity_verified'],'candidate is not authority');
pi_check($x['candidate_key']!==$c::project('taxonomy',$a)['candidate_key'],'family separation');
pi_check($c::project('listing',$a,'en')['candidate_key']!==$c::project('listing',$a,'es')['candidate_key'],'WPML language separation');
pi_check($c::project('listing',$a,null)['candidate_key']===null,'missing language not guessed');
pi_check($c::project('query',$a)['basis']==='label_only_candidate','query names only candidates');
pi_check($c::project('query',array_replace($a,array('name'=>'')))['candidate_key']===null,'missing label unresolved');
$r=MAD4B_SCP_Resource_Registry::discover();$stats=array();$total=0;
foreach($r['families'] as $f){
    $family=$f['family'];$offset=0;$sha=null;$seen=array();
    do{
        $p=$c::inventory(array('family'=>$family,'offset'=>$offset,'limit'=>100,'snapshot_sha256'=>$sha??null));
        if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
        $sha=$p['snapshot_sha256'];$offset=$p['next_offset'];
        foreach($p['items'] as $i){if(isset($seen[$i['local_id']])||$i['portable_identity_verified'])throw new RuntimeException('invalid candidate');$seen[$i['local_id']]=true;}
    }while(null!==$offset);
    pi_check(count($seen)===$p['total']&&array_sum($p['states'])===$p['total'],'complete candidate census '.$family);
    $total+=$p['total'];$stats[$family]=array('total'=>$p['total'],'states'=>$p['states'],'basis'=>$p['basis_counts']);
}
pi_check(is_wp_error($c::inventory(array('family'=>'query','offset'=>1))),'pagination requires snapshot');
pi_check(is_wp_error($c::inventory(array('family'=>'query','snapshot_sha256'=>str_repeat('0',64)))),'stale snapshot rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{pi_check(is_wp_error($c::inventory(array('family'=>'query'))),'anonymous denied');}finally{wp_set_current_user($uid);}
echo 'TOTAL='.$total.' STATS='.wp_json_encode($stats).PHP_EOL;
echo 'PROFILE='.wp_json_encode($p['profile']).PHP_EOL;
pi_check($c::project('elementor_template',$a,'en')['candidate_key']!==$c::project('elementor_template',$a,'es')['candidate_key'],'template language-specific identity');
pi_check($c::project('elementor_template',array_replace($a,array('subtype'=>'header')),'en')['candidate_key']!==$c::project('elementor_template',array_replace($a,array('subtype'=>'footer')),'en')['candidate_key'],'template subtype-specific identity');
