#!/usr/bin/env python3
"""Execute original read-only resource comparison with synthetic profiles, no WordPress or network."""
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-resource-semantic-comparison.php'
FIXTURE = r'''<?php
define('ABSPATH', __DIR__);
if (!function_exists('array_is_list')) { function array_is_list($v) { return array_keys($v) === array_keys(array_values($v)); } }
class WP_Error { public $code; function __construct($c,$m) {$this->code=$c;} }
function is_wp_error($v) { return $v instanceof WP_Error; }
require $argv[1];
$c='MAD4B_SCP_Resource_Semantic_Comparison';
$n=0;
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);++$n;echo "PASS $label\n";}
function row($id,$slug,$basis='native_slug_candidate',$family='post_type'){
    $parts=$slug===null?array():array($slug);
    return array('family'=>$family,'local_id'=>$id,'basis'=>$basis,'identity_parts'=>$parts,'candidate_key'=>$parts?hash('sha256',serialize(array($family,$basis,$parts))):null,'definition_sha256'=>hash('sha256',$id),'portable_identity_verified'=>false);
}
function snap($site,$rows,$family='post_type'){
    $p=array('site_uuid'=>$site,'origin'=>'https://'.$site.'.invalid','environment'=>'staging','profile_digest'=>hash('sha256',$site),'enrolled'=>true);
    $native=hash('sha256',serialize($rows));
    return array('contract'=>'mad4b.resource-portable-identity.v1','family'=>$family,'profile'=>$p,'total'=>count($rows),'items'=>$rows,'next_offset'=>null,'native_snapshot_sha256'=>$native,'snapshot_sha256'=>hash('sha256',serialize(array($p,$native,$rows))));
}
function rehash($s){$s['snapshot_sha256']=hash('sha256',serialize(array($s['profile'],$s['native_snapshot_sha256'],$s['items'])));return $s;}
function denied($v,$code){return is_wp_error($v)&&$v->code===$code;}
$a=snap('a',array(row('1','tour'),row('2','rates'),row('3','only-a'),row('4',null)));
$b=snap('b',array(row('11','tour'),row('12','rates'),row('13','only-b')));
$r=$c::compare($a,$b);
check(!is_wp_error($r)&&$r['candidate_pairs']===array_intersect_key($r['candidate_pairs'],array('post_type:1'=>true,'post_type:2'=>true))&&count($r['candidate_pairs'])===2&&$r['candidate_pairs']['post_type:1']==='post_type:11','distinct IDs candidate pairing');
check($r['authorizing']===false&&$r['semantic_equivalence_verified']===false&&$r['source_target_attestation_verified']===false,'comparison cannot authorize');
check($r['counts']['source_only_review']===1&&$r['counts']['target_only_preserve']===1&&$r['source_unresolved']===array('4'),'unpaired and unresolved preserved');
check(count(array_filter($r['rows'],function($x){return $x['mutation_eligible']!==false||$x['semantic_equivalence_verified']!==false;}))===0,'all rows advisory');
$amb=$c::compare($a,snap('b',array(row('11','tour'),row('15','tour'))));
check($amb['counts']['ambiguous']===1&&empty($amb['candidate_pairs']),'ambiguous slug cannot map');
$l=$c::compare(snap('a',array(row('1','Label','label_only_candidate'))),snap('b',array(row('2','Label','label_only_candidate'))));
check($l['counts']['label_match_review']===1&&empty($l['candidate_pairs']),'label match does not map');
check(denied($c::compare($a,$a),'comparison_scope_invalid'),'same site denied');
$wrong=$b;$wrong['profile']['origin']=$a['profile']['origin'];
check(denied($c::compare($a,rehash($wrong)),'comparison_scope_invalid'),'same origin denied');
check(denied($c::compare($a,snap('b',array(),'taxonomy')),'comparison_scope_invalid'),'different family denied');
$wrong=$b;$wrong['profile']['enrolled']=false;
check(denied($c::compare($a,rehash($wrong)),'comparison_observation_incomplete'),'unenrolled profile denied');
$wrong=$b;$wrong['next_offset']=1;
check(denied($c::compare($a,$wrong),'comparison_observation_incomplete'),'partial page denied');
$wrong=$b;$wrong['snapshot_sha256']=str_repeat('0',64);
check(denied($c::compare($a,$wrong),'comparison_snapshot_mismatch'),'tampered snapshot denied');
$wrong=$b;$wrong['items'][0]['candidate_key']=str_repeat('0',64);
check(denied($c::compare($a,rehash($wrong)),'comparison_candidate_invalid'),'forged candidate denied');
$wrong=$b;$wrong['items'][0]['portable_identity_verified']=true;
check(denied($c::compare($a,rehash($wrong)),'comparison_identity_invalid'),'asserted verification denied');
check(denied($c::compare($a,snap('b',array(row('11','tour'),row('11','rates')))),'comparison_identity_invalid'),'duplicate local ID denied');
$p=$c::reference_preview(array(array('from'=>'post_type:1','to'=>'post_type:2'),array('from'=>'post_type:1','to'=>'post_type:4')),array($r));
check($p['authorizing']===false&&$p['execution_ready']===false&&$p['references'][0]['write_qualified']===false&&$p['references'][0]['state']==='candidate_rebind_review'&&$p['references'][1]['state']==='unresolved_rebind','reference preview advisory only');
check(denied($c::reference_preview(array(),array($r,$r)),'reference_mapping_conflict'),'duplicate mapping denied');
$wrong=$r;$wrong['target_profile']['site_uuid']='c';
check(denied($c::reference_preview(array(),array($r,$wrong)),'reference_scope_mismatch'),'mixed preview scope denied');
$wrong=$r;$wrong['authorizing']=true;
check(denied($c::reference_preview(array(),array($wrong)),'reference_comparison_invalid'),'authorizing comparison denied');
check($n===19,'all expected assertions reached');
echo "RESOURCE_SEMANTIC_COMPARISON_HERMETIC: PASS\n";
'''
result = subprocess.run(['php', '--', str(SOURCE)], input=FIXTURE, text=True, capture_output=True, timeout=20)
print(result.stdout, end='')
if result.returncode or 'RESOURCE_SEMANTIC_COMPARISON_HERMETIC: PASS' not in result.stdout:
    raise SystemExit(result.stderr or 'comparison regression failed')
