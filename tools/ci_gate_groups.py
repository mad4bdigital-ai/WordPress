"""Five views over the exact-source plan and actual GitHub runs.

Grouping never substitutes a group label for an individual required check.
"""
from collections import Counter
from pathlib import PurePosixPath
import re

GATES = ("Source Integrity", "Behavioral Regression", "Security & Authority",
         "Package Integrity", "Release Verdict")


def gate_for(path):
    name = PurePosixPath(path).stem.removeprefix("mad4b-")
    for gate, expression in (
        (4, r"release-verdict|production-readiness|release-boundary|governance-remote-apply|release-review-attestation|owner-attestation-rerun"),
        (2, r"security|authority|oauth|nhi|approval|attestation|governance|feature-boundary|admission|hardening|trust|isolation|execution-fence|owner|permission|credential"),
        (3, r"package|distribution|version|artifact|release-set|release-manifest|signed|rollback|release-contract"),
        (0, r"source|lint|spec-|concurrency|consistency|dependency-parity|prefix|metadata|coverage|audit|neutrality|reconciliation|gap-guard|static-guards"),
    ):
        if re.search(expression, name):
            return GATES[gate]
    return GATES[1]


def group_rows(rows, path_key):
    groups = {name: [] for name in GATES}
    for row in rows:
        groups[gate_for(row[path_key])].append(row)
    return {name: {"counts": dict(Counter(row["state"] for row in items)),
                   "changed_inputs": sum(bool(row.get("observed_changed_inputs")) for row in items),
                   "workflows": sorted(row[path_key] for row in items)}
            for name, items in groups.items()}


def summary(groups):
    lines = ["## CI qualification plan", "", "Gate | Workflows | Observed changes | Other",
             "--- | ---: | ---: | ---:"]
    for gate, item in groups.items():
        total = len(item["workflows"])
        changed = item["changed_inputs"]
        lines.append(f"{gate} | {total} | {changed} | {total - changed}")
    return "\n".join(lines) + "\n\nInventory only. Each required job still needs its own result.\n"


def execution_summary(groups):
    lines = ["## Exact-head workflow observations", "",
             "Gate | Completed successfully | Active | Failed or unresolved",
             "--- | ---: | ---: | ---:"]
    for gate in GATES:
        counts = groups[gate]["counts"]
        ok = counts.get("COMPLETED_SUCCESS", 0)
        active = counts.get("ACTIVE", 0)
        unresolved = sum(counts.values()) - ok - active
        lines.append(f"{gate} | {ok} | {active} | {unresolved}")
    return "\n".join(lines) + "\n\nOnly observed runs are counted. Required checks are evaluated separately.\n"
