"""Exact package binding for original V3 signed plan. No grant/signing API."""
from __future__ import annotations
import hashlib,json,re

def canonical_digest(doc):
    return hashlib.sha256(json.dumps(doc,sort_keys=True,ensure_ascii=False,
                                    separators=(',',':')).encode()).hexdigest()

def require(ok,reason):
    if not ok: raise ValueError(reason)

def admit_package(plan, signed_plan, evidence, *, original_admit, now):
    """Trusted caller supplies original verifier and evidence from enrolled stores.
    No caller-supplied keys or booleans may enter a remote dispatch interface.
    """
    require(type(plan) is dict and plan.get('contract')=='mad4b.site-code-atomic-install.plan.v1'
            and plan.get('operation_id')=='site.code.atomic.install'
            and plan.get('environment')=='staging','PACKAGE_PLAN_SCOPE_INVALID')
    require(plan.get('plan_sha256')==canonical_digest({k:v for k,v in plan.items() if k!='plan_sha256'}),
            'PACKAGE_PLAN_HASH_MISMATCH')
    for key in ('artifact_sha256','preimage_archive_sha256','preimage_manifest_sha256',
                'preimage_receipt_sha256','binding_fingerprint','request_id'):
        require(isinstance(plan.get(key),str) and re.fullmatch('[a-f0-9]{64}',plan[key]),'PACKAGE_PLAN_FIELD_INVALID')
    require(type(signed_plan) is dict and type(signed_plan.get('plan')) is dict,'SIGNED_PACKAGE_PLAN_REQUIRED')
    inner=signed_plan['plan']
    require(inner.get('package_plan')==plan
            and inner.get('source_commit_sha')==plan['source_commit_sha']
            and inner.get('desired_sha256')==plan['artifact_sha256']
            and inner.get('current_sha256')==plan['preimage_manifest_sha256']
            and inner.get('initial_current_sha256')==plan['preimage_manifest_sha256']
            and inner.get('previous',{}).get('backup_bundle_sha256')==plan['preimage_archive_sha256']
            and inner.get('previous',{}).get('snapshot_sha256')==plan['preimage_manifest_sha256']
            and inner.get('group_id')=='mad4b-site-control-plane-package'
            and inner.get('paths')==['wp-content/plugins/mad4b-site-control-plane'],
            'SIGNED_PACKAGE_PLAN_NOT_EXACT')
    binding=evidence['binding']
    require((binding.company,binding.environment,binding.site_uuid,binding.host_id)==
            (plan['company'],plan['environment'],plan['site_uuid'],plan['target_host_id']),
            'PACKAGE_BINDING_MISMATCH')
    require('signed_plan' not in evidence and 'requested_action' not in evidence and 'now' not in evidence,
            'PACKAGE_EVIDENCE_RESERVED_FIELD')
    result=original_admit(**evidence,signed_plan=signed_plan,requested_action='site.code.atomic.install',now=now)
    require(result.get('state')=='EXACT_STANDING_WRITE_ADMITTED'
            and result.get('specific_write_authorized') is True
            and result.get('broad_host_write_authorized') is False
            and result.get('mutation_performed') is False
            and result.get('operation_id')==signed_plan.get('operation_id'),
            'ORIGINAL_V3_EXACT_ADMISSION_REQUIRED')
    return {'state':'EXACT_PACKAGE_ADMITTED','plan_sha256':plan['plan_sha256'],
            'operation_id':result['operation_id'],'mutation_performed':False}
