import importlib.util
import pathlib
import tempfile
import unittest

P = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_missing_media_recovery_plan.py'
spec = importlib.util.spec_from_file_location('media_recovery', P)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class MediaRecoveryTest(unittest.TestCase):
    def test_missing_source_is_not_authorized(self):
        result = module.build({'missing': ['/wp-content/uploads/a.jpg']})
        self.assertFalse(result['items'][0]['safe_to_restore'])
        self.assertFalse(result['release_authorized'])

    def test_exact_source_discovered(self):
        with tempfile.TemporaryDirectory() as tmp:
            p = pathlib.Path(tmp)/'wp-content/uploads/a.jpg'
            p.parent.mkdir(parents=True)
            p.write_bytes(b'original')
            result = module.build({'missing': ['/wp-content/uploads/a.jpg']}, source_root=tmp)
            self.assertEqual(result['exact_source_available'], 1)

    def test_reject_traversal(self):
        with self.assertRaises(ValueError):
            module.build({'missing': ['/wp-content/uploads/../private']})


if __name__ == '__main__':
    unittest.main()
