"""Regression contract for source-preserving CCT migration readiness."""
import importlib.util
from pathlib import Path
import unittest

MODULE = Path(__file__).resolve().parents[1] / 'tools/mad4b_media_source_parity.py'
spec = importlib.util.spec_from_file_location('mad4b_media_source_parity', MODULE)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class MediaRightsPreflightTests(unittest.TestCase):
    def test_draft_status_preserved_and_mapped_identity(self):
        result = module.preflight_media_rights_cct(
            [{'credit_key': 'photo-1', 'cct_status': 'draft', 'attachment_id': 12}],
            {'12': 800}, True)
        self.assertEqual(result['status'], 'ready_for_reviewed_import')
        self.assertTrue(result['preserve_source_cct_status'])
        self.assertEqual(result['mapped_attachment_references'], 1)

    def test_missing_cct_and_attachment_blocks(self):
        result = module.preflight_media_rights_cct(
            [{'credit_key': 'photo-1', 'cct_status': 'draft', 'attachment_id': 12}],
            {}, False)
        self.assertEqual(result['status'], 'hold')
        self.assertEqual({x['reason'] for x in result['issues']},
                         {'unresolved_attachment_identity', 'destination_cct_not_registered'})

    def test_duplicate_key_and_missing_status_block(self):
        rows = [{'credit_key': 'x', 'cct_status': 'draft'},
                {'credit_key': 'x', 'cct_status': ''}]
        result = module.preflight_media_rights_cct(rows, {}, True)
        self.assertEqual(result['status'], 'hold')
        self.assertEqual(len(result['issues']), 2)

    def test_boolean_and_zero_are_not_attachment_ids(self):
        rows = [{'credit_key': 'x', 'cct_status': 'publish', 'attachment_id': 4}]
        for target in (True, 0, -1):
            self.assertEqual(module.preflight_media_rights_cct(rows, {'4': target}, True)['status'], 'hold')


if __name__ == '__main__':
    unittest.main()
