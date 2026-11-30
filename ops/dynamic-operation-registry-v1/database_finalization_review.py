"""Exact typed receipt handoff review, not a Central finisher or receipt store.

The existing WordPress native_finish is intentionally not called. This module
can compare a future typed receipt projection, but never trusts it as proof
of Central enrollment, independent observation or certification.
"""
import registry as r
import database_admission as a
import database_independent_evidence as e

CONTRACT='mad4b.database.original313-finalization-handoff.v1'
SNAPSHOT='mad4b.database.original313-central-receipt-projection.v1'

def prepare(index,plan,job,pending,target,wordpress,proof312,proof313,*,now=None,**observations):
    verified=e.verify(index,plan,job,pending,target,wordpress,proof312,proof313,
                      now=now,**observations)
    r.require(verified['original312_signature_verified'] is True
              and verified['original313_signature_verified'] is True
              and verified['original_313_certified'] is False
              and verified['central_receipt_created'] is False,
              'DATABASE_FINALIZATION_TYPED_VERIFICATION_REQUIRED')
    body={'contract':CONTRACT,'operation':r.BACKUP_OPERATION,
          'job_type':a.JOBTYPE,'target_scope':'database','command_format':r.DATABASE_FORMAT,
          'job_id':job['job_id'],'claim_nonce':pending['nonce'],
          'broker_host_id':job['broker_host_id'],'target_host_id':job['target_host_id'],
          **{k:proof313[k] for k in (*a.IDENTITY,'plan_sha256','command_sha256','target_sha256',
                                   'instance_key','endpoint_binding_sha256','provider_manifest_sha256',
                                   'original312_proof_sha256','artifact_sha256','capture_receipt_sha256',
                                   'restore_review_sha256','table_manifest_sha256','source_instance_id',
                                   'restore_instance_id','table_count','row_count')},
          'original313_proof_sha256':verified['proof_sha256'],
          'original313_proof_expires_epoch':proof313['expires_epoch'],
          'central_receipt_created':False,'original_313_certified':False,
          'execution_authorized':False}
    return {**body,'handoff_sha256':a.digest(body)}

def review_projection(handoff,projection):
    """Compare exact pending/finished hashes; never certify the projection.

    A missing, partial or incompatible central record must not lead to a
    replay of the backup, auto-grant, or synthetic native finish.
    """
    r.require(isinstance(handoff,dict) and handoff.get('contract')==CONTRACT
              and handoff.get('operation')==r.BACKUP_OPERATION
              and handoff.get('job_type')==a.JOBTYPE and handoff.get('target_scope')=='database'
              and handoff.get('command_format')==r.DATABASE_FORMAT
              and all(handoff.get(k) is False for k in
                      ('central_receipt_created','original_313_certified','execution_authorized'))
              and handoff.get('handoff_sha256')==a.digest({k:v for k,v in handoff.items() if k!='handoff_sha256'}),
              'DATABASE_FINALIZATION_HANDOFF_INVALID')
    if projection is None:
        state='TYPED_CENTRAL_FINALIZER_REQUIRED'
    else:
        fields={'contract','job_id','operation','job_type','target_scope','command_format',
                'pending_handoff_sha256','finished_handoff_sha256'}
        r.require(isinstance(projection,dict) and set(projection)==fields
                  and projection['contract']==SNAPSHOT
                  and all(projection[k]==handoff[k] for k in
                      ('job_id','operation','job_type','target_scope','command_format')),
                  'DATABASE_FINALIZATION_PROJECTION_SCOPE_MISMATCH')
        p,f=projection['pending_handoff_sha256'],projection['finished_handoff_sha256']
        r.require(all(x is None or a.valid_hash(x) for x in (p,f)),
                  'DATABASE_FINALIZATION_PROJECTION_DIGEST_INVALID')
        exact=handoff['handoff_sha256']
        r.require(all(x is None or x==exact for x in (p,f)),
                  'DATABASE_FINALIZATION_EXISTING_EVIDENCE_CONFLICT')
        state=('MATCHED_FINISH_REQUIRES_ORIGINAL_READBACK' if p and f else
               'PARTIAL_FINISH_REQUIRES_ORIGINAL_RECONCILIATION' if f else
               'MATCHED_PENDING_REQUIRES_ORIGINAL_FINALIZER' if p else
               'TYPED_PENDING_RECEIPT_REQUIRED')
    return {'contract':'mad4b.database.original313-finalization-review.v1','state':state,
            'job_id':handoff['job_id'],'handoff_sha256':handoff['handoff_sha256'],
            'projection_independently_verified':False,'host_execution_replayed':False,
            'automatic_capture_retry_allowed':False,'central_receipt_created':False,
            'original_313_certified':False,'execution_authorized':False}
