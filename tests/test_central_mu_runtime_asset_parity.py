import importlib.util
import pathlib
import unittest

P = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_runtime_asset_parity.py'
spec = importlib.util.spec_from_file_location('runtime_asset_parity', P)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class RuntimeAssetParityTest(unittest.TestCase):
    def test_host_normalization(self):
        self.assertEqual(module.normalize_src('http://localhost:18081/a.js?v=1'), '/a.js?v=1')

    def test_empty_evidence_fails_closed(self):
        result = module.evaluate({}, {}, {})
        self.assertFalse(result['runtime_parity_verified'])

    def test_different_source_blocks(self):
        ref = {'script': {'foo': {'src': '/a.js', 'queued': True, 'done': True}}}
        var = {'script': {'foo': {'src': '/b.js', 'queued': True, 'done': True}}}
        result = module.evaluate(ref, var, {})
        self.assertIn('script:foo', result['differences'])
        self.assertFalse(result['runtime_parity_verified'])

    def test_done_without_browser_evidence_blocks(self):
        assets = {'script': {x.split(':')[1]: {'src': '/wp-content/plugins/mad4b-experience/a.js', 'queued': True, 'done': True} for x in module.CRITICAL}}
        result = module.evaluate(assets, assets, {})
        self.assertFalse(result['runtime_parity_verified'])


if __name__ == '__main__':
    unittest.main()
