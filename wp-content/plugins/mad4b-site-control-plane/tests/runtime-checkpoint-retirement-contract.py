#!/usr/bin/env python3
"""Checkpoint retirement is version-scoped, fenced, archived and compare-and-delete."""
from pathlib import Path
import subprocess

plugin = Path(__file__).resolve().parents[1]
source = (plugin / "includes/class-mad4b-scp-runtime-convergence.php").read_text()
source = source.removeprefix("<?php").strip().removesuffix("?>").rstrip()
fixture = r"""
define('MAD4B_SCP_VERSION', '0.4.145');
define('MAD4B_SCP_DIR', sys_get_temp_dir() . '/mad4b-retirement-fixture/');
@mkdir(MAD4B_SCP_DIR, 0777, true);
file_put_contents(MAD4B_SCP_DIR . 'MAD4B-BUILD-PROVENANCE.json', json_encode(['control_plane_version'=>'0.4.145','source_commit_sha'=>str_repeat('b',40),'build_fingerprint'=>str_repeat('c',64),'package_manifest_digest'=>str_repeat('d',64),'artifact_identity'=>'fixture-current']));
define('DAY_IN_SECONDS', 86400);
$GLOBALS['opts'] = [];
$GLOBALS['cleared'] = 0;
$GLOBALS['lease_active'] = false;
$GLOBALS['environment'] = 'staging';
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function add_option($k,$v,$deprecated='',$autoload=null){if(array_key_exists($k,$GLOBALS['opts']))return false;$GLOBALS['opts'][$k]=$v;return true;}
function update_option($k,$v,$autoload=null){$same=serialize($GLOBALS['opts'][$k]??null)===serialize($v);$GLOBALS['opts'][$k]=$v;return !$same;}
function delete_option($k){unset($GLOBALS['opts'][$k]);return true;}
function wp_next_scheduled($h){return false;}
function wp_clear_scheduled_hook($h){$GLOBALS['cleared']++;return 1;}
function wp_cache_delete($k,$g=null){}
function maybe_serialize($v){return serialize($v);}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_\\-]/','',strtolower($v));}
function sanitize_text_field($v){return trim(strip_tags($v));}
class MAD4B_SCP_Environment {static function effective(){return $GLOBALS['environment'];}}
class MAD4B_SCP_Runtime_Maintenance_Lease {static function status(){return ['contract'=>'mad4b.runtime-maintenance-lease.v1','active'=>$GLOBALS['lease_active'],'fence_integrity_valid'=>true,'fence_token_conflict'=>false,'invalid_fence_count'=>0,'active_fence_count'=>0];}}
class MAD4B_SCP_G8_Record {static function inert($v){return is_array($v);}}
class FakeWpdb {
 public $options='wp_options';
 function prepare($q,...$args){return $q;}
 function query($q){unset($GLOBALS['opts']['mad4b_scp_runtime_convergence_v1']);return 1;}
}
$GLOBALS['wpdb']=new FakeWpdb();
$old=gmdate('c',time()-3*DAY_IN_SECONDS);
$checkpoint=['contract'=>'mad4b.runtime-convergence.v1','source'=>'self_update','state'=>'pending_manual_resume','resume_blocker'=>'mad4b_automation_automation_kill_switch','target_identity'=>['version'=>'0.4.0-rc.102','source_commit_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('e',64),'package_manifest_digest'=>str_repeat('f',64),'artifact_identity'=>'fixture-old'],'created_at'=>$old,'updated_at'=>$old];
$GLOBALS['opts']['mad4b_scp_runtime_convergence_v1']=$checkpoint;
$GLOBALS['opts']['mad4b_scp_runtime_checkpoint_archive_v1']=[];
$r=MAD4B_SCP_Runtime_Convergence::retire_superseded_manual_checkpoint();
if(($r['state']??'')!=='retired_to_audit_archive')throw new Exception('retirement failed: '.json_encode($r));
if(isset($GLOBALS['opts']['mad4b_scp_runtime_convergence_v1']))throw new Exception('active checkpoint remains');
if(count($GLOBALS['opts']['mad4b_scp_runtime_checkpoint_archive_v1'])!==1)throw new Exception('audit receipt missing');
if($GLOBALS['cleared']!==1)throw new Exception('resume cron not cleared');
if(!empty($r['replay_performed'])||!empty($r['authority_granted']))throw new Exception('unsafe side effect');

// Production uses the same exact-build and fence contract; the retirement does not grant authority.
$GLOBALS['environment']='production';
$production_checkpoint=$checkpoint;
$production_checkpoint['created_at']=gmdate('c',time()-4*DAY_IN_SECONDS);
$production_checkpoint['updated_at']=$production_checkpoint['created_at'];
$GLOBALS['opts']['mad4b_scp_runtime_convergence_v1']=$production_checkpoint;
$r=MAD4B_SCP_Runtime_Convergence::retire_superseded_manual_checkpoint();
if(($r['state']??'')!=='retired_to_audit_archive')throw new Exception('production retirement failed: '.json_encode($r));
if(($GLOBALS['opts']['mad4b_scp_runtime_checkpoint_archive_v1'][1]['environment']??'')!=='production')throw new Exception('production audit receipt missing');

// Active maintenance lease must preserve a fresh historical candidate.
$GLOBALS['environment']='staging';
$GLOBALS['lease_active']=true;
$GLOBALS['opts']['mad4b_scp_runtime_convergence_v1']=$checkpoint;
$r=MAD4B_SCP_Runtime_Convergence::retire_superseded_manual_checkpoint();
if(($r['state']??'')!=='maintenance_fence_active_or_unverified')throw new Exception('active lease not fenced');
if(!isset($GLOBALS['opts']['mad4b_scp_runtime_convergence_v1']))throw new Exception('checkpoint removed under active lease');
echo "runtime-checkpoint-retirement-contract: PASS\n";
"""
# The PHP runner and test fixture share no temporary filesystem.
php = "define('ABSPATH','/fixture/');\nfunction add_action($h,$c,$p=10){}\n" + source + "\n" + fixture
run = subprocess.run(["php"], input="<?php\n" + php, text=True, capture_output=True, check=False)
assert run.returncode == 0, run.stderr + run.stdout
assert "runtime-checkpoint-retirement-contract: PASS" in run.stdout, run.stdout
assert not run.stderr.strip(), run.stderr
print("runtime-checkpoint-retirement-contract: PASS")
