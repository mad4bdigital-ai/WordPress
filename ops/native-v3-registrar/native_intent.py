"""SSH-carried exact owner intent, verified against the enrolled owner key.

SSH authenticates the transport and target, not human consent. The independently
enrolled owner signs the same operation target used by the existing catalog.
This verifier is deliberately non-authorizing; Original305/312/313 and the
registered Broker retain their independent admission and replay requirements.
"""
import base64, re
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
from registrar import need, pub, digest, encoded
from remote_intent import sha, plan

CONTRACT='mad4b.native-owner-exact-intent.v1'
DOMAIN=b'MAD4B_NATIVE_OWNER_EXACT_INTENT_V1\n'
FIELDS={'contract','target','target_sha256','channel','decision','request_id',
        'issued_epoch','expires_epoch','signature'}
CHANNELS={'registry_ssh_wpcli','docker_wpcli'}

def body(doc):
    return DOMAIN+encoded({k:v for k,v in doc.items() if k!='signature'})

def native_target(operation,destination,owner,review_digest):
    need(destination['provider'] in CHANNELS,'NATIVE_INTENT_CHANNEL_NOT_REGISTERED')
    need(sha(review_digest),'NATIVE_INTENT_EXACT_REVIEW_REQUIRED')
    target=plan(operation,destination,owner,review_digest)
    target['channel']=destination['provider']
    target['host_id']=destination['host_id']
    return target

def verify(doc,target,owner,registration,site_binding,now):
    need(owner['state']=='OWNER_IDENTITY_VERIFIED' and registration is not None
         and registration['state']=='ACTIVE','GLOBAL_OWNER_NOT_ACTIVE')
    need(site_binding is not None and site_binding['state']=='ACTIVE','OWNER_SITE_BINDING_NOT_ACTIVE')
    need(target['channel'] in CHANNELS,'NATIVE_INTENT_CHANNEL_NOT_REGISTERED')
    for key in ('global_owner_uuid','registration_sha256'):
        need(target[key]==owner[key]==site_binding[key],'NATIVE_INTENT_OWNER_SCOPE_MISMATCH')
    for key in ('company','environment','site_uuid','binding_fingerprint'):
        need(target[key]==site_binding[key],'NATIVE_INTENT_SITE_SCOPE_MISMATCH')
    need(type(doc) is dict and set(doc)==FIELDS and doc['contract']==CONTRACT
         and doc['target']==target and doc['target_sha256']==digest(target)
         and doc['channel']==target['channel'] and doc['decision']=='APPROVE',
         'NATIVE_INTENT_EXACT_TARGET_MISMATCH')
    need(isinstance(doc['request_id'],str) and re.fullmatch('[0-9a-f]{32}',doc['request_id']),
         'NATIVE_INTENT_REQUEST_INVALID')
    need(type(doc['issued_epoch']) is int and type(doc['expires_epoch']) is int
         and doc['issued_epoch']<=now<doc['expires_epoch']
         and 0<doc['expires_epoch']-doc['issued_epoch']<=600,'NATIVE_INTENT_NOT_CURRENT')
    sig=base64.b64decode(doc['signature'],validate=True)
    need(len(sig)==64,'NATIVE_INTENT_SIGNATURE_INVALID')
    Ed25519PublicKey.from_public_bytes(pub(registration['owner_stepup_public_b64'])).verify(sig,body(doc))
    return {'state':'NATIVE_OWNER_INTENT_VERIFIED_NOT_AUTHORITY',
            'request_id':doc['request_id'],'intent_sha256':digest(doc),
            'target_sha256':digest(target),'channel':target['channel'],
            'oauth_required':False,'owner_signature_verified':True,
            'standing_grant_verified':False,'broker_claim_verified':False,
            'authorization_conferred':False,'execution_dispatched':False}
