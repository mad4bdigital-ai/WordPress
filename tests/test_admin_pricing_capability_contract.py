#!/usr/bin/env python3
"""Unit & contract tests for Pricing Workspace admin capability audit."""
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'tools'))
import audit_admin_pricing_capabilities as mod  # noqa: E402


class TestAdminPricingCapabilityContract(unittest.TestCase):
    def test_static_repo_contract_passes(self) -> None:
        self.assertEqual(mod.check_static(ROOT), [])

    def test_fleet_report_passes_when_all_granted(self) -> None:
        report = {'sites': [
            {'site': 'central-staging', 'administrator_commerce_manage_pricing': 'granted'},
            {'site': 'etg-staging', 'administrator_commerce_manage_pricing': 'granted'},
            {'site': 'are-staging', 'administrator_commerce_manage_pricing': 'granted'},
            {'site': 'wayfa-prod', 'administrator_commerce_manage_pricing': 'granted'},
        ]}
        self.assertEqual(mod.check_fleet_report(report), [])

    def test_fleet_report_fails_on_missing_or_denied(self) -> None:
        report = {'sites': [
            {'site': 'etg-staging', 'administrator_commerce_manage_pricing': 'missing'},
            {'site': 'are-staging', 'administrator_commerce_manage_pricing': 'explicitly_denied'},
        ]}
        errs = mod.check_fleet_report(report)
        self.assertIn('site_cap_drift:etg-staging:commerce_manage_pricing=missing', errs)
        self.assertIn('site_cap_drift:are-staging:commerce_manage_pricing=explicitly_denied', errs)


if __name__ == '__main__':
    unittest.main()
