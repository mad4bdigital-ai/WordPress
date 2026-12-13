"""Exercise the actual PHP socket client against a local protocol fixture.
No WordPress site, deployed origin service or external network is contacted.
"""
import json
import os
import socket
import subprocess
import tempfile
import threading
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
os.chdir(ROOT)
OWNER = ROOT / "wp-content/plugins/mad4b-cache-lifecycle/includes/page-dependency-cache.php"

def exercise(n, fail_second=False, no_service=False):
    with tempfile.TemporaryDirectory(prefix="pd-origin-", dir=ROOT) as directory:
        root = Path(directory)
        endpoint = root / ".mad4b-purge" / "origin.sock"
        endpoint.parent.mkdir()
        paths = [f"/fixture-{i}/" for i in range(n)]
        calls, errors = [], []
        server = None
        if not no_service:
            server = socket.socket(socket.AF_UNIX)
            server.bind(str(endpoint.relative_to(ROOT)))
            server.listen(2)
            server.settimeout(6)

            def serve():
                try:
                    for i in range((n+79)//80):
                        conn, _ = server.accept()
                        with conn:
                            conn.settimeout(6)
                            with conn.makefile("rb") as stream:
                                request = json.loads(stream.readline(65536))
                            calls.append(request)
                            response = {"status": "ok", "paths": len(request),
                                        "versioned": len(request), "removed": 0, "duration_ms": 1}
                            if fail_second and i == 1:
                                response["versioned"] -= 1
                            conn.sendall(json.dumps(response).encode()+b"\n")
                except Exception as exc:
                    errors.append(str(exc))
            worker = threading.Thread(target=serve, daemon=True)
            worker.start()
        code = """
define('ABSPATH', $argv[1].'/');
define('WP_CONTENT_DIR', $argv[1]);
function add_action(...$args){}
function add_filter(...$args){}
function wp_json_encode($x){return json_encode($x);}
require $argv[2];
$m=new ReflectionMethod(MAD4B_Page_Dependency_Cache::class,'purge_origin');
echo json_encode($m->invoke(null,json_decode($argv[3],true),[]));
"""
        try:
            proc = subprocess.run(["php", "-r", code, str(root), str(OWNER), json.dumps(paths)],
                                  capture_output=True, text=True, check=True, timeout=15, cwd=ROOT)
            result = json.loads(proc.stdout)
            if server is not None:
                worker.join(8)
                assert not worker.is_alive() and not errors, (errors, result, proc.stderr, calls)
                assert [p for batch in calls for p in batch] == paths
            assert result["requested_paths"] == n
            assert result["fresh_response_verified"] is False
            return result
        finally:
            if server is not None:
                server.close()

r = exercise(81)
assert r["status"] == "ok" and r["paths"] == 81 and r["generation_acknowledged"]
r = exercise(81, fail_second=True)
assert r["status"] == "unverified_receipt" and r["paths"] == 80 and not r["generation_acknowledged"]
r = exercise(2, no_service=True)
assert r["status"] == "unavailable" and not r["generation_acknowledged"]
r = exercise(0, no_service=True)
assert r["paths"] == 0 and not r["generation_acknowledged"]
print("PAGE_DEPENDENCY_ORIGIN_SOCKET: PASS exact 81 paths, partial second batch, missing service, zero paths")
