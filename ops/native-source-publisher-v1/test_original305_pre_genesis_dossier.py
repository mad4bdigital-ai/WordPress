import json,unittest
from unittest.mock import patch
import original305_pre_genesis_dossier as d
class DossierTests(unittest.TestCase):
    def setUp(self):
        def idx(rows):
            return d.canonical({'installed_by_first_party':True,'contract':'fixture',
                 'host_resource_312_public_key_b64':'fixture312','independent_verifier_public_key_b64':'fixture313',
                 'providers':[{'manifest':k,'sha256':v} for k,v in rows.items()]})
        self.a=idx({'a':'a'*64});self.b=idx({'a':'a'*64,'b':'b'*64});self.c=idx({'a':'a'*64,'b':'c'*64})
        self.h=d.canonical({'contract':'mad4b.original305-enrolled-readiness-supervisor.v7',
                  'state':'AMBIGUOUS_SIGNED_WRITE_HOLD','reason_code':'ISSUER_SIGNED_RESULT_UNCONFIRMED',
                  'automatic_retry_allowed':False})
        self.history={'contract':'mad4b.original305.registry-transition-incident-evidence.v1',
                 'hold_sha256':d.digest(self.h),'authorizing':False,'release_authorized':False,
                 'original_v8_index':{'sha256':d.digest(self.a)},'v85_index':{'sha256':d.digest(self.b)},
                 'v87_index':{'sha256':d.digest(self.c)}}
        self.cov={'current_registry_provenance_verified':True,'historical_index_covered':False,
                  'historical_transition_documented':True,'historical_transition_signature_verified':False,
                  'authorization_conferred':False,'hold_sha256':d.digest(self.h),
                  'current_index_sha256':d.digest(self.c),'historical_index_sha256':d.digest(self.a)}
        self.hashes={'a':'a'*64,'b':'c'*64}
    def go(self):
        with patch.object(d,'INDEX_PIN',d.digest(self.a)):
            return d.assemble(self.h,self.c,d.canonical(self.history),self.a,self.b,self.cov,self.hashes)
    def test_compare_real_bytes(self):
        r=self.go()
        self.assertEqual(r['manifest_comparison']['added_in_intermediate'],['b'])
        self.assertEqual(r['manifest_comparison']['changed_after_intermediate'],['b'])
        self.assertFalse(r['review_request_issued'])
        self.assertFalse(r['host_release_authorized'])
        sha=r.pop('dossier_sha256')
        self.assertEqual(sha,d.digest(d.canonical(r)))
    def test_wrong_hold(self):
        self.cov['hold_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'EXACT_PRE_GENESIS'):self.go()
    def test_missing_current_manifest(self):
        del self.hashes['b']
        with self.assertRaisesRegex(ValueError,'READBACK_MISMATCH'):self.go()
    def test_original_manifest_changed(self):
        a,b,c=map(json.loads,(self.a,self.b,self.c))
        c['providers'][0]['sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'ORIGINAL_PROVIDER_CHANGED'):d.compare(a,b,c)
    def test_original_role_changed(self):
        a,b,c=map(json.loads,(self.a,self.b,self.c))
        c['host_resource_312_public_key_b64']='different'
        with self.assertRaisesRegex(ValueError,'ROLE_OR_CONTRACT_CHANGED'):d.compare(a,b,c)
    def test_signed_history_claim_not_accepted(self):
        self.cov['historical_transition_signature_verified']=True
        with self.assertRaises(ValueError):self.go()

    def test_handoff_preserves_independent_authority_boundary(self):
        dossier=self.go()
        context={'contract':'mad4b.original305.current-incident-review-context.v1',
                 'state':'CURRENT_INCIDENT_CONTEXT_READY_FOR_INDEPENDENT_REVIEW',
                 'legacy_hold_sha256':dossier['hold_sha256'],'registry_sha256':dossier['current_index_sha256'],
                 'roles_verified':['original305','original312','original313'],
                 'current_registry_provenance_verified':True,'historical_transition_documented':True,
                 'supervisor_sha256':'a'*64,'service_unit_sha256':'b'*64,'review_request_issued':False}
        recurrence={'contract':'mad4b.original305.recurrent-incident-review.v1','state':'DISTINCT_RECURRENT_HOLD',
                    'current_hold_sha256':dossier['hold_sha256'],'current_registry_sha256':dossier['current_index_sha256'],
                    'prior_receipt_applies_to_current_hold':False,'exact_failed_attempt_nonce_available':False}
        for row in (context,recurrence):
            for key in ('historical_transition_signature_verified','incident_closed','automatic_retry_allowed','host_release_authorized','mutation_performed'):
                row[key]=False
        result=d.handoff(dossier,context,recurrence)
        self.assertFalse(result['authorizing'])
        self.assertFalse(result['ticket_created'])
        self.assertFalse(result['host_release_authorized'])
        self.assertEqual(result['supervisor_sha256'],context['supervisor_sha256'])
        with self.assertRaises(ValueError):d.handoff(dossier,dict(context,registry_sha256='f'*64),recurrence)
        with self.assertRaises(ValueError):d.handoff(dossier,context,dict(recurrence,prior_receipt_applies_to_current_hold=True))
        with self.assertRaises(ValueError):d.handoff(dossier,dict(context,host_release_authorized=True),recurrence)
