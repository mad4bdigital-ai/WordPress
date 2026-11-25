"""Verify existing v143 device possession; prepare unsigned registration only."""
from __future__ import annotations
import base64,re
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
from registrar import CONTRACT,ROLES,pub,need,digest,encoded
PROOF_FIELDS={'contract','company','environment','site_uuid','target_host_id',
              'owner_model_requested','owner_device_public_b64','nonce','issued_epoch','state','signature'}
PROOF_DOMAIN=b'MAD4B_OWNER_V143_DEVICE_KEY_POSSESSION_ONLY\n'
SCOPE=('mad4b-central','staging','e5e64bca-ed62-48d2-b2b3-dff693cd702a','hostinger-primary')

def prepare(proof,pins,previous,now):
    need(type(proof) is dict and set(proof)==PROOF_FIELDS
         and proof['contract']=='mad4b.owner-v143.local-device-proof-only.v1'
         and tuple(proof[k] for k in ('company','environment','site_uuid','target_host_id'))==SCOPE
         and proof['owner_model_requested']=='SINGLE_OWNER'
         and proof['state']=='UNENROLLED_PENDING_FIRSTPARTY_OWNER_IDENTITY_REGISTRAR'
         and isinstance(proof['nonce'],str) and re.fullmatch('[a-f0-9]{32}',proof['nonce'])
         and type(proof['issued_epoch']) is int and 0<proof['issued_epoch']<=now+5,
         'OWNER_DEVICE_PROOF_SHAPE_INVALID')
    owner=pub(proof['owner_device_public_b64'])
    need(owner not in pins.values(),'OWNER_DEVICE_MUST_BE_INDEPENDENT')
    signature=base64.b64decode(proof['signature'],validate=True)
    need(len(signature)==64,'OWNER_DEVICE_PROOF_SIGNATURE_INVALID')
    Ed25519PublicKey.from_public_bytes(owner).verify(signature,PROOF_DOMAIN+encoded(
        {k:v for k,v in proof.items() if k!='signature'}))
    # Possession proof has no grant authority; the existing enrolled owner is
    # retained unless explicitly replaced by a signed registration revision.
    if previous is not None and previous['state']=='ACTIVE':
        need(previous['owner_stepup_public_b64']==proof['owner_device_public_b64'],
             'EXISTING_ACTIVE_OWNER_DO_NOT_REPLACE')
        return {'state':'EXISTING_REGISTRATION_REUSE_REQUIRED','registration_candidate':None,
                'owner_device_possession_verified':True,'authorization_conferred':False}
    return {'state':'UNSIGNED_REGISTRATION_CANDIDATE',
            'owner_device_possession_verified':True,'authorization_conferred':False,
            'registration_candidate':{'contract':CONTRACT,'scope':':'.join(SCOPE[:2]),
                'revision':1 if previous is None else previous['revision']+1,
                'prior_sha256':'0'*64 if previous is None else digest(previous),
                'state':'ACTIVE','expires_epoch':None,
                'role_public_b64':{r:base64.b64encode(pins[r]).decode() for r in ROLES},
                'owner_stepup_public_b64':proof['owner_device_public_b64'],'signatures':{}}}
