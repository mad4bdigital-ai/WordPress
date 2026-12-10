import tempfile
import unittest
from pathlib import Path
from audit_central_mu_inventory import audit

class MuAuditTest(unittest.TestCase):
    def test_scope_and_protected(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d); (root / 'mu-plugins').mkdir()
            (root / 'mu-plugins' / '003-mad4b-lifecycle-access.php').write_text('<?php add_action("init", "x");')
            (root / 'mu-plugins' / 'other.php').write_text('<?php function test_fn() {}')
            result = audit(root, '003-mad4b-lifecycle-access.php')
            self.assertEqual(result['total'], 2)
            self.assertEqual(result['files'][0]['status'], 'protected_early_mu')
            self.assertFalse(result['deletion_authorized'])
            self.assertTrue(all(not f['deletion_authorized'] for f in result['files']))

    def test_missing_dir_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(ValueError):
                audit(Path(d), '003-mad4b-lifecycle-access.php')

if __name__ == '__main__':
    unittest.main()
