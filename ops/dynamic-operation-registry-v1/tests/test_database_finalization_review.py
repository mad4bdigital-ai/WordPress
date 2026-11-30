import unittest
import test_database_independent_evidence as fixture
import database_finalization_review as f
import database_admission as a
import registry as r

class FinalizationReview(unittest.TestCase):
    def setUp(self):
        self.fx=fixture.IndependentEvidence();self.fx.setUp();self.addCleanup(self.fx.doCleanups)
        self.proof=self.fx.sign()
        self.h=self.prepare()
    def prepare(self):
        return f.prepare(*self.fx.args(),self.proof,now=1040,**self.fx.obs)
    def projection(self,pending=None,finished=None):
        return {'contract':f.SNAPSHOT,**{k:self.h[k] for k in
                 ('job_id','operation','job_type','target_scope','command_format')},
                'pending_handoff_sha256':pending,'finished_handoff_sha256':finished}
    def test_deterministic_exact_handoff(self):
        self.assertEqual(self.prepare(),self.h)
        self.assertEqual(self.h['original313_proof_sha256'],a.digest(self.proof))
        self.assertFalse(self.h['central_receipt_created'])
    def test_missing_typed_finalizer(self):
        self.assertEqual(f.review_projection(self.h,None)['state'],'TYPED_CENTRAL_FINALIZER_REQUIRED')
    def test_same_pending(self):
        p=self.projection(self.h['handoff_sha256'])
        self.assertEqual(f.review_projection(self.h,p)['state'],'MATCHED_PENDING_REQUIRES_ORIGINAL_FINALIZER')
    def test_same_finished_does_not_certify(self):
        p=self.projection(self.h['handoff_sha256'],self.h['handoff_sha256'])
        out=f.review_projection(self.h,p)
        self.assertEqual(out['state'],'MATCHED_FINISH_REQUIRES_ORIGINAL_READBACK')
        for k in ('projection_independently_verified','original_313_certified','central_receipt_created',
                  'execution_authorized','automatic_capture_retry_allowed'):
            self.assertFalse(out[k])
    def test_partial_finish(self):
        p=self.projection(None,self.h['handoff_sha256'])
        self.assertEqual(f.review_projection(self.h,p)['state'],'PARTIAL_FINISH_REQUIRES_ORIGINAL_RECONCILIATION')
    def test_conflicting_evidence(self):
        for p in (self.projection('f'*64),self.projection(self.h['handoff_sha256'],'f'*64)):
            with self.assertRaisesRegex(r.RegistryDenied,'EXISTING_EVIDENCE_CONFLICT'):f.review_projection(self.h,p)
    def test_legacy_projection_not_accepted(self):
        p=self.projection();p['target_scope']='wordpress'
        with self.assertRaisesRegex(r.RegistryDenied,'SCOPE_MISMATCH'):f.review_projection(self.h,p)
    def test_changed_job(self):
        p=self.projection();p['job_id']='f'*32
        with self.assertRaisesRegex(r.RegistryDenied,'SCOPE_MISMATCH'):f.review_projection(self.h,p)
    def test_unexpected_authority(self):
        p=self.projection();p['original_313_certified']=True
        with self.assertRaisesRegex(r.RegistryDenied,'SCOPE_MISMATCH'):f.review_projection(self.h,p)
    def test_changed_handoff(self):
        self.h['artifact_sha256']='f'*64
        with self.assertRaisesRegex(r.RegistryDenied,'HANDOFF_INVALID'):f.review_projection(self.h,None)
    def test_replaced_artifact_denies_prepare(self):
        import gzip
        self.fx.path.write_bytes(gzip.compress(b'other'))
        with self.assertRaisesRegex(ValueError,'ARTIFACT_MISMATCH'):self.prepare()
    def test_different_signed_statement_not_same_handoff(self):
        self.proof=self.fx.sign({'issued_epoch':1032})
        other=self.prepare()
        self.assertNotEqual(other['handoff_sha256'],self.h['handoff_sha256'])
        with self.assertRaisesRegex(r.RegistryDenied,'EXISTING_EVIDENCE_CONFLICT'):
            f.review_projection(other,self.projection(self.h['handoff_sha256']))
