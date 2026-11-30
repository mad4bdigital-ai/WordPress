import unittest
import original305_runtime_observer_v2 as m
import test_original305_runtime_observer_v2 as fixtures
class ContextTelemetry(unittest.TestCase):
    setUp=fixtures.ObserverTests.setUp
    def context(self):
        return {'contract':'mad4b.original305.current-incident-review-context.v1',
                'state':'CURRENT_INCIDENT_CONTEXT_READY_FOR_INDEPENDENT_REVIEW',
                'registry_sha256':m.sha(self.reg),'legacy_hold_sha256':m.sha(self.hold),
                'roles_verified':['original305','original312','original313'],
                'current_registry_provenance_verified':True,'historical_transition_documented':True,
                **dict.fromkeys(('historical_transition_signature_verified','review_request_issued',
                'incident_closed','automatic_retry_allowed','host_release_authorized','mutation_performed'),False)}
    def observe(self,reader):
        self.reg.write_text('different-registry')
        safe=dict(self.safe,original_v8_registry_exact=False,state='ORIGINAL_REGISTRY_CHANGED_HOLD')
        return m.observe(clock=lambda:1234,triage_reader=lambda:safe,context_reader=reader)
    def test_bound_context_does_not_change_hold_state(self):
        r=self.observe(self.context)
        self.assertEqual(r['state'],'ORIGINAL_REGISTRY_CHANGED_HOLD')
        self.assertTrue(r['current_incident_context']['current_registry_provenance_verified'])
        self.assertFalse(r['host_release_authorized'])
        self.assertFalse(r['incident_closed'])
    def test_missing_context_retains_legacy_observation(self):
        self.assertIsNone(self.observe(lambda:None)['current_incident_context'])
    def test_wrong_hold_or_claimed_authority_rejected(self):
        for field,value in [('legacy_hold_sha256','0'*64),('host_release_authorized',True)]:
            with self.subTest(field=field):
                self.assertIsNone(self.observe(lambda:dict(self.context(),**{field:value}))['current_incident_context'])
    def test_context_read_race_rejected(self):
        def drift():
            v=self.context();self.reg.write_text('other');return v
        with self.assertRaisesRegex(m.ObserverDenied,'CONTEXT_CHANGED'):self.observe(drift)
