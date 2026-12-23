#!/usr/bin/env python3
"""Unit & contract tests for ALL MAD4B/Commerce admin menu capabilities."""
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'tools'))
import audit_admin_pricing_capabilities as mod  # noqa: E402


class TestAdminPricingCapabilityContract(unittest.TestCase):
    def test_static_repo_contract_covers_all_packages(self) -> None:
        discovered = mod.discover_custom_menu_caps(ROOT)
        for cap in mod.REQUIRED_ADMIN_CAPS:
            self.assertIn(cap, discovered)
        self.assertEqual(mod.check_static(ROOT), [])

    def test_fleet_report_passes_when_all_four_caps_granted(self) -> None:
        granted = {c: 'granted' for c in mod.REQUIRED_ADMIN_CAPS}
        report = {'sites': [
            {'site': 'central-staging', 'administrator_caps': granted},
            {'site': 'etg-staging', 'administrator_caps': granted},
            {'site': 'are-staging', 'administrator_caps': granted},
            {'site': 'wayfa-prod', 'administrator_caps': granted},
        ]}
        self.assertEqual(mod.check_fleet_report(report), [])

    def test_fleet_report_fails_on_any_missing_or_denied_cap(self) -> None:
        report = {'sites': [
            {'site': 'etg-staging', 'administrator_caps': {
                'commerce_manage_pricing': 'granted',
                'commerce_review_requests': 'missing',
                'mad4b_manage_company_operations': 'explicitly_denied',
                'mad4b_work_company_tasks': 'granted',
            }},
        ]}
        errs = mod.check_fleet_report(report)
        self.assertIn('site_cap_drift:etg-staging:commerce_review_requests=missing', errs)
        self.assertIn('site_cap_drift:etg-staging:mad4b_manage_company_operations=explicitly_denied', errs)


if __name__ == '__main__':
    unittest.main()
