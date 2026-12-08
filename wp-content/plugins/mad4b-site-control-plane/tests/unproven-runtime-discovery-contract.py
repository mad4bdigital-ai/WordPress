#!/usr/bin/env python3
"""Regression: stale self-update must not disable authenticated read discovery."""
from pathlib import Path
import subprocess

source = Path(__file__).resolve().parents[1] / "includes/class-mad4b-scp-reconnect-hardening.php"
s = source.read_text()
start = s.index("private static function unproven_runtime_diagnostic_admission(")
end = s.index("private static function capability_scoped_verified_read_admission(", start)
part = s[start:end]
for tool in (
    "mad4b-tool-discover", "mad4b-tool-info", "mad4b-operation-discover",
    "mad4b-chatgpt-tool-projection-status", "mad4b-chatgpt-tool-projection-discover",
):
    assert "'" + tool + "'" in part, tool
for forbidden in ("mad4b-read-execute", "mad4b-write-execute", "mad4b-enrollment-execute"):
    assert "'" + forbidden + "'" not in part, forbidden

fixture = r"""<?php
define('ABSPATH','/fixture/');
function is_user_logged_in(){return $GLOBALS['logged'];}
function current_user_can($cap){return $cap==='read' && $GLOBALS['read'];}
class Request {
  private $rpc;
  function __construct($tool){$this->rpc=['method'=>'tools/call','params'=>['name'=>$tool]];}
  function get_json_params(){return $this->rpc;}
}
require $argv[1];
$m=new ReflectionMethod('MAD4B_SCP_Reconnect_Hardening','unproven_runtime_diagnostic_admission');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
$grace=['active'=>true,'missing_build_provenance'=>true,'state'=>'pending_manual_resume'];
function verify($condition,$message){if(!$condition){fwrite(STDERR,$message."\n");exit(1);}}
$GLOBALS['logged']=true;$GLOBALS['read']=true;
foreach(['mad4b-tool-discover','mad4b-tool-info','mad4b-operation-discover',
'mad4b-chatgpt-tool-projection-status','mad4b-chatgpt-tool-projection-discover'] as $tool){
  verify($m->invoke(null,new Request($tool),$grace,true)===true,"read denied: ".$tool);
  verify($m->invoke(null,new Request($tool),$grace,false)===false,"pre-auth allowed");
}
foreach(['mad4b-read-execute','mad4b-write-execute','mad4b-enrollment-execute','unknown'] as $tool){
  verify($m->invoke(null,new Request($tool),$grace,true)===false,"unsafe allowed: ".$tool);
}
$GLOBALS['logged']=false;
verify($m->invoke(null,new Request('mad4b-tool-discover'),$grace,true)===false,"anonymous allowed");
$GLOBALS['logged']=true;$GLOBALS['read']=false;
verify($m->invoke(null,new Request('mad4b-tool-discover'),$grace,true)===false,"no-read allowed");
$GLOBALS['read']=true;$grace['missing_build_provenance']=false;
verify($m->invoke(null,new Request('mad4b-tool-discover'),$grace,true)===false,"unverified checkpoint allowed");
$grace['exact_runtime_identity_match']=true;
verify($m->invoke(null,new Request('mad4b-tool-discover'),$grace,true)===true,"current checkpoint diagnostics denied");
foreach(['mad4b-write-execute','mad4b-read-execute','mad4b-enrollment-execute'] as $tool){
  verify($m->invoke(null,new Request($tool),$grace,true)===false,"current checkpoint execution allowed: ".$tool);
}
$grace['state']='blocked';
verify($m->invoke(null,new Request('mad4b-tool-discover'),$grace,true)===true,"blocked checkpoint diagnostics denied");
$grace['active']=false;
verify($m->invoke(null,new Request('mad4b-tool-discover'),$grace,true)===false,"inactive checkpoint exception allowed");
echo "unproven-runtime-discovery-contract: PASS\n";
"""
# PHP may run in a different container/filesystem than the Python test runner.
# Execute the exact checked-out source and fixture together over standard input.
php_source = s.removeprefix("<?php").strip()
php_fixture = fixture.removeprefix("<?php").replace("require $argv[1];", "")
# A source-level closing PHP tag must not turn the fixture into inert output.
php_source = php_source.removesuffix("?>").rstrip()
result = subprocess.run(["php", "-r", "define('ABSPATH', '/fixture/');\n" + php_source + "\n" + php_fixture],
                        text=True, check=True, capture_output=True)
assert "unproven-runtime-discovery-contract: PASS" in result.stdout, result.stdout
assert not result.stderr.strip(), result.stderr
print("unproven-runtime-discovery-contract: PASS")
