#!/usr/bin/env python3
from pathlib import Path
s=(Path(__file__).resolve().parents[1]/"includes/class-mad4b-scp-runtime-convergence.php").read_text()
for line in ("'capability_blockers' => $capability_blockers", "'capability_diagnostics_only' => true", "'required_blockers' => $required_blockers", "'authority_binding' === $phase_name", "'managed_skills' === $phase_name", "'deployment' === $phase_name"):
 assert line in s,line
assert "'ready' => empty( $required_blockers )" in s
print("runtime-capability-blockers-contract: PASS")
