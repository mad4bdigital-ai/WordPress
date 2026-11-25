"""Read the public candidate proof only; no access to private signing material."""
import json,hashlib,os,pwd,stat,time
from pathlib import Path
from registrar import need,digest
from hosted_signer import verify_proof

def read_public_proof():
    root=Path('/var/lib/mad4b-delegated-signer')
    if not root.exists():
        return None
    uid=pwd.getpwnam('mad4b-delegated-signer').pw_uid
    need(root.resolve()==root and root.is_dir() and root.stat().st_uid==uid
         and stat.S_IMODE(root.stat().st_mode)==0o700,'HOSTED_SIGNER_STORE_UNTRUSTED')
    p=root/'public-proof.json'
    need(not p.is_symlink() and p.is_file() and p.stat().st_uid==uid
         and stat.S_IMODE(p.stat().st_mode)==0o600 and p.stat().st_size<=16384,
         'HOSTED_SIGNER_PUBLIC_PROOF_UNTRUSTED')
    proof=json.loads(p.read_bytes())
    verify_proof(proof,int(time.time()))
    return proof

def status():
    proof=read_public_proof()
    if proof is None:return {'state':'HOSTED_SIGNER_NOT_INITIALIZED','authorization_conferred':False}
    public=verify_proof(proof,int(time.time()))
    return {'state':'HOSTED_SIGNER_CANDIDATE_POSSESSION_VERIFIED',
        'public_fingerprint_sha256':hashlib.sha256(public).hexdigest(),
        'proof_sha256':digest(proof),'certificate_admission_implemented':True,
        'certificate_store_ready':Path('/var/lib/mad4b/original-host-v3/hosted-signer-certificates').is_dir(),'signing_endpoint_enabled':False,
        'authority_conferred':False,'authorization_conferred':False,
        'private_key_read':False,'execution_dispatched':False}

if __name__=='__main__':print(json.dumps(status(),sort_keys=True))
