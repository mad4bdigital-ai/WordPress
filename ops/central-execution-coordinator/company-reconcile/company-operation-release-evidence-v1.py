#!/usr/bin/env python3
"""Read-only exact-operation release evidence for Company Reconcile.

A previous APPLIED_VERIFIED host receipt is NOT original 313 certification.
Only a matching, private original 313 central-finalization certificate plus
original signed grant, enrolled plan and current target postimage can certify
one particular operation. No issuer, grant, WordPress or remote call here.
"""
from __future__ import annotations
import base64
import datetime as dt
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import stat
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
from cryptography.exceptions import InvalidSignature

ROOT=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
POLICY=Path('/etc/mad4b/company-code-release-policy.json')
PLANS=Path('/var/lib/mad4b/company-code-release/plans')
REGISTRY_PLANS=Path('/var/lib/mad4b/dynamic-operation-registry/plans')
GRANTS=Path('/var/lib/mad4b/company-code-release/grants')
RECEIPTS=Path('/var/lib/mad4b/company-code-release/receipts')
COMPLETIONS=Path('/var/lib/mad4b/dynamic313-completions')
OPERATION='company.code.release'
COMPANY='wayfatours'
ENV='production'
UUID='a3a7cc36-db7e-4a14-8456-b41857def05c'
HEX32=re.compile('^[a-f0-9]{32}$')
HEX64=re.compile('^[a-f0-9]{64}$')

class Unverified(Exception): pass

def need(ok,code):
    if not ok: raise Unverified(code)

def private_json(p:Path,max_size=250_000):
    need(not p.is_symlink(),'EVIDENCE_SYMLINK')
    try: s=p.stat()
    except OSError: raise Unverified('EVIDENCE_FILE_MISSING')
    need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_mode&0o077==0
         and 0<s.st_size<=max_size,'EVIDENCE_FILE_MODE_OR_SIZE')
    try: obj=json.loads(p.read_bytes())
    except (OSError,ValueError,UnicodeDecodeError): raise Unverified('EVIDENCE_JSON_INVALID')
    need(isinstance(obj,dict),'EVIDENCE_NOT_OBJECT')
    return obj

def source_module(path:Path,name:str):
    need(not path.is_symlink(),'SOURCE_SYMLINK')
    s=path.stat()
    need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_mode&0o022==0,'SOURCE_UNTRUSTED')
    spec=importlib.util.spec_from_file_location(name,str(path))
    need(spec is not None and spec.loader is not None,'SOURCE_UNAVAILABLE')
    mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
    return mod

def observe_canonical_plan_source(plan:dict)->dict:
    here=Path(__file__).resolve()
    if here.parent.name=='company-reconcile':
        helper=here.parents[2]/'release-source-host-v1/canonical_source_read.py'
    else:
        helper=Path('/opt/mad4b-company-provisioning/bin/release-source-preflight-v1/canonical_source_read.py')
    reader=source_module(helper,'mad4b_release_evidence_canonical_source_reader')
    try:
        return reader.historical_plan_source(plan)
    except (ValueError,OSError,KeyError,TypeError) as exc:
        raise Unverified('CANONICAL_PLAN_SOURCE_UNVERIFIED') from exc

def exact_certified(plan_path:Path)->dict:
    plan=private_json(plan_path)
    name=plan_path.stem
    need(bool(HEX64.fullmatch(name)) and plan.get('plan_sha256')==name,'PLAN_IDENTITY_INVALID')
    need(plan.get('company')==COMPANY and plan.get('environment')==ENV
         and plan.get('site_uuid')==UUID,'PLAN_SCOPE_CHANGED')
    release=source_module(ROOT/'company-code-release-v1/company_code_release.py','company_code_release_evidence')
    registry=source_module(ROOT/'registry.py','first_party_registry_evidence')
    policy=release.trusted_config(POLICY)
    need(private_json(REGISTRY_PLANS/(name+'.json'))==plan,'DUAL_PLAN_REGISTRY_DRIFT')
    source=observe_canonical_plan_source(plan)
    original=registry.Registry(ROOT)
    provider=original.resolve(OPERATION)
    need(provider['operation_id']==OPERATION,'PROVIDER_NOT_REGISTERED')
    need(original.command_sha256(OPERATION,name)!=None,'COMMAND_DIGEST_NOT_REGISTERED')
    # Historical Original 313 completion is immutable evidence. A later
    # independently authorized code release can change the current postimage;
    # never erase the prior signed certificate or call the old plan current.
    # A completed plan has a uniquely bound original 306 job and signed Grant.
    jobs=[]
    need(GRANTS.is_dir() and not GRANTS.is_symlink()
         and GRANTS.stat().st_uid==0 and GRANTS.stat().st_mode&0o077==0,
         'GRANT_STORE_UNTRUSTED')
    for file in GRANTS.glob('*.json'):
        if not HEX32.fullmatch(file.stem):continue
        try: item=private_json(file,max_size=10000)
        except Unverified:continue
        if item.get('plan_sha256')==name and item.get('action')=='apply':jobs.append((file.stem,item))
    need(len(jobs)>0,'SIGNED_APPLY_JOB_NOT_FOUND')
    need(COMPLETIONS.is_dir() and not COMPLETIONS.is_symlink()
         and COMPLETIONS.stat().st_uid==0 and COMPLETIONS.stat().st_mode&0o077==0,
         'COMPLETION_STORE_UNTRUSTED')
    for job,grant in sorted(jobs,reverse=True):
        try:
            need(grant.get('contract')==release.AUTH_CONTRACT
                 and grant.get('issuer')=='mad4b-company-broker'
                 and grant.get('original_job_id')==job
                 and grant.get('company')==COMPANY
                 and grant.get('environment')==ENV
                 and grant.get('site_uuid')==UUID
                 and grant.get('origin')==plan.get('origin')
                 and grant.get('plan_sha256')==name
                 and grant.get('command_sha256')==original.command_sha256(OPERATION,name),
                 'SIGNED_GRANT_SCOPE_OR_DIGEST_MISMATCH')
            key=Ed25519PublicKey.from_public_bytes(base64.b64decode(policy['broker_public_key_b64'],validate=True))
            key.verify(base64.b64decode(grant['signature'],validate=True),release.grant_message(grant))
            issued=dt.datetime.fromisoformat(grant['issued_at']);expires=dt.datetime.fromisoformat(grant['expires_at'])
            need(issued.tzinfo is not None and expires.tzinfo is not None and issued<expires,'GRANT_TIME_INVALID')
            nonce=grant['nonce']
            need(isinstance(nonce,str) and HEX32.fullmatch(nonce),'NONCE_INVALID')
            receipt=private_json(RECEIPTS/(nonce+'.json'),max_size=15000)
            need(receipt.get('contract')==release.RECEIPT_CONTRACT
                 and receipt.get('state')=='APPLIED_VERIFIED'
                 and receipt.get('nonce')==nonce and receipt.get('plan_sha256')==name
                 and receipt.get('company')==COMPANY and receipt.get('environment')==ENV
                 and receipt.get('site_uuid')==UUID
                 and receipt.get('git_commit')==plan.get('git_commit')
                 and receipt.get('files')==[x['target'] for x in plan['files']]
                 and receipt.get('broker_grant_signature_verified') is True,
                 'HOST_APPLY_RECEIPT_INVALID')
            applied=dt.datetime.fromisoformat(receipt['at'])
            need(applied.tzinfo is not None and issued<=applied<=expires,'RECEIPT_OUTSIDE_SIGNED_WINDOW')
            completion=private_json(COMPLETIONS/(job+'.json'),max_size=15000)
            need(completion.get('contract')=='mad4b.original-dynamic-313-central-finalization.v1'
                 and completion.get('job_id')==job and completion.get('operation_id')==OPERATION
                 and completion.get('state')=='WPCLI_NATIVE_EXECUTION_READBACK_VERIFIED'
                 and completion.get('original_313_certified') is True
                 and completion.get('host_execution_replayed') is False
                 and completion.get('new_job_created') is False
                 and completion.get('new_grant_created') is False
                 and isinstance(completion.get('independent_dynamic_evidence_sha256'),str)
                 and HEX64.fullmatch(completion['independent_dynamic_evidence_sha256'])
                 and isinstance(completion.get('independent_native_receipt_sha256'),str)
                 and HEX64.fullmatch(completion['independent_native_receipt_sha256']),
                 'ORIGINAL_313_CENTRAL_FINALIZATION_UNVERIFIED')
            # Strict current-code acceptance is a SECOND check. A different
            # future postimage does not negate the signed historical chain.
            current_postimage=True
            try: release.confirm_plan(plan,policy,expect_preimage=False)
            except Exception:current_postimage=False
            current_status=('CURRENT_OPERATION_RELEASE_CERTIFIED' if current_postimage
                            else 'HISTORICAL_313_CERTIFIED_CURRENT_CODE_DRIFT')
            return {'state':current_status,'certified':current_postimage,
                    'historical_original_313_certified':True,
                    'current_release_certified':current_postimage,
                    'plan_sha256':name,'job_id':job,'operation_id':OPERATION,
                    'canonical_source_observation':source,
                    'provider_version':provider['version'],
                    'file_count':len(plan['files']),
                    'original_305_306_312_job_bound':True,
                    'original_broker_signature_verified':True,
                    'host_apply_receipt_verified':True,
                    'original_313_central_completion_verified':True,
                    'current_target_matches_enrolled_git':current_postimage,
                    'current_postimage_reconciliation_required':not current_postimage,
                    'receipt_at':receipt['at'],
                    'host_receipt_original_313_field_is_historic':receipt.get('original_313_receipt') is False}
        except (Unverified,KeyError,TypeError,ValueError,OSError,InvalidSignature):
            # Another Job may be invalid or stale: never infer a certificate
            # from it; check all exact-plan jobs before denying the plan.
            continue
    raise Unverified('NO_VALID_SIGNED_JOB_AND_ORIGINAL_313_CERTIFICATE')

def current()->dict:
    envelope={'contract':'mad4b.company-exact-operation-release-evidence.v1',
              'observed_utc':dt.datetime.now(dt.timezone.utc).isoformat(),
              'company':COMPANY,'environment':ENV,'site_uuid':UUID,
              'read_only':True,'jobs_created':False,'grants_created':False,
              'code_redeployed':False,'general_write_certified':False,
              'certified':False}
    try:
        need(PLANS.is_dir() and not PLANS.is_symlink() and PLANS.stat().st_uid==0,'PLAN_STORE_UNTRUSTED')
        paths=[]
        for p in PLANS.glob('*.json'):
            if p.is_symlink() or not HEX64.fullmatch(p.stem):continue
            try: row=private_json(p)
            except Unverified:continue
            if row.get('company')==COMPANY and row.get('environment')==ENV and row.get('site_uuid')==UUID:
                paths.append(p)
        need(bool(paths),'EXACT_COMPANY_PLAN_NOT_FOUND')
        # Only the latest enrolled plan is current; previous certificates remain historical.
        latest=max(paths,key=lambda path:path.stat().st_mtime_ns)
        # Report source evidence independently, even when no signed Job exists.
        selected=private_json(latest)
        envelope['canonical_source_observation']=observe_canonical_plan_source(selected)
        envelope.update(exact_certified(latest))
    except (Unverified,ValueError,KeyError,TypeError,OSError) as e:
        envelope['state']='NOT_CURRENTLY_CERTIFIED'
        envelope['reason']=str(e) if isinstance(e,Unverified) else type(e).__name__
    return envelope

if __name__=='__main__':
    print(json.dumps(current(),sort_keys=True))
