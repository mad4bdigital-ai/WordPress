import unittest
import original305_recurrent_incident_review as r
import original305_incident_signed_review_v2 as m
class RecurrentIncident(unittest.TestCase):
    def setUp(self):
        self.old=b'archived'
        self.context={'current_registry_provenance_verified':True,'historical_transition_documented':True,
                      'roles_verified':['original305','original312','original313'],'legacy_hold_sha256':'a'*64,
                      'registry_sha256':'b'*64,'historical_transition_signature_verified':False,
                      'incident_closed':False,'host_release_authorized':False}
        self.obs={'legacy_hold_present':True,'legacy_hold_sha256':'a'*64,'hold_cleared':False,
                  'signer_invoked':False,'wordpress_changed':False,'host_release_authorized':False,
                  'timer_state':'enabled','signed_readiness_admitted':False}
        self.receipt={'contract':'mad4b.original305.manually-reviewed-signed-readiness-hold.v1',
                      'state':'ORIGINAL305_AMBIGUOUS_READINESS_INCIDENT_ARCHIVED','original_hold_archived':True,
                      'evidence':{'hold_sha256':m.digest(self.old)},'original305_grants_created':0,
                      'production_content_mutated':False}
    def go(self):return r.classify(self.context,self.obs,self.receipt,self.old)
    def test_new_incident_not_old_approval(self):
        v=self.go()
        self.assertEqual(v['state'],'DISTINCT_RECURRENT_HOLD')
        self.assertFalse(v['prior_receipt_applies_to_current_hold'])
        self.assertFalse(v['automatic_retry_allowed'])
    def test_archive_drift(self):
        self.old=b'drift'
        with self.assertRaisesRegex(ValueError,'ARCHIVED_INCIDENT_EVIDENCE_INVALID'):self.go()
    def test_new_registry_provenance_missing(self):
        self.context['current_registry_provenance_verified']=False
        with self.assertRaisesRegex(ValueError,'CURRENT_INCIDENT_EVIDENCE_UNVERIFIED'):self.go()
    def test_same_marker_never_authorizes(self):
        self.context['legacy_hold_sha256']=self.obs['legacy_hold_sha256']=m.digest(self.old)
        self.assertFalse(self.go()['prior_receipt_applies_to_current_hold'])
    def test_context_is_not_approval(self):
        self.context['host_release_authorized']=True
        with self.assertRaisesRegex(ValueError,'NONAUTHORIZING'):self.go()
