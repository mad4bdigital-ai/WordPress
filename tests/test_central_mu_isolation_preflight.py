import importlib.util
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location('preflight', Path(__file__).resolve().parents[1] / 'tools/central_mu_isolation_preflight.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class IsolationPreflightTest(unittest.TestCase):
    def setUp(self):
        self.data = {'summary': {'files': 2}, 'files': [
            {'file': '003-mad4b-lifecycle-access.php', 'review_tier': 'protected', 'sha256': 'abc', 'candidate_native_packages': []},
            {'file': 'sample.php', 'review_tier': 'native_hook_parity_review', 'sha256': 'def', 'candidate_native_packages': ['mad4b-platform']}]}
    def test_plan_is_never_authorization(self):
        r = module.build(self.data, ['sample.php'])
        self.assertFalse(r['live_mutation_allowed'])
        self.assertFalse(r['retirement_authorized'])
        self.assertTrue(r['isolation_required'])
    def test_protected_rejected(self):
        with self.assertRaises(ValueError): module.build(self.data, ['003-mad4b-lifecycle-access.php'])
    def test_unknown_rejected(self):
        with self.assertRaises(ValueError): module.build(self.data, ['unknown.php'])
    def test_duplicate_rejected(self):
        with self.assertRaises(ValueError): module.build(self.data, ['sample.php', 'sample.php'])
    def test_empty_rejected(self):
        with self.assertRaises(ValueError): module.build(self.data, [])
    def test_scope_drift_rejected(self):
        self.data['summary']['files'] = 3
        with self.assertRaises(ValueError): module.build(self.data, ['sample.php'])

if __name__ == '__main__': unittest.main()
