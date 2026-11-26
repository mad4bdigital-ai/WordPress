"""Non-authorizing exact contract review for an independent receipt-only verifier.

This module cannot sign, ingest, issue, claim, dispatch or persist anything.
Input documents are observations, not independently authenticated authority.
The original signer must independently re-observe and verify all evidence.
"""
import re
import registry
import admission

OP='company.code.release.receipt.reconcile'
CONTRACT='mad4b.original313.receipt-only-handoff-review.v1'
def need(ok,reason):
    registry.require(ok,reason)

def review(index,plan,job,claim,authority,grant,observation,*,now):
    need(type(now) is int and now>0,'RECOVERY_HANDOFF_CLOCK_INVALID')
    candidate=admission.resolve_claimed(index,OP,plan,job,claim,now=now)
    admission.verify_claimed_312(candidate,authority,now=now)
    need(plan.get('action')=='receipt_only_readback' and
         all(plan.get(k) is False for k in ('production_mutation_allowed','old_grant_reauthorized','original_313_certified')),
         'RECOVERY_HANDOFF_PLAN_SCOPE_INVALID')
    need(re.fullmatch('[a-f0-9]{32}',str(plan.get('original_job_id',''))) and
         plan['original_job_id']!=candidate['job_id'],'RECOVERY_HANDOFF_OLD_JOB_INVALID')
    for field in ('grant_id','transport_id'):
        value=job.get(field)
        need(isinstance(value,str) and 1<=len(value)<=128 and
             authority.get(field)==value and grant.get('original_305_'+field)==value,
             'RECOVERY_HANDOFF_TRANSPORT_MISMATCH')
    need(grant.get('contract')=='mad4b.company-code-release.receipt-recovery-authority.v1' and
         grant.get('action')=='receipt_only_readback' and grant.get('operation_id')==OP and
         grant.get('job_id')==candidate['job_id'] and grant.get('command_sha256')==candidate['command_sha256'] and
         all(grant.get(k)==plan.get(k) for k in ('company','environment','site_uuid','origin','plan_sha256','original_job_id','original_plan_sha256')) and
         all(grant.get(k) is False for k in ('production_mutation_allowed','schema_ddl_allowed','old_grant_reauthorized','original_313_certified')),
         'RECOVERY_HANDOFF_GRANT_SCOPE_INVALID')
    artifacts=plan.get('original_signed_artifact_hashes',{})
    need(isinstance(artifacts,dict) and grant.get('historical_grant_sha256')==artifacts.get('original_grant_sha256') and
         grant.get('historical_host_receipt_sha256')==artifacts.get('original_host_receipt_sha256'),
         'RECOVERY_HANDOFF_HISTORICAL_ARTIFACT_MISMATCH')
    need(observation.get('contract')=='mad4b.original306.receipt-only-evidence.v1' and
         observation.get('state')=='RECEIPT_ONLY_POSTIMAGE_VERIFIED_PENDING_ORIGINAL_313' and
         observation.get('job_id')==candidate['job_id'] and
         all(observation.get(k)==plan.get(k) for k in ('plan_sha256','original_job_id')) and
         all(observation.get(k) is False for k in ('original_313_certified','production_mutation','job_replayed','authorizing','reservation_created')) and
         observation.get('readback_sha256')==registry.sha(registry.canonical(plan)),
         'RECOVERY_HANDOFF_READBACK_MISMATCH')
    bindings={'operation_id':OP,'job_id':candidate['job_id'],'original_job_id':plan['original_job_id'],
              'company':candidate['company'],'environment':candidate['environment'],
              'site_uuid':candidate['site_uuid'],'origin':candidate['origin'],'target_id':authority['target_id'],
              'grant_id':job['grant_id'],'transport_id':job['transport_id'],
              'command_sha256':candidate['command_sha256'],'plan_sha256':plan['plan_sha256'],
              'old_plan_sha256':plan['original_plan_sha256'],'readback_sha256':observation['readback_sha256'],
              'old_grant_sha256':artifacts.get('original_grant_sha256'),
              'old_host_receipt_sha256':artifacts.get('original_host_receipt_sha256')}
    for k in ('command_sha256','plan_sha256','old_plan_sha256','readback_sha256','old_grant_sha256','old_host_receipt_sha256'):
        need(isinstance(bindings[k],str) and registry.SHA.fullmatch(bindings[k]),
             'RECOVERY_HANDOFF_DIGEST_INVALID')
    return {'contract':CONTRACT,'state':'MATCHED_DECLARED_BINDINGS_PENDING_INDEPENDENT_ORIGINAL313',
            'bindings':bindings,'bindings_sha256':registry.sha(registry.canonical(bindings)),
            'manifest_sha256':registry.sha(registry.canonical(index.resolve(OP))),
            'grant_document_sha256':registry.sha(registry.canonical(grant)),
            'claim_document_sha256':registry.sha(registry.canonical(claim)),
            'authority_observation_sha256':registry.sha(registry.canonical(authority)),
            'independent_signature_required':True,'independent_reobservation_required':True,
            'grant_signature_verified':False,'live_authority_verified':False,
            'authorizing':False,'original_313_certified':False,'mutation_performed':False}
