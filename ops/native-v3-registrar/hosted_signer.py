"""Independent hosted delegated signer candidate and certificate verification.

Never substitute a hosted service key for the Global Owner or an Original
305/312/313 key. A proof of possession is not delegated authority.
"""
import argparse, base64, hashlib, json, os, re, stat, time
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey,Ed25519PublicKey
from cryptography.hazmat.primitives.serialization import Encoding,PrivateFormat,PublicFormat,NoEncryption,load_pem_private_key
from registrar import encoded,digest,need,pub

PROOF='mad4b.hosted-delegated-signer-possession.v1'
PROOF_DOMAIN=b'MAD4B_HOSTED_DELEGATED_SIGNER_POSSESSION_V1\n'
CERT='mad4b.hosted-delegated-signer-certificate.v1'
CERT_DOMAIN=b'MAD4B_HOSTED_DELEGATED_SIGNER_CERTIFICATE_V1\n'
# The service is a delegate, never permitted to bootstrap the owner,
# register itself, change grants or issue independent verifier evidence.
ALLOWED={'site.identity.qualify','site.profile.reconcile','site.code.atomic.install'}
CERT_FIELDS={'contract','global_owner_uuid','registration_sha256','signer_public_b64',
    'signer_proof_sha256','company','environment','site_uuid','binding_fingerprint',
    'operations','revision','prior_sha256','state','expires_epoch','signatures'}
PROOF_FIELDS={'contract','service','public_b64','nonce','issued_epoch','state','signature'}

def b64(v):return base64.b64encode(v).decode()
def raw(key):return key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)
def body(doc,domain,field):return domain+encoded({k:v for k,v in doc.items() if k!=field})
def signature(key,message):return b64(key.sign(message))
def sha(v):return isinstance(v,str) and re.fullmatch('[0-9a-f]{64}',v) is not None
def verify_sig(key,sig,message):
    rawsig=base64.b64decode(sig,validate=True)
    need(len(rawsig)==64,'HOSTED_SIGNATURE_INVALID')
    Ed25519PublicKey.from_public_bytes(key).verify(rawsig,message)

def proof(key,now):
    doc={'contract':PROOF,'service':'mad4b-delegated-signer',
        'public_b64':b64(raw(key)),'nonce':os.urandom(16).hex(),
        'issued_epoch':now,'state':'CANDIDATE_NOT_ENROLLED'}
    doc['signature']=signature(key,body(doc,PROOF_DOMAIN,'signature'))
    return doc

def verify_proof(doc,now):
    need(type(doc) is dict and set(doc)==PROOF_FIELDS and doc['contract']==PROOF
         and doc['service']=='mad4b-delegated-signer' and doc['state']=='CANDIDATE_NOT_ENROLLED'
         and isinstance(doc['nonce'],str) and re.fullmatch('[0-9a-f]{32}',doc['nonce'])
         and type(doc['issued_epoch']) is int and 0<doc['issued_epoch']<=now+5,
         'HOSTED_SIGNER_PROOF_INVALID')
    key=pub(doc['public_b64'])
    verify_sig(key,doc['signature'],body(doc,PROOF_DOMAIN,'signature'))
    return key

def verify_certificate(doc,owner,registration,pins,site,proof_doc,now,previous=None):
    # These inputs must be loaded from original independently verified stores.
    need(owner['state']=='OWNER_IDENTITY_VERIFIED' and registration['state']=='ACTIVE',
         'GLOBAL_OWNER_NOT_ACTIVE')
    key=verify_proof(proof_doc,now)
    owner_key=pub(registration['owner_stepup_public_b64'])
    need(key not in set(pins.values())|{owner_key},'HOSTED_SIGNER_MUST_BE_DISTINCT')
    need(type(doc) is dict and set(doc)==CERT_FIELDS and doc['contract']==CERT
         and doc['global_owner_uuid']==owner['global_owner_uuid']
         and doc['registration_sha256']==owner['registration_sha256']
         and doc['signer_public_b64']==proof_doc['public_b64']
         and doc['signer_proof_sha256']==digest(proof_doc)
         and doc['state'] in ('ACTIVE','REVOKED') and doc['expires_epoch'] is None,
         'HOSTED_CERTIFICATE_SCOPE_INVALID')
    need(all(doc[k]==site[v] for k,v in [('company','company_id'),('environment','environment'),
         ('site_uuid','site_uuid'),('binding_fingerprint','binding_fingerprint')]),
         'HOSTED_CERTIFICATE_TARGET_MISMATCH')
    ops=doc['operations']
    need(type(ops) is list and all(isinstance(x,str) for x in ops)
         and bool(ops) and ops==sorted(set(ops)) and set(ops)<=ALLOWED,
         'HOSTED_CERTIFICATE_OPERATIONS_DENIED')
    need(type(doc['revision']) is int and doc['revision']==(1 if previous is None else previous['revision']+1)
         and doc['prior_sha256']==('0'*64 if previous is None else digest(previous)),
         'HOSTED_CERTIFICATE_REVISION_INVALID')
    if doc['state']=='REVOKED':
        need(previous is not None and previous['state']=='ACTIVE'
             and all(doc[k]==previous[k] for k in ('signer_public_b64','company','environment','site_uuid','operations')),
             'HOSTED_CERTIFICATE_REVOKE_TARGET_INVALID')
    keys={'owner':owner_key,'original305':pins['original305'],'original313':pins['original313']}
    need(len(set(keys.values()))==len(keys) and type(doc['signatures']) is dict
         and set(doc['signatures'])==set(keys),'HOSTED_CERTIFICATE_SIGNATURE_SET_INVALID')
    for role,k in keys.items():verify_sig(k,doc['signatures'][role],body(doc,CERT_DOMAIN,'signatures'))
    return {'state':'HOSTED_DELEGATE_CERTIFICATE_VERIFIED' if doc['state']=='ACTIVE' else 'HOSTED_DELEGATE_REVOKED',
        'certificate_sha256':digest(doc),'global_owner_uuid':owner['global_owner_uuid'],
        'site_uuid':doc['site_uuid'],'authorization_conferred':False,
        'standing_grant_verified':False,'execution_dispatched':False}

def new_file(path,data):
    fd=os.open(path,os.O_CREAT|os.O_EXCL|os.O_WRONLY|os.O_NOFOLLOW,0o600)
    with os.fdopen(fd,'wb') as f:f.write(data);f.flush();os.fsync(f.fileno())

def initialize_candidate(directory):
    # Run only as the dedicated unprivileged service identity, never root.
    need(os.geteuid()!=0 and directory.is_absolute() and directory.resolve()==directory
         and directory.is_dir() and directory.stat().st_uid==os.geteuid()
         and stat.S_IMODE(directory.stat().st_mode)==0o700,'HOSTED_PRIVATE_SERVICE_DIRECTORY_REQUIRED')
    keypath=directory/'delegate-key.pem';proofpath=directory/'public-proof.json'
    if keypath.exists():
        need(not keypath.is_symlink() and keypath.stat().st_uid==os.geteuid()
             and stat.S_IMODE(keypath.stat().st_mode)==0o600,'HOSTED_KEY_PATH_INVALID')
        key=load_pem_private_key(keypath.read_bytes(),password=None)
        need(isinstance(key,Ed25519PrivateKey),'HOSTED_KEY_TYPE_INVALID')
    else:
        need(not proofpath.exists(),'HOSTED_PROOF_WITHOUT_KEY')
        key=Ed25519PrivateKey.generate()
        new_file(keypath,key.private_bytes(Encoding.PEM,PrivateFormat.PKCS8,NoEncryption()))
    if proofpath.exists():
        need(not proofpath.is_symlink() and proofpath.stat().st_uid==os.geteuid()
             and stat.S_IMODE(proofpath.stat().st_mode)==0o600,'HOSTED_PROOF_PATH_INVALID')
        doc=json.loads(proofpath.read_text())
        need(verify_proof(doc,int(time.time()))==raw(key),'HOSTED_PROOF_KEY_MISMATCH')
    else:
        doc=proof(key,int(time.time()))
        new_file(proofpath,encoded(doc)+b'\n')
    fd=os.open(directory,os.O_RDONLY|os.O_DIRECTORY)
    try:os.fsync(fd)
    finally:os.close(fd)
    return {'state':'HOSTED_SIGNER_CANDIDATE_NOT_ENROLLED',
        'public_fingerprint_sha256':hashlib.sha256(raw(key)).hexdigest(),
        'proof_sha256':digest(doc),'private_key_exported':False,
        'authorization_conferred':False,'signing_endpoint_enabled':False}

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('action',choices=['initialize-candidate'])
    p.add_argument('--state-dir',type=Path,required=True)
    args=p.parse_args()
    print(json.dumps(initialize_candidate(args.state_dir),sort_keys=True))
