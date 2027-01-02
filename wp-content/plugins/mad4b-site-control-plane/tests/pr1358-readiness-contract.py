#!/usr/bin/env python3
"""Contract test for PR #1358 CI-only readiness coverage entries."""
from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parents[4]
SCP = ROOT / 'wp-content/plugins/mad4b-site-control-plane'

CHANGED_PHP_FILES = [
    'includes/393-mad4b-host-authority-owner-console.php',
    'includes/class-mad4b-native-migrated-mu-loader.php',
    'includes/class-mad4b-scp-dynamic-integrity-engine.php',
    'includes/class-mad4b-scp-locale-experience-alerts.php',
    'includes/class-mad4b-scp-market-preferences.php',
    'includes/class-mad4b-scp-mcp-peer-governance.php',
    'includes/class-mad4b-scp-perf-orchestrator.php',
    'includes/class-mad4b-scp-plugin-providers.php',
    'includes/class-mad4b-scp-presentation-integrity.php',
    'includes/class-mad4b-scp-presentation-invariants-guard.php',
    'includes/class-mad4b-scp-proactive-ops-loop.php',
    'includes/mad4b-configuration-jobs.php',
    'mad4b-site-control-plane.php',
]

def main() -> int:
    # 1. Verify all changed PHP files exist and enforce ABSPATH guard.
    for rel in CHANGED_PHP_FILES:
        p = SCP / rel
        assert p.is_file(), f'Missing file: {p}'
        txt = p.read_text(encoding='utf-8')
        assert 'ABSPATH' in txt, f'Missing ABSPATH guard in {rel}'

    # 2. Verify changed CSS asset exists and uses portable var(--m4-*) tokens.
    css = SCP / 'assets/tour-journey-split-v3.css'
    assert css.is_file(), f'Missing CSS asset: {css}'
    css_txt = css.read_text(encoding='utf-8')
    assert '--e-global-color-3a5c55e' not in css_txt, 'Legacy hash token left in tour-journey-split-v3.css'

    # 3. Verify cron hooks exist in their owning classes.
    cron_checks = {
        'includes/class-mad4b-scp-perf-orchestrator.php': 'mad4b_scp_cache_warm_tick_v1',
        'includes/class-mad4b-scp-presentation-invariants-guard.php': 'mad4b_scp_presentation_invariants_hourly_v1',
        'includes/class-mad4b-scp-proactive-ops-loop.php': 'mad4b_scp_proactive_ops_hourly_v1',
    }
    for rel, hook in cron_checks.items():
        txt = (SCP / rel).read_text(encoding='utf-8')
        assert hook in txt, f'Missing cron hook {hook} in {rel}'

    # 4. Verify REST routes in perf orchestrator declare permission_callback.
    perf_txt = (SCP / 'includes/class-mad4b-scp-perf-orchestrator.php').read_text(encoding='utf-8')
    for route in ('perf-orchestrator', 'perf-warm', 'perf-warm-queue'):
        assert route in perf_txt, f'Missing REST route {route}'
    assert 'permission_callback' in perf_txt, 'Missing permission_callback in perf orchestrator'

    # 5. Verify site-neutrality fix in presentation-invariants-guard.
    inv_txt = (SCP / 'includes/class-mad4b-scp-presentation-invariants-guard.php').read_text(encoding='utf-8')
    assert "'tours-and-activities'" not in inv_txt, 'Hardcoded post_type slug left in presentation-invariants-guard'
    assert 'mad4b_scp_primary_listing_post_type' in inv_txt, 'Missing configurable listing post_type option'

    # 6. Verify hermetic mu-plugins dir guard in dynamic-integrity-engine.
    die_txt = (SCP / 'includes/class-mad4b-scp-dynamic-integrity-engine.php').read_text(encoding='utf-8')
    assert "is_dir(WP_CONTENT_DIR . '/mu-plugins')" in die_txt, 'Missing hermetic mu-plugins directory guard'

    # 7. Verify no duplicate ::boot() calls for Market_Context/Market_Preferences/Context_Admin_UI.
    main_txt = (SCP / 'mad4b-site-control-plane.php').read_text(encoding='utf-8')
    for cls in ('MAD4B_SCP_Market_Context::boot();', 'MAD4B_SCP_Market_Preferences::boot();', 'MAD4B_SCP_Context_Admin_UI::boot();'):
        cnt = main_txt.count(cls)
        assert cnt == 1, f'Expected 1 call to {cls}, found {cnt}'

    print('PR1358_READINESS_CONTRACT: PASS (11 capabilities, 14 changed files)')
    return 0

if __name__ == '__main__':
    sys.exit(main())
