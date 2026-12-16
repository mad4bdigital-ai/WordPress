"""Shared remote intent contract. Identity/consent verification only, never a grant.

The original site receipt is verified at its first-party source. The adapter
must supply a trusted readback, not fields asserted by the chat caller.
"""
import re
from registrar import need, digest
from global_owner import ACTOR_FIELDS,OAUTH_CONTRACT

EXISTING='mad4b/staging-write-authority-convergence-apply'
OPERATIONS={
    EXISTING:('staging', 'existing_owner_attestation_v1'),
    'owner.identity.enroll':('central_bootstrap','independent_bootstrap'),
    'owner.site.bind':('exact_site','signed_site_binding_registrar'),
    'site.identity.qualify':('exact_site','read_only_resolver'),
    'site.profile.reconcile':('exact_site','independent_profile_verifier'),
    'authority.persistent.activate':('exact_site','original305_312_313'),
    'authority.persistent.revoke':('exact_site','original305_313'),
    'site.code.atomic.install':('exact_site','original306_registered_executor'),
}
PERSISTENT_OPERATIONS = ('authority.persistent.activate', 'authority.persistent.revoke')

def persistent_registration_observation(operation, owner):
    """Expose registrar capability, not a delegation receipt.

    Registration, revocation and use remain independent from a short-lived
    transport intent. Never infer an active delegation from identity, a plan,
    an SSH signature, or a caller assertion.
    """
    need(operation in PERSISTENT_OPERATIONS, 'PERSISTENT_OPERATION_NOT_CATALOGUED')
    return {
        'contract': 'mad4b.persistent-remote-registration-observation.v1',
        'operation': operation,
        'state': 'RECEIPT_PROVIDER_UNAVAILABLE',
        'required_provider': OPERATIONS[operation][1],
        'owner_identity_state': owner['state'],
        'scope': 'exact_site',
        'remote_intent_plan_available': True,
        'native_signed_intent_verification_only': True,
        'persistent_receipt_readback_implemented': False,
        'registration_executor_verified': False,
        'revocation_executor_verified': False,
        'standing_grant_verified': False,
        'registration_written': False,
        'authorization_conferred': False,
        'execution_dispatched': False,
        'read_only': True,
        'blockers': ['CENTRAL_DELEGATION_RECEIPT_PROVIDER_UNAVAILABLE'],
    }

def operation_catalog(owner):
    return {
        'contract': 'mad4b.remote-owner-intent-catalog.v1',
        'owner_identity_state': owner['state'],
        'operations': [
            {'operation': op, 'scope': scope, 'required_provider': provider,
             'receipt_readback_implemented': op in (EXISTING, 'owner.identity.enroll'),
             'registration_verified': False, 'authorization_conferred': False}
            for op, (scope, provider) in OPERATIONS.items()
        ],
        'persistent_registration': [
            persistent_registration_observation(op, owner) for op in PERSISTENT_OPERATIONS
        ],
        'authorization_conferred': False,
    }

def sha(v):return isinstance(v,str) and re.fullmatch('[0-9a-f]{64}',v) is not None

def plan(operation,destination,owner,review_digest=None):
    need(operation in OPERATIONS,'OWNER_OPERATION_NOT_CATALOGUED')
    scope,provider=OPERATIONS[operation]
    need(scope!='staging' or destination['environment']=='staging','OWNER_OPERATION_ENVIRONMENT_DENIED')
    if scope=='central_bootstrap':
        need(destination['company_id']=='tours-central' and destination['environment']=='staging',
             'OWNER_BOOTSTRAP_SCOPE_DENIED')
    need(review_digest is None or sha(review_digest),'OWNER_PLAN_DIGEST_INVALID')
    return {'contract':'mad4b.remote-owner-intent-target.v1','operation':operation,
            'company':destination['company_id'],'environment':destination['environment'],
            'site_uuid':destination['site_uuid'],'binding_fingerprint':destination['binding_fingerprint'],
            'review_digest':review_digest,'global_owner_uuid':owner.get('global_owner_uuid'),
            'registration_sha256':owner.get('registration_sha256'),'required_provider':provider,
            'independent_bootstrap':scope=='central_bootstrap',
            'provider_registration_verified':False,'authorization_conferred':False}

def verify_readback(target,receipt,binding,account,owner,now):
    # Receipt must originate from the trusted first-party readback callback.
    need(owner['state']=='OWNER_IDENTITY_VERIFIED' and binding is not None
         and binding['state']=='ACTIVE','GLOBAL_OWNER_NOT_ACTIVE')
    need(binding['contract']==OAUTH_CONTRACT,'SIGNED_OAUTH_OWNER_BINDING_REQUIRED')
    need(account['state']=='OWNER_ACCOUNT_BINDING_VERIFIED','OWNER_ACCOUNT_REBIND_REQUIRED')
    need(account['global_owner_uuid']==owner['global_owner_uuid'] and
         account['site_uuid']==target['site_uuid'],'OWNER_ACCOUNT_SCOPE_MISMATCH')
    for k in ('global_owner_uuid','registration_sha256'):
        need(binding[k]==target[k]==owner[k],'OWNER_REGISTRATION_SCOPE_MISMATCH')
    for k in ('company','environment','site_uuid','binding_fingerprint'):
        need(binding[k]==target[k],'OWNER_BINDING_SCOPE_MISMATCH')
    need(receipt.get('contract')=='mad4b.original-owner-intent-readback.v1' and
         receipt.get('state')=='ORIGINAL_INTENT_VERIFIED_UNCLAIMED','ORIGINAL_RECEIPT_NOT_CLAIMABLE')
    need(sha(receipt.get('receipt_sha256')) and sha(target.get('review_digest')),
         'OWNER_RECEIPT_DIGEST_INVALID')
    need(type(receipt.get('issued')) is int and type(receipt.get('expires')) is int
         and receipt['issued']<=now<receipt['expires'],'OWNER_RECEIPT_EXPIRED')
    need(receipt.get('remote_actor')==binding['remote_actor'],'OWNER_OAUTH_ACTOR_MISMATCH')
    need(receipt.get('local_user_id')==account['local_user_id'],'OWNER_LOCAL_ACCOUNT_MISMATCH')
    expected={k:target[k] for k in ('operation','environment','site_uuid','review_digest')}
    need(receipt.get('remote_target')==expected,'OWNER_INTENT_TARGET_MISMATCH')
    return {'state':'GLOBAL_OWNER_INTENT_MATCHED_NOT_AUTHORITY',
            'receipt_sha256':receipt['receipt_sha256'],'global_owner_uuid':owner['global_owner_uuid'],
            'target_sha256':digest(target),'operation':target['operation'],
            'exact_operation_grant_verified':False,'authorization_conferred':False,
            'execution_dispatched':False}
