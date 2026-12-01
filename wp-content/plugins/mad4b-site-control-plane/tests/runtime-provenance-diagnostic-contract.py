#!/usr/bin/env python3
"""Guard the fail-closed diagnostic for an unidentifiable installed package."""
from pathlib import Path
source = (Path(__file__).resolve().parents[1] / "includes/class-mad4b-scp-runtime-convergence.php").read_text()
assert "$missing_build_provenance = $active && ! $identity_match && empty( $current['source_commit_sha'] );" in source
assert "'missing_build_provenance' => $missing_build_provenance" in source
assert "install_verified_build_provenance_and_recheck_independent_phase_gates" in source
assert "'active' => $active" in source
assert "'operator_action_required' => $operator_action_required" in source
print("runtime-provenance-diagnostic-contract: PASS")

# Execute real inventory and manifest comparison, not just source tokens.
import subprocess
self_update = Path(__file__).resolve().parents[1]/"includes/class-mad4b-scp-self-update.php"
php = r"""<?php
define('ABSPATH', '/fixture/');
require $argv[1];
function check($v,$label){if(!$v){fwrite(STDERR,$label);exit(1);}}
$root=sys_get_temp_dir().'/mad4b-provenance-test-'.bin2hex(random_bytes(12));
register_shutdown_function(function()use($root){foreach(array('alias.php','extra.php','main.php') as $n){if(is_file($root.'/'.$n)||is_link($root.'/'.$n))unlink($root.'/'.$n);}if(is_dir($root))rmdir($root);});
$c='MAD4B_SCP_Self_Update';
$inv=new ReflectionMethod($c,'provenance_recovery_inventory');
$match=new ReflectionMethod($c,'provenance_recovery_matches');
if(PHP_VERSION_ID<80100){$inv->setAccessible(true);$match->setAccessible(true);}
mkdir($root);file_put_contents($root.'/main.php','fixture');
$i=$inv->invoke(null,$root);
$m=array('source_commit_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>$i['digest'],'version'=>'0.4.130');
$p=$m+array('control_plane_version'=>'0.4.130','artifact_identity'=>'mad4b-site-control-plane-0.4.130-'.str_repeat('a',40),'package_files'=>array_values($i['files']));
check($match->invoke(null,$i,$p,$m)===true,'exact match');
$bad=$p;$bad['source_commit_sha']=str_repeat('c',40);check(!$match->invoke(null,$i,$bad,$m),'wrong source');
$bad=$p;$bad['production_authorized']=true;check(!$match->invoke(null,$i,$bad,$m),'authority');
$bad=$p;$bad['package_files'][]=$bad['package_files'][0];check(!$match->invoke(null,$i,$bad,$m),'duplicate');
file_put_contents($root.'/extra.php','extra');check(!$match->invoke(null,$inv->invoke(null,$root),$p,$m),'extra file');
unlink($root.'/extra.php');file_put_contents($root.'/main.php','modified');check(!$match->invoke(null,$inv->invoke(null,$root),$p,$m),'modified file');
symlink($root.'/main.php',$root.'/alias.php');check($inv->invoke(null,$root)===false,'symlink');
echo "native-provenance-inventory: PASS\n";
"""
subprocess.run(["php","--",str(self_update)],input=php,text=True,check=True)
for token in ("'mad4b_control_plane_provenance_recovery'", "fastcgi_finish_request()", "self::verify_archive( $archive, $manifest )", "MAD4B_SCP_Runtime_Maintenance_Lease::acquire( $owner )", "self::provenance_recovery_inventory( $root )", "@link( $temp, $target )"):
    assert token in self_update.read_text(),token
