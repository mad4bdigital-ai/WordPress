import importlib.util
import pathlib
import tempfile
import unittest

P = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_media_parity.py'
spec = importlib.util.spec_from_file_location('media_parity', P)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class MediaParityTest(unittest.TestCase):
    def test_missing_both_is_not_parity(self):
        with tempfile.TemporaryDirectory() as d:
            result = module.evaluate(d, d, ['/wp-content/uploads/a.jpg'])
            self.assertFalse(result['qualified'])
            self.assertEqual(len(result['missing']), 1)

    def test_identical_content_is_parity(self):
        with tempfile.TemporaryDirectory() as d:
            root = pathlib.Path(d)
            for name in ('reference', 'variant'):
                p = root/name/'wp-content/uploads/a.jpg'
                p.parent.mkdir(parents=True)
                p.write_bytes(b'same')
            result = module.evaluate(root/'reference', root/'variant', ['/wp-content/uploads/a.jpg'])
            self.assertTrue(result['qualified'])

    def test_different_content_fails(self):
        with tempfile.TemporaryDirectory() as d:
            root = pathlib.Path(d)
            for name, data in (('reference', b'a'), ('variant', b'b')):
                p = root/name/'wp-content/uploads/a.jpg'
                p.parent.mkdir(parents=True)
                p.write_bytes(data)
            result = module.evaluate(root/'reference', root/'variant', ['/wp-content/uploads/a.jpg'])
            self.assertEqual(len(result['content_mismatch']), 1)
            self.assertFalse(result['qualified'])


if __name__ == '__main__':
    unittest.main()
