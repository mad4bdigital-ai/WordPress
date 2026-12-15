import unittest
from pathlib import Path
import sys
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from repository_operation_reuse import retain_plan, review_operation, CONTEXT_FIELDS
from test_repository_evidence_ledger import plan


class Store:
    def __init__(self):
        self.data = {}
        self.state = 'NEW'

    def retrieve(self, *key):
        return self.data.get(key)

    def store(self, kind, key, source, target, value):
        self.data[(kind, key, source, target)] = {'data': value, 'stale': False}

    def review_reconciliation(self, *args):
        return {'state': self.state}


class Registry:
    def __init__(self):
        self.state = 'QUALIFICATION_CANDIDATE'

    def review_qualification(self, *args):
        return {'state': self.state}


class OperationReuseTests(unittest.TestCase):
    def setUp(self):
        self.store = Store()
        self.registry = Registry()
        self.context = {field: 'a'*64 for field in CONTEXT_FIELDS}
        self.identity = dict(source='central', target='are', entity='fixture',
                             operation='reconcile', executor='native')

    def readback(self):
        return dict(self.identity, context=self.context.copy(),
                    observed_target_sha256=self.context['target_sha256'], mutation_performed=False)

    def review(self, desired='a'*64, reader=None):
        return review_operation(self.store, self.registry, **self.identity, context=self.context,
                                desired_target_sha256=desired, readback=reader)

    def test_retain_separate_history(self):
        self.assertEqual(retain_plan(self.store, plan())['state'], 'RETAINED')
        row = retain_plan(self.store, plan())
        self.assertEqual(row['state'], 'ALREADY_RETAINED')
        self.assertFalse(row['site_operation_completed'])
        self.assertEqual(len(self.store.data), 1)

    def test_history_requires_current_read(self):
        self.store.state = 'REUSE_EVIDENCE_CANDIDATE'
        self.assertEqual(self.review()['state'], 'CURRENT_READBACK_REQUIRED')

    def test_current_parity_is_only_proposal(self):
        row = self.review(reader=self.readback)
        self.assertEqual(row['state'], 'CURRENT_PARITY_NO_WRITE_PROPOSED')
        self.assertFalse(row['write_proposed'])
        self.assertFalse(row['skip_write'])
        self.assertFalse(row['closure_verified'])

    def test_unknown_outcome_not_replayed(self):
        self.store.state = 'INDEPENDENT_READBACK_REQUIRED'
        self.assertEqual(self.review(reader=lambda: self.fail('unexpected read'))['state'],
                         'RECOVERY_REQUIRED_BEFORE_REPLAY')

    def test_changed_context_requires_readback(self):
        def changed():
            row = self.readback()
            row['context']['dependencies_sha256'] = 'b'*64
            return row
        self.assertEqual(self.review(reader=changed)['state'], 'READBACK_CONTEXT_CHANGED_OR_UNVERIFIED')

    def test_drift_requalification(self):
        self.registry.state = 'REQUALIFICATION_REQUIRED'
        self.assertEqual(self.review('b'*64, self.readback)['state'], 'REQUALIFICATION_REQUIRED')
        self.registry.state = 'QUALIFICATION_CANDIDATE'
        self.assertEqual(self.review('b'*64, self.readback)['state'], 'CURRENT_DRIFT_PLAN_REQUIRED')


if __name__ == '__main__':
    unittest.main()
