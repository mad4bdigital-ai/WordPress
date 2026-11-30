"""Independent first-party V3 provider role registration, not a tenant grant.

Existing trusted master/312/313 pins are supplied by the root adapter.
A new owner device needs proof of possession and existing independent roles'
signed registration; no signer is created by this component.
"""
from __future__ import annotations
import base64,fcntl,hashlib,json,os,re,stat
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey

CONTRACT='mad4b.original-v3.provider-role-registration.v1'
ROLES=('original305','original312','original313')
FIELDS={'contract','scope','revision','prior_sha256','state','expires_epoch','role_public_b64',
        'owner_stepup_public_b64','signatures'}
DOMAIN=b'MAD4B_ORIGINAL_V3_PROVIDER_ROLE_REGISTRATION_V1\n'

def need(ok,why):
    if not ok:raise ValueError(why)
def encoded(obj):
    return json.dumps(obj,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
def body(doc):
    return DOMAIN+encoded({k:v for k,v in doc.items() if k!='signatures'})
def digest(doc):return hashlib.sha256(encoded(doc)).hexdigest()
def pub(s):
    need(isinstance(s,str),'REGISTRATION_PUBLIC_KEY_INVALID')
    v=base64.b64decode(s,validate=True)
    need(len(v)==32 and base64.b64encode(v).decode()==s,'REGISTRATION_PUBLIC_KEY_INVALID')
    return v

def validate(doc,pins,scope,previous=None):
    need(type(doc) is dict and set(doc)==FIELDS and doc['contract']==CONTRACT
         and doc['scope']==scope and doc['state'] in ('ACTIVE','REVOKED')
         and doc['expires_epoch'] is None,'REGISTRATION_SHAPE_INVALID')
    need(set(pins)==set(ROLES) and all(type(k) is bytes and len(k)==32 for k in pins.values())
         and len(set(pins.values()))==3,'FIRSTPARTY_ROLE_PINS_INVALID')
    need(type(doc['revision']) is int and doc['revision']==(1 if previous is None else previous['revision']+1)
         and doc['prior_sha256']==('0'*64 if previous is None else digest(previous)),'REGISTRATION_REVISION_MISMATCH')
    need(type(doc['role_public_b64']) is dict and set(doc['role_public_b64'])==set(ROLES)
         and all(pub(doc['role_public_b64'][k])==pins[k] for k in ROLES),'REGISTRATION_PIN_SUBSTITUTION')
    owner=pub(doc['owner_stepup_public_b64'])
    need(owner not in pins.values(),'OWNER_DEVICE_MUST_BE_INDEPENDENT')
    if doc['state']=='REVOKED':
        need(previous is not None and previous['state']=='ACTIVE'
             and previous['owner_stepup_public_b64']==doc['owner_stepup_public_b64'],
             'REGISTRATION_REVOKE_TARGET_INVALID')
        required={'original305','original313'}
    else:
        required=set(ROLES)|{'owner_stepup'}
    need(type(doc['signatures']) is dict and set(doc['signatures'])==required,'REGISTRATION_SIGNATURE_SET_INVALID')
    keys={**pins,'owner_stepup':owner}
    for k in required:
        sig=base64.b64decode(doc['signatures'][k],validate=True)
        need(len(sig)==64,'REGISTRATION_SIGNATURE_INVALID')
        Ed25519PublicKey.from_public_bytes(keys[k]).verify(sig,body(doc))
    return doc

def protected(root):
    need(root.is_absolute() and root.resolve()==root and root.is_dir()
         and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,'REGISTRAR_STORE_NOT_PRIVATE')

def load_history(root,pins,scope):
    protected(root)
    files=sorted(root.glob('revision-*.json'))
    previous=None
    history=[]
    for f in files:
        need(not f.is_symlink() and f.is_file() and f.stat().st_uid==0
             and stat.S_IMODE(f.stat().st_mode)==0o600 and f.stat().st_size<=16384,'REGISTRATION_FILE_UNTRUSTED')
        doc=json.loads(f.read_text())
        need(f.name=='revision-%020d.json'%doc['revision'],'REGISTRATION_FILENAME_INVALID')
        previous=validate(doc,pins,scope,previous)
        history.append(previous)
    return history

def load(root,pins,scope):
    history=load_history(root,pins,scope)
    return history[-1] if history else None

def register(root,doc,pins,scope):
    protected(root)
    fd=os.open(root/'.lock',os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX)
        previous=load(root,pins,scope)
        if previous==doc:return previous
        validate(doc,pins,scope,previous)
        # Atomic no-overwrite and durable history; a partial write fails closed.
        dest=root/('revision-%020d.json'%doc['revision'])
        tmp=root/('.pending-'+os.urandom(8).hex())
        with tmp.open('xb') as out:
            os.fchmod(out.fileno(),0o600);out.write(encoded(doc)+b'\n');out.flush();os.fsync(out.fileno())
        try:os.link(tmp,dest,follow_symlinks=False)
        finally:tmp.unlink()
        d=os.open(root,os.O_DIRECTORY|os.O_RDONLY)
        try:os.fsync(d)
        finally:os.close(d)
        return load(root,pins,scope)
    finally:os.close(fd)
