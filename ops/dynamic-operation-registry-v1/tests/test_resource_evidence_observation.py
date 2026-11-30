import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import catalog_observation as c
class ResourceObservation(unittest.TestCase):
    def fixture(self):
        p=Path(__file__).resolve().parents[2]/'company-reconcile/resource-inventory-v1'
        sys.path.insert(0,str(p))
        try:
            from unified_resource_review import combine
            registry={'tours-central:staging':{'company':'tours-central','environment':'staging','site_uuid':'fixture-source','origin':'https://source.invalid'},
                      'fixture:production':{'company':'fixture','environment':'production','site_uuid':'fixture-target','origin':'https://target.invalid'}}
            return combine('a'*40,registry,{}),registry
        finally:sys.path.remove(str(p))
    def test_preserves_historical_generation(self):
        doc,registry=self.fixture()
        r=c.prepare_resource_evidence_observation(doc,registry,'b'*40)
        self.assertFalse(r['source_generation_matches'])
        self.assertFalse(r['published'])
        self.assertFalse(r['fresh_live_observation'])
        self.assertEqual(r['evidence_source_commit'],'a'*40)
    def test_registry_drift_and_report_tamper_rejected(self):
        doc,registry=self.fixture()
        with self.assertRaises(ValueError):c.prepare_resource_evidence_observation(doc,{},'a'*40)
        with self.assertRaises(ValueError):c.prepare_resource_evidence_observation(dict(doc,source_commit='b'*40),registry,'a'*40)
    def test_matching_generation_does_not_authorize(self):
        doc,registry=self.fixture()
        r=c.prepare_resource_evidence_observation(doc,registry,'a'*40)
        self.assertTrue(r['source_generation_matches'])
        self.assertFalse(r['authorizing'])
        self.assertFalse(r['execution_performed'])

    def test_exact_event_reuse_preserves_preparation_epoch(self):
        doc,registry=self.fixture()
        first=c.resource_evidence_event(doc,registry,'a'*40)
        old=dict(first['observation'],prepared_at=1)
        replay=c.resource_evidence_event(doc,registry,'a'*40,old)
        self.assertEqual(replay['state'],'EXACT_OBSERVATION_ALREADY_PREPARED')
        self.assertEqual(replay['observation'],old)
        self.assertFalse(replay['published'])
        self.assertFalse(replay['scheduler_invoked'])
        changed=c.resource_evidence_event(doc,registry,'b'*40,old)
        self.assertEqual(changed['state'],'NEW_OBSERVATION_PREPARED')
        self.assertFalse(changed['observation']['source_generation_matches'])
    def test_event_refuses_authorizing_previous_reuse(self):
        doc,registry=self.fixture()
        first=c.resource_evidence_event(doc,registry,'a'*40)
        bad=dict(first['observation'],authorizing=True)
        second=c.resource_evidence_event(doc,registry,'a'*40,bad)
        self.assertEqual(second['state'],'NEW_OBSERVATION_PREPARED')
        self.assertFalse(second['observation']['authorizing'])
