import importlib.util
import pathlib
import tempfile
import unittest

P = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_asset_ownership_audit.py'
spec = importlib.util.spec_from_file_location('asset_audit', P)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class AssetOwnershipAuditTest(unittest.TestCase):
    def test_overlap_and_runtime_requirements(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = pathlib.Path(tmp)
            for mode in ('reference', 'variant'):
                for folder in ('wp-content/mu-plugins', 'wp-content/plugins/mad4b-experience'):
                    target = root / mode / folder / 'asset.php'
                    target.parent.mkdir(parents=True, exist_ok=True)
                    target.write_text("<?php wp_enqueue_script('company-header-context-controls', '/asset.js');")
            result = module.audit(root/'reference', root/'variant', {})
            self.assertEqual(result['static_overlap_count'], 1)
            self.assertFalse(result['header_runtime_qualified'])
            self.assertFalse(result['release_authorized'])

    def test_browser_evidence_does_not_authorize_all_handles(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = pathlib.Path(tmp)
            for mode in ('reference', 'variant'):
                for folder in ('wp-content/mu-plugins', 'wp-content/plugins/mad4b-experience'):
                    (root/mode/folder).mkdir(parents=True)
            browser = {mode: {'market_script_state': {'scriptTags': ['https://example.test/header-context-controls.js'],
                       'roots': [{'init': '1'}], 'routes': 'object'}} for mode in ('reference', 'variant')}
            result = module.audit(root/'reference', root/'variant', browser)
            self.assertTrue(result['header_runtime_qualified'])
            self.assertFalse(result['all_handles_runtime_qualified'])
            self.assertFalse(result['release_authorized'])


if __name__ == '__main__':
    unittest.main()
