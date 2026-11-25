#!/bin/bash
set -euo pipefail
R=/opt/hostinger-migrations/hosting-3/etg-commerce-staging/source-git/wordpress
REF=fix/local-source-mcp-prepare-reconcile-20261124
B=/opt/mad4b-company-provisioning/bin/release-source-preflight-v1
REPORTS=/opt/mad4b-company-provisioning/reports/release-source-preflight-20261119
COMMIT=$(git -C "$R" rev-parse "refs/heads/$REF")
STAMP=$(date -u +%Y%m%dT%H%M%S%N)
BASE="$REPORTS/$STAMP-expanded-inventory-baseline.json"
OUT="$REPORTS/$STAMP-expanded-commercial-inventory.json"
python3 "$B/source_preflight.py" --source local_integration --ref "$REF" --target both --output "$BASE"
python3 /opt/mad4b-company-provisioning/bin/expanded-commercial-inventory-v1/expanded_inventory.py --repo "$R" --commit "$COMMIT" --baseline "$BASE" --toursdev /opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy --wayfa /opt/wayfa-rebuild-20261102/site-copy --output "$OUT"
printf 'expanded_receipt=%s\n' "$OUT"
