#!/usr/bin/env python3
"""Root-only intake for signed V3 provider role registration. No signing, no dispatch."""
import argparse, hashlib, json, os, stat, sys, time
from pathlib import Path
from registrar import pub, load, load_history, register, need, protected
from global_owner import identity, resolve_account, UUID
from site_binding_store import current_binding, register_binding
from owner_site_runtime import destination, observations, original_intent_readback, bootstrap_request_readback
from remote_intent import plan as intent_plan, verify_readback, OPERATIONS, EXISTING, sha
from native_intent import native_target, verify as verify_native_intent
from registrar import digest, validate
from owner_public_intake import prepare as prepare_owner_registration
from hosted_signer import ALLOWED
from hosted_signer_status import read_public_proof
from hosted_certificate_store import load_chain,register_certificate,readiness
from registry_provenance import verify_chain,load_transitions
T=Path('/opt/mad4b-company-transport')
REGISTRY=T/'native-313-independent/dynamic-operation-registry-v1/enrolled'
POLICY=Path('/etc/mad4b/native-source-publisher-policy.v2.json')
CENSUS=T/'host-authority-v133-root-role-pins/V3-ROOT-PUBLIC-ROLE-CENSUS.json'
STORE=Path('/var/lib/mad4b/original-host-v3/provider-registration')
INTAKE=STORE.parent/'intake'/'provider-registration.json'
SCOPE='mad4b-central:staging'
SITE_BINDINGS=STORE.parent/'owner-site-bindings'
HOSTED_CERTIFICATES=STORE.parent/'hosted-signer-certificates'

def root_blob(p,limit=250000):
    need(p.resolve()==p and p.is_file() and p.stat().st_uid==0
         and stat.S_IMODE(p.stat().st_mode)==0o600 and 0<p.stat().st_size<=limit,
         'FIRSTPARTY_ROOT_SOURCE_NOT_PRIVATE')
    return p.read_bytes()

def firstparty_pins():
    need(os.geteuid()==0,'ORIGINAL_ROOT_REQUIRED')
    index_raw=root_blob(REGISTRY/'index.json')
    policy_raw=root_blob(POLICY)
    census_raw=root_blob(CENSUS)
    census=json.loads(census_raw)
    need(census['contract']=='mad4b.host-v133.original-v3-verified-public-roles.v1'
         and census['root_public_role_mapping']=='SOURCE_VERIFIED_STAGING_ONLY',
         'ORIGINAL_ROLE_PROVENANCE_CHANGED')
    # Verify provenance with the ORIGINAL census pins before loading the index
    # or importing any Registry code. Never trust a key introduced by the update.
    census_pins={r:pub(census[k]) for r,k in (
        ('original305','existing_firstparty_original305_master_public_b64'),
        ('original312','existing_firstparty_original312_resource_public_b64'),
        ('original313','existing_firstparty_original313_independent_public_b64'))}
    verify_chain(census_raw,index_raw,policy_raw,census_pins,
                 load_transitions(STORE.parent/'registry-provenance-transitions'))
    root_blob(REGISTRY/'registry.py')
    sys.path.insert(0,str(REGISTRY))
    import registry
    original=registry.Registry(REGISTRY)
    index=json.loads(index_raw); policy=json.loads(policy_raw)
    pins={'original305':pub(policy['master_approval_public_key_b64']),
          'original312':pub(index['host_resource_312_public_key_b64']),
          'original313':pub(index['independent_verifier_public_key_b64'])}
    need(len(set(pins.values()))==3 and all(
        pins[r]==pub(census[k]) for r,k in (
            ('original305','existing_firstparty_original305_master_public_b64'),
            ('original312','existing_firstparty_original312_resource_public_b64'),
            ('original313','existing_firstparty_original313_independent_public_b64'))),
        'ORIGINAL_ROLE_PIN_MISMATCH')
    need(original.host_resource_312_public_key==pins['original312']
         and original.independent_verifier_public_key==pins['original313'],
         'ORIGINAL_REGISTRY_PIN_MISMATCH')
    return pins

def bootstrap_handoff(dest, observation, owner, current, pins, intake_present, signed_intake=None):
    # A local WP request is a routing signal only. No owner signature, issuer
    # receipt or grant can be derived from it.
    need(dest.get('company_id')=='tours-central' and dest.get('environment')=='staging'
         and dest.get('site_uuid')=='e5e64bca-ed62-48d2-b2b3-dff693cd702a'
         and sha(dest.get('binding_fingerprint')),'BOOTSTRAP_HANDOFF_SCOPE_INVALID')
    need(type(observation) is dict and observation.get('origin')==dest['canonical_origin']
         and observation.get('environment')==dest['environment']
         and observation.get('site_uuid')==dest['site_uuid'],'BOOTSTRAP_HANDOFF_SITE_MISMATCH')
    expected={'contract':'mad4b.central-bootstrap-request.v1','operation':'owner.identity.enroll',
              'company':'mad4b-central','environment':'staging','site_uuid':dest['site_uuid']}
    expected['request_id']=hashlib.sha256(json.dumps(expected,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()
    recorded=observation.get('request') is not False
    need(not recorded or observation['request']==expected,'BOOTSTRAP_LOCAL_REQUEST_MISMATCH')
    active=current is not None and current['state']=='ACTIVE' and owner['state']=='OWNER_IDENTITY_VERIFIED'
    verified=False
    if intake_present and current is None:
        need(signed_intake is not None and signed_intake.get('revision')==1
             and signed_intake.get('state')=='ACTIVE','ACTIVE_GENESIS_REQUIRED')
        validate(signed_intake,pins,SCOPE);verified=True
    state=('EXISTING_REGISTRATION_REUSE_REQUIRED' if active else
           'SIGNED_GENESIS_VERIFIED_NOT_REGISTERED' if verified else
           'LOCAL_REQUEST_OBSERVED_ISSUER_RESPONSE_REQUIRED' if recorded else 'LOCAL_REQUEST_NOT_RECORDED')
    return {'contract':'mad4b.original-v3.bootstrap-handoff-readback.v1','state':state,
            'scope':SCOPE,'site_uuid':dest['site_uuid'],'binding_fingerprint':dest['binding_fingerprint'],
            'request_id':expected['request_id'] if recorded else None,'local_request_observed':recorded,
            'local_request_is_owner_signature':False,'issuer_receipt_verified':False,
            'signed_intake_present':intake_present,'signed_genesis_verified':verified,
            'registration_active':active,'registration_sha256':digest(current) if active else None,
            'repeat_local_request_required':not recorded and not active and not verified,
            'issuer_delivery_performed':False,'registration_written':False,'authorization_conferred':False,
            'job_dispatched':False,'wordpress_changed':False}

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('action',choices=('status','bootstrap-preflight','bootstrap-prepare','bootstrap-reconcile','bootstrap-handoff','register','resolve-site','register-site','qualify-site','intent-catalog','intent-plan','verify-intent','native-intent-plan','verify-native-intent','hosted-signer-plan','register-hosted-certificate'))
    parser.add_argument('--target')
    parser.add_argument('--site-uuid')
    parser.add_argument('--operation')
    parser.add_argument('--review-digest')
    parser.add_argument('--receipt-sha256')
    a=parser.parse_args()
    pins=firstparty_pins()
    history=load_history(STORE,pins,SCOPE)
    current=history[-1] if history else None
    owner=identity(history[0] if history else None,current)
    if a.action=='bootstrap-handoff':
        need(all(value is None for value in (a.target,a.site_uuid,a.operation,a.review_digest,a.receipt_sha256)),
             'UNEXPECTED_BOOTSTRAP_SELECTOR')
        dest=destination('tours-central:staging','e5e64bca-ed62-48d2-b2b3-dff693cd702a')
        observed=bootstrap_request_readback(dest)
        present=INTAKE.exists()
        signed=json.loads(root_blob(INTAKE,16384)) if present and current is None else None
        result=bootstrap_handoff(dest,observed,owner,current,pins,present,signed)
        print(json.dumps(result,sort_keys=True));return
    if a.action in ('bootstrap-preflight','bootstrap-prepare'):
        need(all(value is None for value in (a.target,a.site_uuid,a.operation,a.review_digest,a.receipt_sha256)),
             'UNEXPECTED_BOOTSTRAP_SELECTOR')
        result={'scope':SCOPE,'owner_state':owner['state'],'authorization_conferred':False,
                'registration_written':False,'job_dispatched':False}
        if a.action=='bootstrap-prepare':
            proof_path=INTAKE.parent/'owner-device-proof.json'
            # A missing proof is not a file-permission failure. Keep the
            # existing protected-file and signature checks for every proof.
            need(proof_path.exists() or proof_path.is_symlink(),'OWNER_DEVICE_PROOF_MISSING')
            proof=json.loads(root_blob(proof_path,16384))
            result.update(prepare_owner_registration(proof,pins,current,int(time.time())))
        elif current is not None:
            result.update(state='EXISTING_REGISTRATION_REVIEW',registration_sha256=digest(current))
        elif not INTAKE.exists():
            result.update(state='SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED',signature_verified=False)
        else:
            doc=json.loads(root_blob(INTAKE,16384))
            need(doc.get('revision')==1 and doc.get('state')=='ACTIVE','ACTIVE_GENESIS_REQUIRED')
            validate(doc,pins,SCOPE)
            result.update(state='SIGNED_GENESIS_VERIFIED_NOT_REGISTERED',signature_verified=True,
                          registration_sha256=digest(doc))
        print(json.dumps(result,sort_keys=True));return
    if a.action == 'verify-intent' and a.operation == 'owner.identity.enroll':
        need(a.target is None and a.site_uuid is None and a.review_digest is None,
             'UNEXPECTED_ENROLLMENT_SELECTOR')
        need(sha(a.receipt_sha256), 'EXACT_REGISTRATION_DIGEST_REQUIRED')
        need(owner['state'] == 'OWNER_IDENTITY_VERIFIED', 'ACTIVE_OWNER_REQUIRED')
        need(owner['registration_sha256'] == a.receipt_sha256, 'REGISTRATION_DIGEST_MISMATCH')
        print(json.dumps({'operation': a.operation, 'scope': SCOPE, 'owner': owner,
                          'revision': current['revision'], 'authorization_conferred': False},
                         sort_keys=True))
        return
    if a.action == 'bootstrap-reconcile' or (a.action == 'register' and a.operation == 'owner.identity.enroll'):
        need(all(value is None for value in (a.target, a.site_uuid, a.review_digest, a.receipt_sha256)),
             'UNEXPECTED_ENROLLMENT_SELECTOR')
        if a.action=='bootstrap-reconcile':
            need(a.operation is None,'UNEXPECTED_BOOTSTRAP_SELECTOR')
            if current is None and not INTAKE.exists():
                print(json.dumps({'operation':'owner.identity.enroll','scope':SCOPE,
                    'state':'SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED',
                    'authorization_conferred':False,'registration_written':False,
                    'job_dispatched':False},sort_keys=True))
                return
        expected_digest=digest(current) if current is not None else None
        if current is None:
            need(INTAKE.exists(), 'SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED')
            doc = json.loads(root_blob(INTAKE, 16384))
            need(doc.get('revision') == 1 and doc.get('state') == 'ACTIVE', 'ACTIVE_GENESIS_REQUIRED')
            validate(doc,pins,SCOPE)
            expected_digest=digest(doc)
            register(STORE, doc, pins, SCOPE)
        verified = load_history(STORE, pins, SCOPE)
        need(bool(verified) and digest(verified[-1])==expected_digest,
             'REGISTRATION_READBACK_CHANGED')
        subject = identity(verified[0], verified[-1])
        need(subject['state'] == 'OWNER_IDENTITY_VERIFIED', 'ACTIVE_OWNER_REQUIRED')
        print(json.dumps({'operation': 'owner.identity.enroll', 'scope': SCOPE, 'owner': subject,
                          'revision': verified[-1]['revision'], 'reused': current is not None,
                          'registration_sha256':expected_digest,'registration_readback_verified':True,
                          'authorization_conferred':False,'job_dispatched':False}, sort_keys=True))
        return
    if a.action in ("hosted-signer-plan","register-hosted-certificate"):
        need(a.target and a.site_uuid and UUID.fullmatch(a.site_uuid),"EXACT_OWNER_SITE_REQUIRED")
        need(a.operation in ALLOWED and a.review_digest is None and a.receipt_sha256 is None,
             "HOSTED_CERTIFICATE_OPERATION_NOT_ALLOWED")
        dest=destination(a.target,a.site_uuid)
        proof=read_public_proof()
        need(proof is not None,"HOSTED_SIGNER_NOT_INITIALIZED")
        protected(HOSTED_CERTIFICATES)
        root=HOSTED_CERTIFICATES/a.site_uuid
        row=load_chain(root,history,pins,dest,proof,int(time.time())) if root.exists() else None
        binding_root=SITE_BINDINGS/a.site_uuid
        binding=current_binding(binding_root,history,pins,dest) if binding_root.exists() and owner["state"]=="OWNER_IDENTITY_VERIFIED" else None
        if a.action=="register-hosted-certificate":
            need(owner["state"]=="OWNER_IDENTITY_VERIFIED","GLOBAL_OWNER_NOT_REGISTERED")
            doc=json.loads(root_blob(INTAKE.parent/("hosted-certificate-"+a.site_uuid+".json"),16384))
            # Revocation must remain possible even if the site account binding was revoked.
            if doc.get("state")!="REVOKED":
                need(binding is not None and binding["state"]=="ACTIVE","OWNER_SITE_BINDING_NOT_ACTIVE")
            if not root.exists():root.mkdir(mode=0o700)
            row=register_certificate(root,doc,history,pins,dest,proof,int(time.time()))
        import registry
        original=registry.Registry(REGISTRY)
        result=readiness(owner,row,dest,a.operation,a.operation in original.manifests,binding)
        result.update({"global_owner_state":owner["state"],"certificate_store_ready":True,
            "native_registry_verified":True,"candidate_proof_sha256":digest(proof),
            "certificate_readback_verified":row is not None,"signing_endpoint_enabled":False})
        print(json.dumps(result,sort_keys=True));return
    if a.action in ("native-intent-plan","verify-native-intent"):
        need(a.target and a.site_uuid and UUID.fullmatch(a.site_uuid),"EXACT_OWNER_SITE_REQUIRED")
        need(a.operation in OPERATIONS and sha(a.review_digest),"EXACT_NATIVE_OPERATION_PLAN_REQUIRED")
        dest=destination(a.target,a.site_uuid)
        target=native_target(a.operation,dest,owner,a.review_digest)
        # Load the verified original registry; metadata is not a Broker claim.
        import registry
        original=registry.Registry(REGISTRY)
        enrolled=a.operation in original.manifests
        if a.action=="native-intent-plan":
            print(json.dumps({"state":"NATIVE_INTENT_PLAN_NOT_APPROVAL",
                "target":target,"target_sha256":digest(target),"owner_identity_state":owner["state"],
                "oauth_required":False,"native_registry_verified":True,
                "broker_operation_enrolled":enrolled,"standing_grant_verified":False,
                "authorization_conferred":False,"execution_dispatched":False},sort_keys=True));return
        need(owner["state"]=="OWNER_IDENTITY_VERIFIED","GLOBAL_OWNER_NOT_REGISTERED")
        need(sha(a.receipt_sha256),"EXACT_NATIVE_RECEIPT_REQUIRED")
        protected(SITE_BINDINGS)
        root=SITE_BINDINGS/a.site_uuid
        need(root.exists(),"OWNER_SITE_BINDING_NOT_REGISTERED")
        row=current_binding(root,history,pins,dest)
        path=INTAKE.parent/("native-intent-"+a.receipt_sha256+".json")
        need(path.exists(),"SIGNED_NATIVE_INTENT_NOT_RECEIVED")
        doc=json.loads(root_blob(path,16384))
        need(digest(doc)==a.receipt_sha256,"NATIVE_INTENT_RECEIPT_DIGEST_MISMATCH")
        result=verify_native_intent(doc,target,owner,current,row,int(time.time()))
        result["broker_operation_enrolled"]=enrolled
        print(json.dumps(result,sort_keys=True));return
    if a.action=="intent-catalog":
        print(json.dumps({"contract":"mad4b.remote-owner-intent-catalog.v1",
            "owner_identity_state":owner["state"],"operations":[
                {"operation":op,"scope":scope,"required_provider":provider,
                 "receipt_readback_implemented":op in (EXISTING, "owner.identity.enroll"),
                 "registration_verified":False,"authorization_conferred":False}
                for op,(scope,provider) in OPERATIONS.items()],
            "authorization_conferred":False},sort_keys=True));return
    if a.action in ("intent-plan","verify-intent"):
        need(a.target and a.site_uuid and UUID.fullmatch(a.site_uuid),"EXACT_OWNER_SITE_REQUIRED")
        need(a.operation in OPERATIONS,"OWNER_OPERATION_NOT_CATALOGUED")
        dest=destination(a.target,a.site_uuid)
        target=intent_plan(a.operation,dest,owner,a.review_digest)
        if a.action=="intent-plan":
            target["owner_identity_state"]=owner["state"]
            print(json.dumps(target,sort_keys=True));return
        if a.operation in ("authority.persistent.activate", "authority.persistent.revoke"):
            raise ValueError("CENTRAL_DELEGATION_RECEIPT_PROVIDER_UNAVAILABLE")
        need(owner["state"]=="OWNER_IDENTITY_VERIFIED","GLOBAL_OWNER_NOT_REGISTERED")
        need(a.operation==EXISTING,"ORIGINAL_OPERATION_RECEIPT_PROVIDER_NOT_REGISTERED")
        need(sha(a.review_digest) and sha(a.receipt_sha256),"EXACT_OWNER_RECEIPT_REQUIRED")
        protected(SITE_BINDINGS)
        root=SITE_BINDINGS/a.site_uuid
        need(root.exists(),"OWNER_SITE_BINDING_NOT_REGISTERED")
        row=current_binding(root,history,pins,dest)
        need(row is not None and row["state"]=="ACTIVE","OWNER_SITE_BINDING_NOT_ACTIVE")
        account=resolve_account(row,observations(dest,row["account_subject_uuid"]))
        receipt=original_intent_readback(dest,a.receipt_sha256)
        need(receipt.get("receipt_sha256")==a.receipt_sha256,"ORIGINAL_RECEIPT_NOT_VERIFIED")
        print(json.dumps(verify_readback(target,receipt,row,account,owner,int(time.time())),sort_keys=True));return
    need(a.operation is None and a.review_digest is None and a.receipt_sha256 is None,"UNEXPECTED_INTENT_SELECTOR")
    if a.action=="qualify-site":
        need(a.target and a.site_uuid and UUID.fullmatch(a.site_uuid),"EXACT_OWNER_SITE_REQUIRED")
        dest=destination(a.target,a.site_uuid)
        print(json.dumps({"state":"SITE_ROUTE_VERIFIED",
            "target":a.target,"site_uuid":a.site_uuid,"provider":dest["provider"],
            "binding_fingerprint":dest["binding_fingerprint"],
            "owner_identity_state":owner["state"],"owner_account_binding_verified":False,
            "authorization_conferred":False,"wordpress_changed":False},sort_keys=True))
        return
    if a.action in ("resolve-site","register-site"):
        need(owner["state"]=="OWNER_IDENTITY_VERIFIED","GLOBAL_OWNER_NOT_REGISTERED")
        need(a.target and a.site_uuid and UUID.fullmatch(a.site_uuid),"EXACT_OWNER_SITE_REQUIRED")
        dest=destination(a.target,a.site_uuid)
        protected(SITE_BINDINGS)
        root=SITE_BINDINGS/a.site_uuid
        if a.action=="register-site":
            intake=INTAKE.parent/("owner-site-binding-"+a.site_uuid+".json")
            doc=json.loads(root_blob(intake,16384))
            if not root.exists():root.mkdir(mode=0o700)
            row=register_binding(root,doc,history,pins,dest)
        elif root.exists():row=current_binding(root,history,pins,dest)
        else:row=None
        if row is None:result={"state":"OWNER_SITE_BINDING_NOT_REGISTERED","authorization_conferred":False}
        elif row["state"]=="REVOKED":result={"state":"OWNER_SITE_BINDING_REVOKED","authorization_conferred":False}
        else:result=resolve_account(row,observations(dest,row["account_subject_uuid"]))
        print(json.dumps(result,sort_keys=True));return
    need(a.target is None and a.site_uuid is None,"UNEXPECTED_SITE_SELECTOR")
    if a.action=='register':
        need(INTAKE.exists(),'SIGNED_REGISTRATION_INTAKE_MISSING')
        current=register(STORE,json.loads(root_blob(INTAKE,16384)),pins,SCOPE)
        history=load_history(STORE,pins,SCOPE)
        owner=identity(history[0],current)
    print(json.dumps({'contract':'mad4b.original-v3.provider-registrar-status.v1',
        'scope':SCOPE,'role_provenance_verified':True,
        'roles_verified':sorted(pins),'registration_store_ready':True,
        'global_owner':owner,
        'site_binding_store_ready':SITE_BINDINGS.is_dir(),
        'signed_registration_received':current is not None or INTAKE.exists(),
        'signed_registration_intake_present':INTAKE.exists(),
        'registration_history_verified':current is not None,
        'signed_registration_state':current['state'] if current else 'NOT_REGISTERED',
        'registration_revision':current['revision'] if current else None,
        'registration_expires_epoch':None,
        'signer_handles_activated':False,'tenant_grants_created':False,
        'job_dispatched':False,'wordpress_changed':False},sort_keys=True))

if __name__=='__main__':
    try:main()
    except Exception as e:
        print(json.dumps({'state':'REGISTRATION_HELD','error':str(e)[:180],
            'tenant_grants_created':False,'job_dispatched':False}))
        raise SystemExit(2)
