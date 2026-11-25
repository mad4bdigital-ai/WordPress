"""Protected journal of independently signed hosted delegate certificates.

This is an intake/evidence store, not an authority issuer. Local history
cannot prove that an independent high-water record has not been truncated.
"""
import fcntl,json,os,stat
from registrar import protected,need,digest,encoded
from global_owner import identity
from hosted_signer import verify_certificate

def load_chain(root,history,pins,site,proof,now):
    protected(root)
    regs={digest(r):r for r in history}
    previous=None
    for p in sorted(root.glob('revision-*.json')):
        st=p.lstat()
        need(stat.S_ISREG(st.st_mode) and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600
             and 0<st.st_size<=16384,'HOSTED_CERTIFICATE_FILE_UNTRUSTED')
        doc=json.loads(p.read_bytes())
        need(type(doc.get('revision')) is int and p.name=='revision-%020d.json'%doc['revision'],
             'HOSTED_CERTIFICATE_FILENAME_INVALID')
        reg=regs.get(doc.get('registration_sha256'))
        need(reg is not None,'HOSTED_CERTIFICATE_REGISTRATION_UNKNOWN')
        historical=dict(site,binding_fingerprint=doc['binding_fingerprint'])
        verify_certificate(doc,identity(history[0],reg),reg,pins,historical,proof,now,previous)
        previous=doc
    return previous

def register_certificate(root,doc,history,pins,site,proof,now):
    protected(root)
    need(bool(history),'GLOBAL_OWNER_NOT_ACTIVE')
    current=history[-1]
    owner=identity(history[0],current)
    fd=os.open(root/'.lock',os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX)
        prior=load_chain(root,history,pins,site,proof,now)
        if prior==doc:
            need(doc['registration_sha256']==owner.get('registration_sha256') and
                 doc['binding_fingerprint']==site['binding_fingerprint'],
                 'HOSTED_CERTIFICATE_REQUALIFICATION_REQUIRED')
            return doc
        verify_certificate(doc,owner,current,pins,site,proof,now,prior)
        dest=root/('revision-%020d.json'%doc['revision'])
        temp=root/('.pending-'+os.urandom(12).hex())
        try:
            with temp.open('xb') as out:
                os.fchmod(out.fileno(),0o600)
                out.write(encoded(doc)+b'\n');out.flush();os.fsync(out.fileno())
            os.link(temp,dest,follow_symlinks=False)
        finally:temp.unlink(missing_ok=True)
        d=os.open(root,os.O_RDONLY|os.O_DIRECTORY)
        try:os.fsync(d)
        finally:os.close(d)
        result=load_chain(root,history,pins,site,proof,now)
        need(result==doc,'HOSTED_CERTIFICATE_READBACK_MISMATCH')
        return result
    finally:os.close(fd)

def readiness(owner,row,site,operation,broker_enrolled,site_binding=None):
    blockers=[]
    if owner.get('state')!='OWNER_IDENTITY_VERIFIED':blockers.append('GLOBAL_OWNER_NOT_REGISTERED_OR_INACTIVE')
    if site_binding is None or site_binding.get('state')!='ACTIVE':
        blockers.append('OWNER_SITE_BINDING_NOT_ACTIVE')
    if row is None:blockers.append('HOSTED_CERTIFICATE_NOT_REGISTERED')
    elif row['state']!='ACTIVE':blockers.append('HOSTED_CERTIFICATE_REVOKED')
    else:
        if row['registration_sha256']!=owner.get('registration_sha256') or row['binding_fingerprint']!=site['binding_fingerprint']:
            blockers.append('HOSTED_CERTIFICATE_REQUALIFICATION_REQUIRED')
        if operation not in row['operations']:blockers.append('HOSTED_CERTIFICATE_OPERATION_NOT_COVERED')
    if not broker_enrolled:blockers.append('BROKER_OPERATION_NOT_REGISTERED')
    blockers+=['INDEPENDENT_HIGHWATER_NOT_VERIFIED','STANDING_GRANT_NOT_VERIFIED',
               'EXACT_BROKER_CLAIM_NOT_VERIFIED','SIGNING_ENDPOINT_NOT_ENABLED']
    return {'state':'HOSTED_SIGNER_HELD','operation':operation,'site_uuid':site['site_uuid'],
            'certificate_revision':row['revision'] if row else None,
            'certificate_state':row['state'] if row else 'NOT_REGISTERED',
            'broker_operation_enrolled':broker_enrolled,'blockers':blockers,
            'authorization_conferred':False,'execution_dispatched':False}
