"""Verify original-role signed Registry index transitions, not owner admission.

Genesis remains the existing root census. Each transition is independently
signed by all three original roles and binds the exact old and new index,
unchanged publisher policy, and genesis census. Never creates a signature,
changes a trust pin, installs a provider or issues an execution grant.
"""
import base64,hashlib,json,re,stat
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
from registrar import ROLES,need,encoded,digest

CONTRACT='mad4b.original-v3.registry-provenance-transition.v1'
DOMAIN=b'MAD4B_ORIGINAL_V3_REGISTRY_PROVENANCE_TRANSITION_V1\n'
FIELDS={'contract','scope','revision','prior_sha256','census_sha256',
        'previous_index_sha256','next_index_sha256','publisher_policy_sha256','signatures'}
def sha(raw):return hashlib.sha256(raw).hexdigest()
def is_sha(s):return isinstance(s,str) and re.fullmatch('[a-f0-9]{64}',s) is not None
def body(doc):return DOMAIN+encoded({k:v for k,v in doc.items() if k!='signatures'})

def verify_chain(census_raw,index_raw,policy_raw,pins,records):
    census=json.loads(census_raw)
    policy=sha(policy_raw)
    need(census['existing_firstparty_publisher_policy_sha256']==policy,'ORIGINAL_POLICY_PROVENANCE_CHANGED')
    need(set(pins)==set(ROLES) and all(type(k) is bytes and len(k)==32 for k in pins.values())
         and len(set(pins.values()))==3,'ORIGINAL_ROLE_PINS_INVALID')
    expected=census['existing_firstparty_registry_sha256']
    prior='0'*64
    seen={expected}
    need(is_sha(expected) and type(records) is list and len(records)<=256,'REGISTRY_PROVENANCE_HISTORY_INVALID')
    for n,doc in enumerate(records,1):
        need(type(doc) is dict and set(doc)==FIELDS and doc['contract']==CONTRACT
             and doc['scope']=='mad4b-central:staging' and type(doc['revision']) is int and doc['revision']==n
             and doc['prior_sha256']==prior and doc['census_sha256']==sha(census_raw)
             and doc['previous_index_sha256']==expected and doc['publisher_policy_sha256']==policy
             and is_sha(doc['next_index_sha256']) and doc['next_index_sha256'] not in seen,
             'REGISTRY_PROVENANCE_TRANSITION_MISMATCH')
        need(type(doc['signatures']) is dict and set(doc['signatures'])==set(ROLES),
             'REGISTRY_PROVENANCE_SIGNATURE_SET_INVALID')
        for role in ROLES:
            signature=base64.b64decode(doc['signatures'][role],validate=True)
            need(len(signature)==64,'REGISTRY_PROVENANCE_SIGNATURE_INVALID')
            Ed25519PublicKey.from_public_bytes(pins[role]).verify(signature,body(doc))
        expected=doc['next_index_sha256'];seen.add(expected);prior=digest(doc)
    need(sha(index_raw)==expected,'ORIGINAL_ROLE_PROVENANCE_CHANGED')
    return {'state':'ORIGINAL_REGISTRY_PROVENANCE_VERIFIED','revision':len(records),
            'index_sha256':expected,'authorization_conferred':False}

def load_transitions(root):
    # A missing journal preserves the existing exact genesis check.
    if not root.exists() and not root.is_symlink():return []
    need(root.is_absolute() and root.resolve()==root and root.is_dir()
         and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,
         'REGISTRY_PROVENANCE_STORE_UNTRUSTED')
    files=sorted(root.iterdir())
    need(len(files)<=256,'REGISTRY_PROVENANCE_HISTORY_LIMIT')
    result=[]
    for i,p in enumerate(files,1):
        need(p.name=='revision-%020d.json'%i and not p.is_symlink() and p.is_file()
             and p.stat().st_uid==0 and stat.S_IMODE(p.stat().st_mode)==0o600
             and 0<p.stat().st_size<=16384,'REGISTRY_PROVENANCE_RECORD_UNTRUSTED')
        result.append(json.loads(p.read_bytes()))
    return result
