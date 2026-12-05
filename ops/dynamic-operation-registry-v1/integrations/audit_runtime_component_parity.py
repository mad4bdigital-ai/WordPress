#!/usr/bin/env python3
"""Read-only parity audit for the root-enrolled dynamic registry runtime."""
import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess

SOURCE=Path(__file__).resolve().parents[1]
REPO=SOURCE.parents[1]
INSTALLED=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
COMPONENTS=('registry.py','admission.py','worker_adapter.py')

def digest(data):
    return hashlib.sha256(data).hexdigest()

def audit(source=SOURCE,installed=INSTALLED,repo=REPO):
    rows=[]
    for name in COMPONENTS:
        src=source/name
        dest=installed/name
        for path in (src,dest):
            meta=path.lstat()
            if not stat.S_ISREG(meta.st_mode) or meta.st_uid!=0 or meta.st_mode&0o022:
                raise ValueError('UNTRUSTED_COMPONENT:'+str(path))
        raw=src.read_bytes()
        committed=subprocess.check_output(['git','-C',str(repo),'show','HEAD:ops/dynamic-operation-registry-v1/'+name])
        if raw!=committed:
            raise ValueError('SOURCE_NOT_COMMITTED:'+name)
        current=dest.read_bytes()
        rows.append({'component':name,'source_sha256':digest(raw),
                     'installed_sha256':digest(current),'identical':raw==current})
    index=installed/'index.json'
    meta=index.lstat()
    if not stat.S_ISREG(meta.st_mode) or meta.st_uid!=0 or meta.st_mode&0o077:
        raise ValueError('UNTRUSTED_ENROLLED_INDEX')
    enrolled=json.loads(index.read_bytes())
    if enrolled.get('installed_by_first_party') is not True:
        raise ValueError('REGISTRY_NOT_FIRST_PARTY_ENROLLED')
    return {'contract':'mad4b.registry.runtime-component-parity.v1',
            'state':'SOURCE_PARITY_AUDIT_ONLY',
            'source_head':subprocess.check_output(['git','-C',str(repo),'rev-parse','HEAD'],text=True).strip(),
            'provider_count':len(enrolled.get('providers',[])),
            'components':rows,'all_identical':all(r['identical'] for r in rows),
            'deployment_authorized':False,'production_mutated':False}

if __name__=='__main__':
    print(json.dumps(audit(),sort_keys=True))
