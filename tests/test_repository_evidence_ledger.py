import copy
import tempfile
import unittest
from pathlib import Path
import sys
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from repository_evidence_ledger import Ledger, digest


def plan(head='b'*40, tree='c'*40, dependencies=None):
    value = {'contract': 'mad4b.incremental-plugin-qualification-plan.v1',
             'base': 'a'*40, 'head': head, 'components': [
                 {'plugin': 'fixture', 'source_tree': tree, 'release_authorized': False}],
             'dependency_observation': dependencies or {},
             'regression_mapping': [], 'unscoped_changed_paths': [],
             'complete_dependency_coverage': False, 'package_verification_performed': False,
             'mandatory_ci_unchanged': True, 'tests_skipped': [], 'tests_passed_by_this_plan': [],
             'authorizing': False, 'release_authorized': False, 'deployment_authorized': False}
    value['plan_sha256'] = digest(value)
    return value


class EvidenceLedgerTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.path = Path(self.tmp.name) / 'evidence.sqlite'
        self.ledger = Ledger(self.path)
        self.addCleanup(lambda: self.ledger.close())

    def test_persistent_idempotent_record(self):
        first = self.ledger.record(plan())
        self.ledger.close()
        self.ledger = Ledger(self.path)
        second = self.ledger.record(plan())
        self.assertEqual(first['state'], 'PLAN_RECORDED')
        self.assertEqual(second['state'], 'EXACT_PLAN_ALREADY_RECORDED')
        self.assertEqual(second['stored_plan_count'], 1)
        self.assertEqual(second['operations_skipped'], [])
        self.assertEqual(self.ledger.read(plan()['plan_sha256']), plan())

    def test_matching_history_is_advisory(self):
        self.ledger.record(plan())
        receipt = self.ledger.record(plan(head='d'*40))
        row = receipt['components'][0]
        self.assertEqual(row['state'], 'HISTORICAL_OBSERVATION_MATCH')
        self.assertEqual(row['historical_matches'][0]['head'], 'b'*40)
        self.assertFalse(row['execution_reuse_authorized'])
        self.assertTrue(receipt['live_readback_required'])

    def test_source_and_dependency_changes_invalidate_match(self):
        self.ledger.record(plan())
        for new in (plan(head='d'*40, tree='e'*40),
                    plan(head='f'*40, dependencies={'changed': True})):
            self.assertEqual(self.ledger.record(new)['components'][0]['state'], 'NEW_OBSERVATION')

    def test_modified_digest_or_authorizing_plan_rejected(self):
        value = plan()
        value['head'] = 'd'*40
        with self.assertRaisesRegex(ValueError, 'digest mismatch'):
            self.ledger.record(value)
        value = plan()
        del value['plan_sha256']
        value['release_authorized'] = True
        value['plan_sha256'] = digest(value)
        with self.assertRaisesRegex(ValueError, 'non-authorizing'):
            self.ledger.record(value)
        self.assertEqual(self.ledger.db.execute('SELECT COUNT(*) FROM plans').fetchone()[0], 0)

    def test_corrupt_observation_rejected_without_partial_insert(self):
        self.ledger.record(plan())
        self.ledger.db.execute('UPDATE observations SET fingerprint=?', ('f'*64,))
        self.ledger.db.commit()
        with self.assertRaisesRegex(ValueError, 'inventory mismatch'):
            self.ledger.record(plan())
        self.assertEqual(self.ledger.db.execute('SELECT COUNT(*) FROM plans').fetchone()[0], 1)


if __name__ == '__main__':
    unittest.main()
