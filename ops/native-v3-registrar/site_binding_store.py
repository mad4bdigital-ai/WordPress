"""Protected per-site binding journal. Only signed revisions may be registered."""
from pathlib import Path
import os,fcntl,json,stat
from registrar import protected,need,digest,encoded
from global_owner import identity,validate_binding,UUID

def load_bindings(root,history,pins,destination):
    protected(root)
    regs={digest(r):r for r in history}
    previous=None
    for file in sorted(root.glob('revision-*.json')):
        need(not file.is_symlink() and file.is_file() and file.stat().st_uid==0
             and stat.S_IMODE(file.stat().st_mode)==0o600 and file.stat().st_size<=16384,
             'OWNER_SITE_JOURNAL_FILE_UNTRUSTED')
        doc=json.loads(file.read_text())
        need(file.name=='revision-%020d.json'%doc['revision'],'OWNER_BINDING_FILENAME_INVALID')
        reg=regs.get(doc.get('registration_sha256'))
        need(reg is not None,'OWNER_BINDING_REGISTRATION_UNKNOWN')
        # Historical host fingerprint may differ after a verified migration.
        # Scope is immutable; the latest binding must match the live destination.
        historical=dict(destination,binding_fingerprint=doc.get('binding_fingerprint'))
        previous=validate_binding(doc,identity(history[0],reg),reg,pins,historical,previous)
    return previous

def current_binding(root,history,pins,destination):
    owner=identity(history[0] if history else None,history[-1] if history else None)
    need(owner['state']=='OWNER_IDENTITY_VERIFIED','GLOBAL_OWNER_NOT_ACTIVE')
    row=load_bindings(root,history,pins,destination)
    if row is None:return None
    need(row['registration_sha256']==owner['registration_sha256']
         and row['binding_fingerprint']==destination['binding_fingerprint'],
         'OWNER_SITE_BINDING_REQUALIFICATION_REQUIRED')
    return row

def register_binding(root,doc,history,pins,destination):
    protected(root)
    need(bool(history),'GLOBAL_OWNER_NOT_ACTIVE')
    fd=os.open(root/'.lock',os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX)
        prior=load_bindings(root,history,pins,destination)
        if prior==doc:return current_binding(root,history,pins,destination)
        validate_binding(doc,identity(history[0],history[-1]),history[-1],pins,destination,prior)
        dest=root/('revision-%020d.json'%doc['revision'])
        tmp=root/('.pending-'+os.urandom(8).hex())
        try:
            with tmp.open('xb') as f:
                os.fchmod(f.fileno(),0o600);f.write(encoded(doc)+b'\n');f.flush();os.fsync(f.fileno())
            os.link(tmp,dest,follow_symlinks=False)
        finally:tmp.unlink(missing_ok=True)
        fd2=os.open(root,os.O_RDONLY|os.O_DIRECTORY)
        try:os.fsync(fd2)
        finally:os.close(fd2)
        return current_binding(root,history,pins,destination)
    finally:os.close(fd)
