#!/bin/bash
set -euo pipefail
umask 077
HERE=$(cd -- "$(dirname -- "$0")" && pwd -P)
REPORTS=/opt/mad4b-company-provisioning/reports/release-source-preflight-20261119
exec 9>/run/lock/mad4b-strict-batch-preparation-v1.lock
flock -n 9 || { echo 'DEFERRED_BATCH_PREPARATION_ALREADY_RUNNING'; exit 75; }
LOG=$(mktemp "$REPORTS/strict-batch-input.XXXXXXXX")
/opt/mad4b-company-provisioning/bin/strict-source-convergence-v1/run.sh |tee "$LOG"
PLAN=$(sed -n 's/^strict_convergence_receipt=//p' "$LOG")
[[ "$PLAN" =~ ^/opt/mad4b-company-provisioning/reports/release-source-preflight-20261119/[0-9]+T[0-9]+-strict-convergence-plan\.json$ ]]
BASE=${PLAN%-strict-convergence-plan.json}-expanded-inventory-baseline.json
INV=${PLAN%-strict-convergence-plan.json}-expanded-commercial-inventory.json
OUT=${PLAN%-strict-convergence-plan.json}-prepared-component-batches
python3 "$HERE/prepare_batches.py" --inventory "$INV" --baseline "$BASE" --plan "$PLAN" --output "$OUT"
