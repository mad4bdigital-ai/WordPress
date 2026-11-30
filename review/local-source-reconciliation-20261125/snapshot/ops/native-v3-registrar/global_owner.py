"""Global owner subject and signed site-account association, never a grant.

Identity is derived only from an independently validated provider-registration
chain, not from roles, email, local WordPress IDs, or a caller-selected user.
"""
from __future__ import annotations
import base64,hashlib,uuid,re
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
from registrar import need,pub,encoded,digest
NAMESPACE=uuid.UUID('c73a127f-b2e5-4bac-9bba-36f2e0dd2efa')
CONTRACT='mad4b.global-owner-site-binding.v1'
DOMAIN=b'MAD4B_GLOBAL_OWNER_SITE_BINDING_V1\n'
OAUTH_CONTRACT='mad4b.global-owner-site-binding.v2'
OAUTH_DOMAIN=b'MAD4B_GLOBAL_OWNER_SITE_BINDING_V2\n'
ACTOR_FIELDS={'subject_fingerprint','issuer_fingerprint','client_fingerprint'}
FIELDS={'contract','global_owner_uuid','registration_sha256','company','environment',
        'site_uuid','binding_fingerprint','account_subject_uuid','observed_local_user_id',
        'revision','prior_sha256','state','signatures'}
UUID=re.compile('[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\\Z')
SHA=re.compile('[0-9a-f]{64}\\Z')

def identity(first,current):
    # Only call with chain-validated registrations from registrar.load.
    if current is None:return {'state':'OWNER_NOT_REGISTERED','global_owner_uuid':None,'authorization_conferred':False}
    if current['state']!='ACTIVE':return {'state':'OWNER_REVOKED','global_owner_uuid':None,'authorization_conferred':False}
    need(first is not None and first['revision']==1,'OWNER_GENESIS_REQUIRED')
    key=pub(first['owner_stepup_public_b64'])
    subject=str(uuid.uuid5(NAMESPACE,hashlib.sha256(key).hexdigest()))
    # No automatic transfer of identity on key replacement.
    need(current['owner_stepup_public_b64']==first['owner_stepup_public_b64'],
         'OWNER_KEY_ROTATION_CONTINUITY_REVIEW_REQUIRED')
    return {'state':'OWNER_IDENTITY_VERIFIED','global_owner_uuid':subject,
            'registration_sha256':digest(current),'owner_public_sha256':hashlib.sha256(key).hexdigest(),
            'authorization_conferred':False}

def signed_body(doc):
    return (OAUTH_DOMAIN if doc.get('contract')==OAUTH_CONTRACT else DOMAIN)+encoded({k:v for k,v in doc.items() if k!='signatures'})

def validate_binding(doc,owner,current,pins,destination,previous=None):
    need(owner['state']=='OWNER_IDENTITY_VERIFIED' and current['state']=='ACTIVE','GLOBAL_OWNER_NOT_ACTIVE')
    need(type(doc) is dict,'OWNER_SITE_BINDING_SHAPE_INVALID')
    oauth=doc.get('contract')==OAUTH_CONTRACT
    need(set(doc)==(FIELDS|{'remote_actor'} if oauth else FIELDS) and doc['contract'] in (CONTRACT,OAUTH_CONTRACT)
         and doc['global_owner_uuid']==owner['global_owner_uuid']
         and doc['registration_sha256']==owner['registration_sha256']
         and doc['state'] in ('ACTIVE','REVOKED'),'OWNER_SITE_BINDING_SHAPE_INVALID')
    need(all(doc[k]==destination[v] for k,v in (
        ('company','company_id'),('environment','environment'),('site_uuid','site_uuid'),
        ('binding_fingerprint','binding_fingerprint'))),'OWNER_SITE_BINDING_SCOPE_MISMATCH')
    need(isinstance(doc['account_subject_uuid'],str) and UUID.fullmatch(doc['account_subject_uuid'])
         and type(doc['observed_local_user_id']) is int and doc['observed_local_user_id']>0,
         'OWNER_LOCAL_ACCOUNT_IDENTITY_INVALID')
    need(type(doc['revision']) is int and doc['revision']==(1 if previous is None else previous['revision']+1)
         and doc['prior_sha256']==('0'*64 if previous is None else digest(previous)),
         'OWNER_BINDING_REVISION_MISMATCH')
    if doc['state']=='REVOKED':
        need(previous is not None and previous['state']=='ACTIVE' and
             previous['account_subject_uuid']==doc['account_subject_uuid'],'OWNER_BINDING_REVOKE_TARGET_INVALID')
    if oauth:
        actor=doc['remote_actor']
        need(type(actor) is dict and set(actor)==ACTOR_FIELDS and all(
             isinstance(v,str) and re.fullmatch('[0-9a-f]{64}',v) for v in actor.values()),
             'OWNER_OAUTH_ACTOR_INVALID')
    if previous and previous['contract']==OAUTH_CONTRACT:
        need(oauth,'OWNER_OAUTH_BINDING_DOWNGRADE_DENIED')
    if doc['state']=='REVOKED' and oauth:
        need(previous.get('remote_actor')==doc['remote_actor'],'OWNER_OAUTH_REVOKE_TARGET_INVALID')
    keys={'owner':pub(current['owner_stepup_public_b64']),'original313':pins['original313']}
    need(keys['owner']!=keys['original313'] and type(doc['signatures']) is dict
         and set(doc['signatures'])==set(keys),'OWNER_BINDING_SIGNATURE_SET_INVALID')
    for k,key in keys.items():
        sig=base64.b64decode(doc['signatures'][k],validate=True)
        need(len(sig)==64,'OWNER_BINDING_SIGNATURE_INVALID')
        Ed25519PublicKey.from_public_bytes(key).verify(sig,signed_body(doc))
    return doc

def resolve_account(binding,observations):
    """Readback only; caller supplies freshly verified exact-site account observations."""
    need(binding['state']=='ACTIVE','OWNER_SITE_BINDING_REVOKED')
    need(type(observations) is list,'OWNER_LOCAL_READBACK_INVALID')
    matches=[x for x in observations if x.get('account_subject_uuid')==binding['account_subject_uuid']]
    need(len(matches)==1,'OWNER_LOCAL_ACCOUNT_MISSING_OR_AMBIGUOUS')
    local=matches[0]
    need(local.get('site_uuid')==binding['site_uuid'] and type(local.get('local_user_id')) is int
         and local['local_user_id']>0,'OWNER_LOCAL_ACCOUNT_SCOPE_INVALID')
    changed=local['local_user_id']!=binding['observed_local_user_id']
    # A copied marker or recycled numeric ID never confers ownership. A
    # migration must obtain a fresh independent signed binding revision.
    return {'state':'OWNER_ACCOUNT_REBIND_REQUIRED' if changed else 'OWNER_ACCOUNT_BINDING_VERIFIED',
            'global_owner_uuid':binding['global_owner_uuid'],'site_uuid':binding['site_uuid'],
            'local_user_id':local['local_user_id'],'local_user_id_changed':changed,
            'authorization_conferred':False}
