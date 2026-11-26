import unittest
import test_database_finalization_review as fixture
import database_atomic_receipt_review as a
import database_admission as d
import registry as r

class AtomicReceiptReview(unittest.TestCase):
    def setUp(self):
        self.f=fixture.FinalizationReview();self.f.setUp();self.addCleanup(self.f.doCleanups)
        self.projection=self.f.projection(self.f.h['handoff_sha256'])
    def go(self):
        return a.review(*self.f.fx.args(),self.f.proof,self.projection,now=1040,**self.f.fx.obs)
    def test_exact_logical_preconditions_not_live_authority(self):
        result=self.go()
        self.assertEqual(result['state'],'MATCHED_PENDING_REQUIRES_ORIGINAL_FINALIZER')
        self.assertEqual(result['job_document_sha256'],d.digest(self.f.fx.f.job))
        self.assertEqual(result['claim_document_sha256'],d.digest(self.f.fx.f.pending))
        self.assertTrue(result['same_transaction_job_pending_finish_required'])
        self.assertTrue(result['exact_serialized_option_preimage_required'])
        for k in ('original_313_certified','central_receipt_created','atomic_live_commit_verified',
                  'live_option_preimage_verified','execution_authorized','automatic_capture_retry_allowed'):
            self.assertFalse(result[k])
    def test_pending_projection_drift_rejected(self):
        self.projection['pending_handoff_sha256']='f'*64
        with self.assertRaisesRegex(r.RegistryDenied,'EXISTING_EVIDENCE_CONFLICT'):self.go()
    def test_claim_drift_rejected(self):
        self.f.fx.f.pending['nonce']='f'*32
        with self.assertRaises(r.RegistryDenied):self.go()
    def test_full_projection_still_needs_original_readback(self):
        self.projection['finished_handoff_sha256']=self.f.h['handoff_sha256']
        self.assertEqual(self.go()['state'],'MATCHED_FINISH_REQUIRES_ORIGINAL_READBACK')
    def test_partial_finish_not_retry(self):
        self.projection['pending_handoff_sha256']=None
        self.projection['finished_handoff_sha256']=self.f.h['handoff_sha256']
        out=self.go()
        self.assertEqual(out['state'],'PARTIAL_FINISH_REQUIRES_ORIGINAL_RECONCILIATION')
        self.assertFalse(out['automatic_capture_retry_allowed'])
