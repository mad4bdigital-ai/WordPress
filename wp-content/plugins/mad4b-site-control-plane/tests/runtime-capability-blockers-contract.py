#!/usr/bin/env python3
from pathlib import Path
s=(Path(__file__).resolve().parents[1]/"includes/class-mad4b-scp-runtime-convergence.php").read_text()
for line in ("'capability_blockers' => $capability_blockers", "'capability_diagnostics_only' => true", "'required_blockers' => $required_blockers", "'authority_binding' === $phase_name", "'managed_skills' === $phase_name", "'deployment' === $phase_name"):
 assert line in s,line
assert "'ready' => empty( $required_blockers )" in s
print("runtime-capability-blockers-contract: PASS")

# Run actual PHP projection and historical classifier, not only source tokens.
import subprocess
php = r"""<?php
define('ABSPATH', '/fixture/');
function add_action(...$args) {}
function sanitize_text_field($value) { return $value; }
require $argv[1];
function check($condition, $label) { if (!$condition) { fwrite(STDERR, $label); exit(1); } }
$c = 'MAD4B_SCP_Runtime_Convergence';
$triple = array('deployment:unknown', 'managed_skills:pending', 'authority_binding:owner_gate');
$p = $c::capability_blocker_projection($triple, true);
check($p['read'] === array(), 'read independence');
check($p['release'] === $triple && $p['write'] === $triple, 'no mutation/release widening');
check(count($p['managed_skills']) === 2, 'skills dependencies');
foreach ($c::capability_blocker_projection(array(), false) as $items) check(count($items)>0, 'invalid graph');
foreach ($c::capability_blocker_projection(array('new_required_phase:pending'), true) as $items) check(count($items)>0, 'unknown phase');
$id = function($v, $ch) { return array('version'=>$v,'source_commit_sha'=>str_repeat($ch,40),'build_fingerprint'=>str_repeat($ch,64),'package_manifest_digest'=>str_repeat($ch,64),'artifact_identity'=>'fixture-'.$ch); };
$current=$id('0.4.132','b'); $target=$id('0.4.131','a');
$checkpoint=array('source'=>'self_update','state'=>'pending_manual_resume','target_identity'=>$target);
$graph=array('environment'=>'production','phase_graph_valid'=>true,'current_identity'=>$current,'checkpoint'=>$checkpoint,'required_blockers'=>$triple,'checkpoint_operator_state'=>array('state'=>'historical_checkpoint_independent_blockers','replay_old_checkpoint_allowed'=>false),'phases'=>array(
'deployment'=>array('required'=>true,'state'=>'unknown'),'schema'=>array('required'=>true,'state'=>'ready'),'local_oauth_store'=>array('required'=>true,'state'=>'ready'),'managed_skills'=>array('required'=>true,'state'=>'pending'),'authority_binding'=>array('required'=>true,'state'=>'owner_gate')));
$m=new ReflectionMethod($c,'historical_capability_read_ready'); if (PHP_VERSION_ID < 80100) $m->setAccessible(true);
check($m->invoke(null,$checkpoint,$current,$graph)===true,'production read classification');
foreach (array('staging','development','local') as $env) { $graph['environment']=$env; check($m->invoke(null,$checkpoint,$current,$graph)===true,'site neutral'); }
$bad=$graph; $bad['phases']['schema']['state']='pending'; $bad['required_blockers'][]='schema:pending'; check($m->invoke(null,$checkpoint,$current,$bad)===false,'schema deny');
$bad=$graph; $bad['phases']['local_oauth_store']['state']='pending'; check($m->invoke(null,$checkpoint,$current,$bad)===false,'OAuth deny');
$bad=$graph; $bad['checkpoint']['target_identity']=$current; check($m->invoke(null,$checkpoint,$current,$bad)===false,'stale observation deny');
$bad=$graph; $bad['checkpoint_operator_state']['replay_old_checkpoint_allowed']=true; check($m->invoke(null,$checkpoint,$current,$bad)===false,'no replay');
$bad=$graph; unset($bad['checkpoint_operator_state']['replay_old_checkpoint_allowed']); check($m->invoke(null,$checkpoint,$current,$bad)===false,'unverified replay denial');
check($m->invoke(null,$checkpoint,$target,$graph)===false,'identity mismatch deny');
echo "runtime-capability-projection: PASS\n";
"""
subprocess.run(["php", "--", str(Path(__file__).resolve().parents[1]/"includes/class-mad4b-scp-runtime-convergence.php")], input=php, text=True, check=True)
