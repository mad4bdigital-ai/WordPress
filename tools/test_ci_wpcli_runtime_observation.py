#!/usr/bin/env python3
"""Exercise real CLI prepend behavior, including failure and null DB metrics."""
import json
import os
from pathlib import Path
import subprocess
import tempfile

HELPER = Path(__file__).with_name("ci_wpcli_runtime_observation.php").resolve()
PREFIX = "MAD4B_CI_RUNTIME_OBSERVATION "


def run(body, args, expected_exit=0, phase=None):
    with tempfile.TemporaryDirectory(dir=Path.cwd()) as directory:
        Path(directory).chmod(0o755)
        script = Path(directory) / "fixture.php"
        script.write_text("<?php\n" + body)
        script.chmod(0o644)
        env = os.environ.copy()
        for key in ("MAD4B_AUTHORITY_CONCURRENCY_MODE", "MAD4B_AUTHORITY_CONCURRENCY_PHASE", "MAD4B_LIFECYCLE_PHASE"):
            env.pop(key, None)
        if phase:
            env["MAD4B_AUTHORITY_CONCURRENCY_MODE"] = phase
        result = subprocess.run(
            ["php", "-d", f"auto_prepend_file={os.path.relpath(HELPER)}", os.path.relpath(script), *args],
            env=env, capture_output=True, text=True, timeout=10,
        )
        assert result.returncode == expected_exit, result
        return result, [json.loads(line[len(PREFIX):]) for line in result.stderr.splitlines() if line.startswith(PREFIX)]


result, rows = run("$GLOBALS['wpdb'] = (object) array('num_queries' => 7); echo 'TEST PASS:' . (getenv('MAD4B_AUTHORITY_CONCURRENCY_MODE') === 'read' ? 'read' : '');", ["eval-file", "runtime-fixture.php", "--private=not-output"], phase="read")
assert result.stdout in ("TEST PASS:read", "TEST PASS:")
assert "not-output" not in result.stderr
assert len(rows) == 1 and rows[0]["database_queries"] == 7 and rows[0]["phase"] == result.stdout.split(":", 1)[1]
assert rows[0]["authorizing"] is False and rows[0]["elapsed_ms"] >= 0 and rows[0]["peak_memory_bytes"] > 0
result, rows = run("exit(3);", ["eval-file", "runtime-fixture.php"], 3)
assert len(rows) == 1 and rows[0]["database_queries"] is None
result, rows = run("echo 'unchanged';", ["other-command", "runtime-fixture.php"])
assert result.stdout == "unchanged" and not rows
result, rows = run("echo 'unchanged';", ["eval-file", "not-runtime.php"])
assert result.stdout == "unchanged" and not rows
# Explicit phase selection in the PHP process, also works under a sandboxed
# CLI launcher that does not forward environment variables.
result, rows = run("putenv('MAD4B_AUTHORITY_CONCURRENCY_MODE=reconcile'); $_SERVER['argv'] = array('fixture', 'eval-file', 'runtime-fixture.php'); require 'tools/ci_wpcli_runtime_observation.php';", ["other-command"])
assert len(rows) == 1 and rows[0]["phase"] == "reconcile"
print("CI_WPCLI_RUNTIME_OBSERVATION: 5/5 PASS")
