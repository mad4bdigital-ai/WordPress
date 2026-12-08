import hashlib
import tempfile
import unittest
from pathlib import Path
from tools.central_mu_live_source_drift import classify


class DriftTest(unittest.TestCase):
    def test_exact_native_candidate_is_not_retirement_approval(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            mu = root/'mu'; mu.mkdir()
            native = root/'native'; native.mkdir()
            (mu/'same.php').write_bytes(b'same')
            (native/'moved.php').write_bytes(b'moved')
            sha = lambda b: hashlib.sha256(b).hexdigest()
            report = classify({'same.php': sha(b'same'), 'old.php': sha(b'moved'),
                               'different.php': sha(b'new')}, mu, [native])
            rows = {r['file']: r for r in report['rows']}
            self.assertEqual(rows['old.php']['state'], 'native_exact_candidate')
            self.assertEqual(rows['same.php']['state'], 'source_same')
            self.assertEqual(rows['different.php']['state'], 'live_only')
            self.assertEqual(report['retirement_authorized'], 0)
            self.assertTrue(all(not r['retirement_authorized'] for r in rows.values()))

    def test_live_snapshot_hash_and_version_drift(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            mu = root/'mu'; mu.mkdir()
            live = root/'live'; live.mkdir()
            (mu/'changed.php').write_text('<?php\n/**\n * Version: 1.0.0\n */\n')
            payload = b'<?php\n/**\n * Version: 1.1.0\n */\n'
            (live/'changed.php').write_bytes(payload)
            sha = hashlib.sha256(payload).hexdigest()
            report = classify({'changed.php': sha}, mu, [], live)
            row = report['rows'][0]
            self.assertEqual(row['state'], 'source_changed')
            self.assertEqual(row['version_relation'], 'different')
            self.assertEqual(row['live_version'], '1.1.0')
            self.assertFalse(row['retirement_authorized'])
            (live/'changed.php').write_bytes(b'altered')
            with self.assertRaisesRegex(ValueError, 'LIVE_SNAPSHOT_HASH_DRIFT'):
                classify({'changed.php': sha}, mu, [], live)

    def test_live_native_is_separate_from_source_candidate(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            mu = root/'mu'; mu.mkdir()
            live_native = root/'native_live'; live_native.mkdir()
            payload = b'<?php echo 1;'
            (live_native/'same.php').write_bytes(payload)
            sha = hashlib.sha256(payload).hexdigest()
            report = classify({'same.php': sha}, mu, [], None, live_native)
            self.assertTrue(report['rows'][0]['live_native_exact_match'])
            self.assertFalse(report['rows'][0]['retirement_authorized'])
            (live_native/'same.php').write_bytes(b'changed')
            report = classify({'same.php': sha}, mu, [], None, live_native)
            self.assertFalse(report['rows'][0]['live_native_exact_match'])

    def test_invalid_hash_fails_closed(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            (root/'mu').mkdir()
            with self.assertRaises(ValueError):
                classify({'bad.php': 'invalid'}, root/'mu', [])


if __name__ == '__main__':
    unittest.main()
