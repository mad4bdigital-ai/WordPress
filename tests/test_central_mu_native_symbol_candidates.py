import hashlib
import tempfile
import unittest
from pathlib import Path
from tools.central_mu_native_symbol_candidates import build


class CandidateTests(unittest.TestCase):
    def test_global_declarations_not_class_methods_or_comments(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp); mu = root/'mu'; mu.mkdir()
            plugins = root/'plugins'; native = plugins/'mad4b-test'; native.mkdir(parents=True)
            payload = b'<?php class Alpha { function methodOnly() {} } function shared_global() {}'
            (mu/'a.php').write_bytes(payload)
            (native/'owner.php').write_text('<?php /* function fake() {} */ class Other { function methodOnly() {} } function shared_global() {}')
            result = build(mu, plugins, {'a.php': hashlib.sha256(payload).hexdigest()})
            matches = result['rows'][0]['native_declaration_candidates']
            self.assertIn('shared_global', matches)
            self.assertNotIn('methodOnly', matches)
            self.assertEqual(result['retirement_authorized'], 0)

    def test_hash_drift_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp); mu = root/'mu'; mu.mkdir(); plugins = root/'plugins'; plugins.mkdir()
            (mu/'a.php').write_text('<?php')
            with self.assertRaisesRegex(ValueError, 'LIVE_MU_HASH_DRIFT'):
                build(mu, plugins, {'a.php': '0'*64})


if __name__ == '__main__':
    unittest.main()
