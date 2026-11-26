"""Candidate typed Original313 verification, no signer, dispatcher or finalizer.

Rebuild the declared evidence from an exact private artifact and the original
312 proof. A signature authenticates the bound statement, not a live backup.
"""
import base64,time
from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
import registry as r
import database_admission as a

CONTRACT='mad4b.original313.native-database-evidence.v1'

def binding(index,plan,job,pending,target,wordpress,proof312,*,capture_started,capture_finished,
            restore_observed,before,after,receipt,artifact_path,events,source,restored,record):
    from database_restore_scope_review import review_file
    r.require(all(type(x) is int for x in (capture_started,capture_finished,restore_observed))
              and 0<capture_started<=capture_finished<=restore_observed,
              'DATABASE313_TIMELINE_INVALID')
    r.require(isinstance(plan,dict) and isinstance(plan.get('endpoint_binding'),dict),
              'DATABASE313_ENDPOINT_BOUND_PLAN_REQUIRED')
    verified=a.verify_original312(index,plan,job,pending,target,proof312,
                                  wordpress=wordpress,now=capture_started)
    r.require(capture_finished<verified['expires_epoch']
              and restore_observed<job['expires_epoch'],
              'DATABASE313_CAPTURE_OR_RESTORE_OUTSIDE_WINDOW')
    review=review_file(plan['reviewed_plan'],plan['reviewed_plan']['target'],target,
                       before,after,receipt,artifact_path,events,source,restored,record)
    r.require(events[-1]['elapsed_seconds']-events[0]['elapsed_seconds']<=capture_finished-capture_started,
              'DATABASE313_FENCE_DURATION_OUTSIDE_CAPTURE_WINDOW')
    manifest=index.resolve(r.BACKUP_OPERATION)
    return {'contract':CONTRACT,'issuer':'mad4b-original313-native-database',
            'operation':r.BACKUP_OPERATION,'provider_manifest_sha256':a.digest(manifest),
            'job_id':verified['job_id'],'claim_nonce':verified['claim_nonce'],
            **{k:verified[k] for k in (*a.IDENTITY,'plan_sha256','command_sha256','target_sha256','instance_key')},
            'original312_proof_sha256':verified['proof_sha256'],
            'endpoint_binding_sha256':a.digest(plan['endpoint_binding']),
            'capture_receipt_sha256':a.digest(receipt),'fence_events_sha256':a.digest(events),
            'artifact_sha256':review['artifact_sha256'],'restore_review_sha256':a.digest(review),
            'table_manifest_sha256':review['table_manifest_sha256'],
            'source_instance_id':record['source_instance_id'],'restore_instance_id':record['restore_instance_id'],
            'table_count':review['table_count'],'row_count':review['row_count'],
            'capture_started_epoch':capture_started,'capture_finished_epoch':capture_finished,
            'restore_observed_epoch':restore_observed,'result':'DECLARED_RESTORE_SCOPE_EVIDENCE_CONSISTENT'}

def verify(index,plan,job,pending,target,wordpress,proof312,proof313,*,now=None,**observations):
    instant=int(time.time()) if now is None else now
    expected=binding(index,plan,job,pending,target,wordpress,proof312,**observations)
    r.require(isinstance(proof313,dict) and set(proof313)==set(expected)|{'issued_epoch','expires_epoch','signature'}
              and all(proof313.get(k)==v and type(proof313[k]) is type(v) for k,v in expected.items())
              and type(proof313['issued_epoch']) is int and type(proof313['expires_epoch']) is int
              and expected['restore_observed_epoch']<=proof313['issued_epoch']<=instant
              and instant<proof313['expires_epoch']<=min(proof313['issued_epoch']+120,job['expires_epoch']),
              'DATABASE313_PROOF_BINDING_OR_FRESHNESS_INVALID')
    key=index.independent_verifier_public_key
    r.require(isinstance(key,bytes) and len(key)==32 and key!=index.database_312_public_key,
              'DATABASE313_INDEPENDENT_SIGNER_REQUIRED')
    try:
        sig=base64.b64decode(proof313['signature'],validate=True)
        Ed25519PublicKey.from_public_bytes(key).verify(sig,(CONTRACT+'\n').encode()+
            r.canonical({k:v for k,v in proof313.items() if k!='signature'}))
    except (ValueError,TypeError,InvalidSignature) as exc:
        raise r.RegistryDenied('DATABASE313_SIGNATURE_INVALID') from exc
    return {'contract':CONTRACT,'state':'SIGNED_DECLARED_DATABASE_EVIDENCE_VERIFIED_PENDING_ORIGINAL_FINALIZER',
            'job_id':expected['job_id'],'plan_sha256':expected['plan_sha256'],
            'proof_sha256':a.digest(proof313),'artifact_sha256':expected['artifact_sha256'],
            'original312_signature_verified':True,'original313_signature_verified':True,
            'declared_restore_scope_consistent':True,'live_capture_independently_verified':False,
            'live_restore_verified':False,'original_313_certified':False,'central_receipt_created':False,
            'execution_authorized':False,'grant_issued':False,'migration_eligible':False}
