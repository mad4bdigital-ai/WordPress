"""Regression contract for source-preserving CCT migration readiness."""
import importlib.util
from pathlib import Path
import unittest

MODULE = Path(__file__).resolve().parents[1] / 'tools/mad4b_media_source_parity.py'
spec = importlib.util.spec_from_file_location('mad4b_media_source_parity', MODULE)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class MediaRightsPreflightTests(unittest.TestCase):
    @staticmethod
    def valid_schema():
        names = ('credit_key', 'subject', 'author', 'source_url', 'license_url',
                 'license_label', 'source_sha256', 'attachment_id', 'cct_status',
                 'cct_author_id', 'cct_created', 'cct_modified')
        args = {'capability': 'manage_options'}
        args.update({'rest_' + x + '_enabled': False for x in ('get', 'put', 'post', 'delete')})
        return {'slug': 'media_rights', 'args': args,
                'fields': [{'name': x} for x in names]}

    def test_rest_enabled_source_schema_is_rejected(self):
        cct = self.valid_schema()
        cct['args']['rest_get_enabled'] = True
        self.assertIn('source_cct_rest_get_not_disabled', module.validate_media_rights_schema(cct))

    def test_missing_field_source_schema_is_rejected(self):
        cct = self.valid_schema()
        cct['fields'].pop()
        self.assertIn('missing_source_cct_fields', module.validate_media_rights_schema(cct))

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

    def test_snapshot_bridge_preserves_source_statuses(self):
        snapshot = {'contract': 'mad4b.media-rights.source-snapshot.v1', 'cct': self.valid_schema(), 'rows': [
            {'credit_key': 'one', 'cct_status': 'draft', 'attachment_id': 10},
            {'credit_key': 'two', 'cct_status': 'publish', 'attachment_id': 11}]}
        resolution = {'exact_id_and_path': [{'source_id': 10, 'target_id': 20}],
                      'unique_path': [{'source_id': 11, 'target_id': 21}], 'missing': []}
        result = module.media_rights_snapshot_preflight(snapshot, resolution, True)
        self.assertEqual(result['status'], 'ready_for_reviewed_import')
        self.assertEqual(result['source_status_counts'], {'draft': 1, 'publish': 1})

    def test_snapshot_bridge_conflicting_identity_blocks(self):
        snapshot = {'contract': 'mad4b.media-rights.source-snapshot.v1', 'cct': self.valid_schema(), 'rows': [
            {'credit_key': 'one', 'cct_status': 'draft', 'attachment_id': 10}]}
        resolution = {'exact_id_and_path': [{'source_id': 10, 'target_id': 20}],
                      'unique_path': [{'source_id': 10, 'target_id': 21}]}
        result = module.media_rights_snapshot_preflight(snapshot, resolution, True)
        self.assertEqual(result['status'], 'hold')
        self.assertIn('conflicting_attachment_mapping', [x['reason'] for x in result['issues']])

    def test_resolution_row_must_match_source_attachment(self):
        snapshot = {'contract': 'mad4b.media-rights.source-snapshot.v1',
                    'cct': self.valid_schema(),
                    'rows': [{'_ID': '1', 'credit_key': 'a', 'cct_status': 'draft', 'attachment_id': 7}]}
        resolution = {'exact_id_and_path': [{'row': 1, 'source_id': 8, 'target_id': 9}],
                      'unique_path': [], 'missing': []}
        result = module.media_rights_snapshot_preflight(snapshot, resolution, True)
        self.assertIn('resolution_row_source_mismatch', [x['reason'] for x in result['issues']])

    def test_binary_equality_does_not_imply_attachment_exists(self):
        binary = {'contract': 'mad4b.media-rights-binary-evidence.v1', 'count': 1,
                  'results': [{'bucket': 'missing',
                               'source': {'sha256': 'a' * 64, 'size': 20},
                               'target': {'sha256': 'a' * 64, 'size': 20}}]}
        result = module.media_rights_binary_evidence_preflight(binary)
        self.assertEqual(result['counts']['file_present_attachment_unresolved'], 1)

    def test_missing_destination_file_blocks_binary_readiness(self):
        binary = {'contract': 'mad4b.media-rights-binary-evidence.v1', 'count': 1,
                  'results': [{'bucket': 'missing',
                               'source': {'sha256': 'a' * 64, 'size': 20}, 'target': None}]}
        result = module.media_rights_binary_evidence_preflight(binary)
        self.assertEqual(result['status'], 'hold_for_binary_reconciliation')

    def test_unknown_status_is_blocked(self):
        result = module.preflight_media_rights_cct(
            [{'credit_key': 'a', 'cct_status': 'trash', 'attachment_id': 1}], {'1': 2}, True)
        self.assertEqual(result['status'], 'hold')

    def test_boolean_and_zero_are_not_attachment_ids(self):
        rows = [{'credit_key': 'x', 'cct_status': 'publish', 'attachment_id': 4}]
        for target in (True, 0, -1):
            self.assertEqual(module.preflight_media_rights_cct(rows, {'4': target}, True)['status'], 'hold')


if __name__ == '__main__':
    unittest.main()
