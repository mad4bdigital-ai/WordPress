#!/usr/bin/env python3
"""First-party, rollback-safe upgrade of company.code.release Provider to v12.

Copies only manifest-pinned provider components from committed source, repins
sibling dependency manifests when a dependency is shared, and preserves every
registered operation and trust anchor. Never creates a release Job or Grant.
"""
from __future__ import annotations
import argparse, copy, hashlib, json, os, shutil, stat, subprocess, sys, tempfile
from pathlib import Path

OPS=Path(__file__).resolve().parents[2]
REPO=OPS.parent
SOURCE_REGISTRY=OPS/'dynamic-operation-registry-v1'
INST=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
MANIFEST_REL='dynamic-operation-registry-v1/providers/company.code.release/manifest.json'
INDEX_REL='index.json'
FROM_VERSION=5
TO_VERSION=12
BACKUP=Path('/var/lib/mad4b/company-code-release/provider-v12-backup-20261205')
sys.path.insert(0,str(SOURCE_REGISTRY))
import registry
import first_party_install

def need(ok,reason):
    if not ok: raise registry.RegistryDenied(reason)
def sha(data): return hashlib.sha256(data).hexdigest()
def canon(obj): return json.dumps(obj,ensure_ascii=False,sort_keys=True,separators=(',',':')).encode()
def relpath(value):
    p=Path(value)
    need(not p.is_absolute() and '..' not in p.parts and '\\' not in value and p.as_posix()==value,'UNSAFE_PROVIDER_PATH')
    return p
def trusted_source(path):
    st=path.lstat()
    need(stat.S_ISREG(st.st_mode) and st.st_uid==0 and not st.st_mode&0o022,'SOURCE_COMPONENT_NOT_ROOT_TRUSTED:'+str(path))
    return path.read_bytes()
def source_matches_head(relative,raw):
    path='ops/'+relative
    committed=subprocess.check_output(['git','-C',str(REPO),'show','HEAD:'+path])
    need(committed==raw,'SOURCE_COMPONENT_NOT_COMMITTED_AT_HEAD:'+relative)
def component_rows(manifest):
    rows=[]
    for key in ('handler','verifier','evidence','preclaim','finalizer'):
        if key in manifest: rows.append((key,manifest[key]))
    for row in manifest.get('dependencies',[]): rows.append(('dependency',row))
    return rows

def build_candidate(candidate):
    need(os.geteuid()==0,'FIRST_PARTY_ROOT_REQUIRED')
    live=registry.Registry(INST)
    old=live.resolve('company.code.release')
    desired_path=OPS/MANIFEST_REL
    desired_raw=trusted_source(desired_path)
    desired=json.loads(desired_raw)
    need(old.get('version')==FROM_VERSION and desired.get('version')==TO_VERSION,'EXACT_PROVIDER_VERSION_TRANSITION_REQUIRED')
    for key in ('operation_id','provider','plan_contract','command','evidence_schema'):
        need(old.get(key)==desired.get(key),'PROVIDER_IDENTITY_CHANGED:'+key)
    for key in ('handler','verifier','evidence'):
        need(old[key]['path']==desired[key]['path'],'PROVIDER_COMPONENT_PATH_CHANGED:'+key)
    need(old.get('command')==desired.get('command'),'ORIGINAL_COMMAND_CONTRACT_CHANGED')
    index_raw=trusted_source(INST/INDEX_REL);index=json.loads(index_raw)
    index_rows=[row for row in index.get('providers',[]) if row.get('manifest')==MANIFEST_REL]
    need(len(index_rows)==1 and index_rows[0].get('sha256')==sha(trusted_source(INST/MANIFEST_REL)),'INSTALLED_PROVIDER_INDEX_DRIFT')
    changes={};source_info=[]
    for kind,row in component_rows(desired):
        relative=relpath(row['path']).as_posix()
        raw=trusted_source(OPS/relative)
        need(sha(raw)==row['sha256'],'SOURCE_MANIFEST_PIN_MISMATCH:'+relative)
        source_matches_head(relative,raw)
        current=INST/relative
        previous=trusted_source(current) if current.is_file() and not current.is_symlink() else None
        if previous!=raw:
            changes[relative]=raw
            source_info.append({'path':relative,'kind':kind,'sha_before':sha(previous) if previous is not None else None,'sha_after':sha(raw)})
    changes[MANIFEST_REL]=desired_raw
    source_matches_head(MANIFEST_REL,desired_raw)
    touched={'company.code.release'}
    sibling_updates={}
    manifest_paths={row['manifest']:row for row in index['providers']}
    need(len(manifest_paths)==len(live.manifests),'REGISTRY_INDEX_PROVIDER_COUNT_MISMATCH')
    for operation,old_manifest in live.manifests.items():
        if operation=='company.code.release': continue
        matches=[path for path in manifest_paths if json.loads(trusted_source(INST/path)).get('operation_id')==operation]
        need(len(matches)==1,'SIBLING_PROVIDER_MANIFEST_NOT_UNIQUE:'+operation)
        relative=matches[0]
        sibling=json.loads(trusted_source(INST/relative))
        changed=False
        for key in ('handler','verifier','evidence','preclaim','finalizer'):
            row=sibling.get(key)
            if isinstance(row,dict) and row.get('path') in changes:
                need(False,'SHARED_NONDEPENDENCY_REQUIRES_OWN_VERSION:'+operation)
        for row in sibling.get('dependencies',[]):
            if row.get('path') in changes:
                row['sha256']=sha(changes[row['path']]);changed=True
        if changed:
            sibling_updates[relative]=canon(sibling)+b'\n'
            changes[relative]=sibling_updates[relative]
            touched.add(operation)
    for row in index['providers']:
        manifest_path=row['manifest']
        if manifest_path in changes: row['sha256']=sha(changes[manifest_path])
    index['company_code_release_provider_upgrade_commit']=subprocess.check_output(['git','-C',str(REPO),'rev-parse','HEAD'],text=True).strip()
    changes[INDEX_REL]=canon(index)+b'\n'
    # Candidate is an isolated full registry copy; active Registry remains untouched.
    need(not candidate.exists(),'PROVIDER_V12_CANDIDATE_ALREADY_EXISTS')
    shutil.copytree(INST,candidate,symlinks=True)
    try:
        for relative,raw in changes.items():
            dest=candidate/relpath(relative)
            if dest.exists() or dest.is_symlink(): need(not dest.is_symlink() and dest.is_file(),'CANDIDATE_COMPONENT_TYPE_INVALID:'+relative)
            dest.parent.mkdir(mode=0o700,parents=True,exist_ok=True)
            dest.write_bytes(raw);dest.chmod(0o600)
        staged=registry.Registry(candidate)
        need(set(staged.manifests)==set(live.manifests),'PROVIDER_SET_CHANGED')
        new=staged.resolve('company.code.release')
        need(new.get('version')==TO_VERSION,'CANDIDATE_PROVIDER_VERSION_MISMATCH')
        need(staged.independent_verifier_public_key==live.independent_verifier_public_key,'ORIGINAL313_SIGNING_KEY_CHANGED')
        need(staged.host_resource_312_public_key==live.host_resource_312_public_key,'HOST312_SIGNING_KEY_CHANGED')
        need(getattr(staged,'host_anchor_312_public_key',None)==getattr(live,'host_anchor_312_public_key',None),'HOST312_ANCHOR_KEY_CHANGED')
        probe='a'*64
        need(staged.command_sha256('company.code.release',probe)==live.command_sha256('company.code.release',probe),'ORIGINAL_COMMAND_DIGEST_CHANGED')
        for operation,old_manifest in live.manifests.items():
            new_manifest=staged.manifests[operation]
            if operation not in touched:
                need(new_manifest==old_manifest,'UNRELATED_PROVIDER_CHANGED:'+operation)
            elif operation!='company.code.release':
                expected=copy.deepcopy(old_manifest)
                for row in expected.get('dependencies',[]):
                    if row.get('path') in changes: row['sha256']=sha(changes[row['path']])
                need(expected==new_manifest,'SIBLING_PROVIDER_SEMANTIC_CHANGED:'+operation)
        return live,staged,changes,source_info,sorted(touched),index['company_code_release_provider_upgrade_commit']
    except BaseException:
        shutil.rmtree(candidate)
        raise

def run(install):
    parent=Path('/var/lib/mad4b/company-code-release')
    pst=parent.lstat()
    need(pst.st_uid==0 and stat.S_ISDIR(pst.st_mode) and not pst.st_mode&0o022,'CANDIDATE_PARENT_NOT_TRUSTED')
    with tempfile.TemporaryDirectory(prefix='provider-v12-',dir=parent) as td:
        candidate=Path(td)/'registry'
        live,staged,changes,source_info,touched,commit=build_candidate(candidate)
        result={'contract':'mad4b.company-code-release-provider-v12-upgrade.v1',
          'state':'CANDIDATE_REGISTRY_VALIDATED_NOT_INSTALLED','source_git_commit':commit,
          'from_version':FROM_VERSION,'to_version':TO_VERSION,'provider_count':len(live.manifests),
          'operations_revalidated':touched,'changed_files':source_info,
          'original313_key_unchanged':True,'host312_key_unchanged':True,
          'command_digest_unchanged':True,'job_created':False,'grant_issued':False,
          'site_mutated':False}
        if not install:return result
        need(not BACKUP.exists(),'PROVIDER_V12_BACKUP_ALREADY_EXISTS')
        BACKUP.mkdir(mode=0o700);BACKUP.chmod(0o700)
        originals={relative:(INST/relative).read_bytes() if (INST/relative).is_file() else None for relative in changes}
        for relative,raw in originals.items():
            if raw is None: continue
            out=BACKUP/relpath(relative);out.parent.mkdir(mode=0o700,parents=True,exist_ok=True)
            first_party_install.atomic_private(out,raw)
        applied=[]
        # Publish all immutable components/manifests first and the index last.
        order=[x for x in changes if x!=INDEX_REL]+[INDEX_REL]
        try:
            for relative in order:
                dest=INST/relpath(relative)
                first_party_install.atomic_private(dest,changes[relative]);applied.append(relative)
            final=registry.Registry(INST)
            need(final.resolve('company.code.release').get('version')==TO_VERSION,'INSTALLED_PROVIDER_VERSION_READBACK_FAILED')
            need(set(final.manifests)==set(live.manifests),'INSTALLED_PROVIDER_SET_CHANGED')
            need(final.independent_verifier_public_key==live.independent_verifier_public_key,'INSTALLED_ORIGINAL313_KEY_CHANGED')
            need(final.host_resource_312_public_key==live.host_resource_312_public_key,'INSTALLED_HOST312_KEY_CHANGED')
            need(final.command_sha256('company.code.release','a'*64)==live.command_sha256('company.code.release','a'*64),'INSTALLED_COMMAND_DIGEST_CHANGED')
        except BaseException:
            for relative in reversed(applied):
                previous=originals[relative]
                if previous is not None:first_party_install.atomic_private(INST/relpath(relative),previous)
                else:(INST/relpath(relative)).unlink(missing_ok=True)
            raise
        result['state']='FIRST_PARTY_PROVIDER_V12_INSTALLED'
        result['backup']=str(BACKUP)
        return result

if __name__=='__main__':
    parser=argparse.ArgumentParser();group=parser.add_mutually_exclusive_group(required=True)
    group.add_argument('--check',action='store_true');group.add_argument('--install',action='store_true')
    args=parser.parse_args()
    try:print(json.dumps(run(args.install),sort_keys=True))
    except Exception as exc:
        print(json.dumps({'state':'HOLD','reason':type(exc).__name__+':'+str(exc)[:240],'job_created':False,'grant_issued':False,'site_mutated':False}))
        raise SystemExit(2)
