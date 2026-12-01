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
