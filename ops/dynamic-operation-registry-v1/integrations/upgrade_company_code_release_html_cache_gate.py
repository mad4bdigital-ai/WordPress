#!/usr/bin/env python3
"""First-party, rollback-safe enrollment of the Original313 HTML cache gate.

Updates only the enrolled company.code.release independent verifier pin.
Does not change the original Worker, signer keys, policy, grants, jobs or sites.
"""
from __future__ import annotations
import argparse, hashlib, json, os, shutil, subprocess, sys, tempfile
from pathlib import Path

OPS=Path(__file__).resolve().parents[2]
REPO=OPS.parent
REGISTRY_SOURCE=OPS/'dynamic-operation-registry-v1'
sys.path.insert(0,str(REGISTRY_SOURCE))
import registry
import first_party_install

INST=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
VERIFIER_REL='company-code-release-v1/original_313_independent_readback.py'
MANIFEST_REL='dynamic-operation-registry-v1/providers/company.code.release/manifest.json'
INDEX_REL='index.json'
SOURCE_VERIFIER=OPS/VERIFIER_REL
BACKUP=Path('/opt/mad4b-company-provisioning/reports/original313-html-cache-gate-v1-20261205')
EXPECTED_VERSION=4
NEW_VERSION=5

def need(ok,reason):
    if not ok: raise registry.RegistryDenied(reason)
def digest(data): return hashlib.sha256(data).hexdigest()
def root_private(path):
    st=path.lstat();need(st.st_uid==0 and not path.is_symlink() and (st.st_mode&0o077)==0,'INSTALLED_FILE_NOT_ROOT_PRIVATE')
def candidate_registry(source:Path, target:Path):
    shutil.copytree(source,target,symlinks=True)
    manifest_path=target/MANIFEST_REL
    manifest=json.loads(manifest_path.read_text())
    need(manifest.get('operation_id')=='company.code.release','WRONG_PROVIDER_OPERATION')
    need(manifest.get('version')==EXPECTED_VERSION,'ACTIVE_PROVIDER_VERSION_CHANGED')
    verifier=target/VERIFIER_REL
    verifier.write_bytes(SOURCE_VERIFIER.read_bytes());verifier.chmod(0o600)
    manifest['verifier']['sha256']=digest(SOURCE_VERIFIER.read_bytes())
    manifest['version']=NEW_VERSION
    manifest_bytes=registry.canonical(manifest)+b'\n'
    manifest_path.write_bytes(manifest_bytes);manifest_path.chmod(0o600)
    index_path=target/INDEX_REL
    index=json.loads(index_path.read_text())
    rows=[row for row in index.get('providers',[]) if row.get('manifest')==MANIFEST_REL]
    need(len(rows)==1,'PROVIDER_INDEX_ENTRY_NOT_UNIQUE')
    for row in index['providers']:
        if row['manifest']==MANIFEST_REL: row['sha256']=digest(manifest_bytes)
    commit=subprocess.check_output(['git','-C',str(REPO),'rev-parse','HEAD'],text=True).strip()
    index['company_code_release_verifier_upgrade_commit']=commit
    index_path.write_bytes(registry.canonical(index)+b'\n');index_path.chmod(0o600)
    checked=registry.Registry(target)
    active=checked.resolve('company.code.release')
    need(active['version']==NEW_VERSION,'CANDIDATE_PROVIDER_VERSION_MISMATCH')
    need(active['verifier']['sha256']==digest(SOURCE_VERIFIER.read_bytes()),'CANDIDATE_VERIFIER_PIN_MISMATCH')
    return checked,commit

def validate_source_commit():
    need(os.geteuid()==0,'FIRST_PARTY_ROOT_REQUIRED')
    paths=[SOURCE_VERIFIER,OPS/'company-code-release-v1/tests/test_original_313_independent_readback.py',Path(__file__)]
    for p in paths:
        rel=p.relative_to(REPO).as_posix()
        need(not subprocess.check_output(['git','-C',str(REPO),'status','--porcelain','--',rel]),'SOURCE_FILE_NOT_COMMITTED:'+rel)
        committed=subprocess.check_output(['git','-C',str(REPO),'show','HEAD:'+rel])
        need(committed==p.read_bytes(),'SOURCE_DIFFERS_FROM_COMMITTED_HEAD:'+rel)
    live=registry.Registry(INST)
    old=live.resolve('company.code.release')
    need(old['version']==EXPECTED_VERSION,'ACTIVE_PROVIDER_VERSION_CHANGED')
    need(old['verifier']['path']==VERIFIER_REL,'ACTIVE_VERIFIER_PATH_CHANGED')
    for rel in (VERIFIER_REL,MANIFEST_REL,INDEX_REL): root_private(INST/rel)
    need(digest((INST/VERIFIER_REL).read_bytes())==old['verifier']['sha256'],'ACTIVE_VERIFIER_DIGEST_DRIFT')
    idx=json.loads((INST/INDEX_REL).read_text())
    rows=[r for r in idx['providers'] if r.get('manifest')==MANIFEST_REL]
    need(len(rows)==1 and digest((INST/MANIFEST_REL).read_bytes())==rows[0]['sha256'],'ACTIVE_MANIFEST_INDEX_DRIFT')
    return live

def run(install=False):
    live=validate_source_commit()
    with tempfile.TemporaryDirectory(prefix='mad4b-original313-cache-gate-') as td:
        tmp=Path(td);tmp.chmod(0o700);candidate=tmp/'registry';checked,commit=candidate_registry(INST,candidate)
        result={'contract':'mad4b.original313-html-cache-gate-enrollment.v1',
          'state':'CANDIDATE_REGISTRY_VALIDATED_NOT_INSTALLED',
          'source_git_commit':commit,'from_version':EXPECTED_VERSION,'to_version':NEW_VERSION,
          'candidate_registry_validated':True,'provider_set_unchanged':set(live.manifests)==set(checked.manifests),
          'original313_public_key_unchanged':checked.independent_verifier_public_key==live.independent_verifier_public_key,
          'host312_public_key_unchanged':checked.host_resource_312_public_key==live.host_resource_312_public_key,
          'worker_modified':False,'grant_issued':False,'company_site_mutated':False}
        need(result['provider_set_unchanged'],'PROVIDER_SET_CHANGED')
        need(result['original313_public_key_unchanged'] and result['host312_public_key_unchanged'],'TRUST_ANCHOR_CHANGED')
        if not install:return result
        need(not BACKUP.exists(),'FIRST_PARTY_BACKUP_ALREADY_EXISTS')
        BACKUP.mkdir(parents=True,mode=0o700);BACKUP.chmod(0o700)
        originals={rel:(INST/rel).read_bytes() for rel in (VERIFIER_REL,MANIFEST_REL,INDEX_REL)}
        for rel,blob in originals.items():
            out=BACKUP/rel;out.parent.mkdir(parents=True,mode=0o700,exist_ok=True);out.parent.chmod(0o700)
            first_party_install.atomic_private(out,blob)
        changed=[]
        try:
            for rel in (VERIFIER_REL,MANIFEST_REL):
                first_party_install.atomic_private(INST/rel,(candidate/rel).read_bytes());changed.append(rel)
            # Publish index last; readers see either old valid provider or new valid provider.
            first_party_install.atomic_private(INST/INDEX_REL,(candidate/INDEX_REL).read_bytes());changed.append(INDEX_REL)
            final=registry.Registry(INST)
            need(final.resolve('company.code.release')['version']==NEW_VERSION,'INSTALLED_PROVIDER_READBACK_FAILED')
            need(final.independent_verifier_public_key==live.independent_verifier_public_key,'INSTALLED_ORIGINAL313_KEY_CHANGED')
        except BaseException:
            for rel in reversed(changed): first_party_install.atomic_private(INST/rel,originals[rel])
            raise
        result['state']='FIRST_PARTY_ORIGINAL313_CACHE_GATE_ENROLLED'
        result['backup']=str(BACKUP)
        return result

if __name__=='__main__':
    ap=argparse.ArgumentParser();g=ap.add_mutually_exclusive_group(required=True);g.add_argument('--check',action='store_true');g.add_argument('--install',action='store_true');a=ap.parse_args()
    try: print(json.dumps(run(a.install),sort_keys=True))
    except Exception as e: print(json.dumps({'state':'HOLD','reason':type(e).__name__+':'+str(e)[:240]}));raise SystemExit(2)
