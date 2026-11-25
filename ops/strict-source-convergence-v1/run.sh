#!/bin/bash
set -euo pipefail
umask 077
HERE=$(cd -- "$(dirname -- "$0")" && pwd -P)
REPORTS=/opt/mad4b-company-provisioning/reports/release-source-preflight-20261119
exec 9>/run/lock/mad4b-strict-source-convergence-v1.lock
flock -n 9 || { echo 'DEFERRED_CONVERGENCE_ALREADY_RUNNING'; exit 75; }
LOG=$(mktemp "$REPORTS/strict-convergence-input.XXXXXXXX")
/opt/mad4b-company-provisioning/bin/expanded-commercial-inventory-v1/run.sh | tee "$LOG"
INV=$(sed -n 's/^expanded_receipt=//p' "$LOG")
[[ "$INV" =~ ^/opt/mad4b-company-provisioning/reports/release-source-preflight-20261119/[0-9]+T[0-9]+-expanded-commercial-inventory\.json$ ]]
BASE=${INV%-expanded-commercial-inventory.json}-expanded-inventory-baseline.json
OUT=${INV%-expanded-commercial-inventory.json}-strict-convergence-plan.json
python3 "$HERE/convergence.py" --inventory "$INV" --baseline "$BASE" --policy "$HERE/policy.json" --output "$OUT"
printf 'strict_convergence_receipt=%s\n' "$OUT"
