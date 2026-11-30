"""Non-authorizing exact storage preconditions for a future typed Central finalizer.

Canonical document digests are not serialized WordPress option byte digests.
No write, job completion, authority, database connection or cache invalidation.
"""
import database_finalization_review as f
import database_admission as a
import registry as r

CONTRACT='mad4b.database.atomic-receipt-precondition-review.v1'

def review(index,plan,job,claim,target,wordpress,proof312,proof313,projection,*,now=None,**observations):
    handoff=f.prepare(index,plan,job,claim,target,wordpress,proof312,proof313,now=now,**observations)
    checked=f.review_projection(handoff,projection)
    body={'contract':CONTRACT,'state':checked['state'],
          'job_id':job['job_id'],'handoff_sha256':handoff['handoff_sha256'],
          'job_document_sha256':a.digest(job),'claim_document_sha256':a.digest(claim),
          'receipt_projection_sha256':a.digest(projection),
          'exact_serialized_option_preimage_required':True,
          'same_transaction_job_pending_finish_required':True,
          'original_claim_immutable':True,'independent_postcommit_readback_required':True,
          'target_cache_lifecycle_required':True,
          'live_original_admission_verified':False,
          'live_option_preimage_verified':False,'atomic_live_commit_verified':False,
          'central_receipt_created':False,'original_313_certified':False,
          'automatic_capture_retry_allowed':False,'execution_authorized':False}
    return {**body,'review_sha256':a.digest(body)}
