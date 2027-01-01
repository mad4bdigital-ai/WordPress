# Fleet Runtime Tools (`tools/fleet-runtime`)

Shared, reusable operational scripts mirrored from `/opt/mad4b-company-transport/reconciliation-runtime-v1/` for auditing, verifying, pre-warming, and safely reconciling all sites in the MAD4B WordPress fleet (VPS Docker + Hostinger SSH).

> **Scope & Safety:** Only clean, reusable, zero-secret scripts are tracked here. Runtime state files (`*.sqlite3`, `*.lock`, `*.receipt.json`, `*.bak*`, `runs/`, `backups/`) and historical one-off scripts remain excluded from git.

## Scripts Overview

| Script | Purpose |
| --- | --- |
| `reconciliation_post_apply_guards.py` | Post-apply parity & invariant guards across sites (including PR #1351/#1352 checks, hidden runtime gates, cross-site feature parity, WPML taxonomy/termmeta guards). |
| `test_reconciliation_post_apply_guards.py` | Unit test suite (`137` tests) covering `reconciliation_post_apply_guards.py`. |
| `mad4b_cache_prewarm_v1.py` | Dynamic, `GET`-only, zero-hardcode cache pre-warmer reading `fleet_sites_registry.json`. |
| `mad4b_fleet_health_suite.py` | Fleet-wide health checks (HTTP, cache headers, parity, WPML, runtime invariants). |
| `test_mad4b_fleet_health_suite.py` | Unit tests for `mad4b_fleet_health_suite.py`. |
| `reconcile_closed_loop_v1.py` | Closed-loop fleet reconciler with readback verification. |
| `test_reconcile_closed_loop_v1.py` | Unit tests for `reconcile_closed_loop_v1.py`. |
| `reconcile_locale_refs_safe.py` | Safe WPML locale reference reconciler. |
| `clone_missing_wpml_refs_safe.py` | Safe cloner for missing WPML references. |
| `tenant_ux_compliance_reconcile_v1.py` | Tenant UX compliance verification and reconciliation. |
| `test_tenant_ux_compliance_reconcile_v1.py` | Unit tests for `tenant_ux_compliance_reconcile_v1.py`. |
| `central_wpml_diagnostics.py` | WPML diagnostics for central/fleet sites. |
| `p1_live_audit.py` | Live P1 smoke and invariant audit script. |

## Usage Examples

### 1. Run Post-Apply Guard Tests
```bash
cd tools/fleet-runtime
python3 -m unittest test_reconciliation_post_apply_guards.py
```

### 2. Audit PR #1352 Performance Parity Locally
```bash
python3 - <<'EOF'
import sys
sys.path.insert(0, 'tools/fleet-runtime')
import reconciliation_post_apply_guards as g
print(g.audit_pr1352_perf_parity_guards('/path/to/wp-content/plugins'))
EOF
```

### 3. Pre-Warm Fleet Cache (GET-only, Zero Hardcoded Hostnames)
```bash
python3 tools/fleet-runtime/mad4b_cache_prewarm_v1.py --help
python3 tools/fleet-runtime/mad4b_cache_prewarm_v1.py --site tours.dev.mad4b.com --double-pass
```
Requires `fleet_sites_registry.json` on the operator host (kept outside git).

## Operational Guardrails
- Never run Redis `flushall` or LiteSpeed `purge_all`; use targeted URL/epoch invalidation only.
- Never modify `DISABLE_WP_CRON` via these scripts.
- Always run unit tests and dry-run/readback checks before applying mutations across production sites.
- Never commit `.sqlite3`, `.lock`, `.receipt.json`, `.bak*`, or `fleet_sites_registry.json` containing host credentials.
