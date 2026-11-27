"""Read-only lifecycle review alongside the original Host source owner.

Discovery of a missing file or format does not enroll its owner, extend an
allowlist, create a preimage, or produce an executable signed v1 plan.
"""
from pathlib import Path,PurePosixPath
import json,stat,subprocess
import native_host_source_ownership as original

CONTRACT='mad4b.native-host-source-lifecycle-review.v1'
# Exact, existing provisioning worker root: observation only, not an owner
# admission or extension of the original executable root policy.
PREFLIGHT_WORKER_ROOT=Path('/opt/mad4b-company-provisioning/bin/release-source-preflight-v1')
PREFLIGHT_SOURCE_ROOT='ops/release-source-host-v1'
PREFLIGHT_WORKER_FILES=frozenset(('SHA256SUMS','source_preflight.py','host_worker.py','policy.json','canonical_source_read.py','central_source_identity.py','incremental_source_review.py','persistent_source_review.py'))


def review_path(value):
    if not isinstance(value,str) or not value or len(value)>240:
        raise ValueError('INVALID_PATH')
    p=PurePosixPath(value)
    if (p.is_absolute() or p.as_posix()!=value or p==PurePosixPath('.') or
        '..' in p.parts or '\\' in value or '\x00' in value):
        raise ValueError('INVALID_PATH')
    return p

def observed_file(root,relative):
    original.root_owned(root,file=False)
    p=root
    for part in relative.parts[:-1]:
        p=p/part
        original.root_owned(p,file=False)
    path=root/relative
    try:
        meta=path.lstat()
    except FileNotFoundError:
        return {'state':'ABSENT','sha256':None,'mode':None}
    if not stat.S_ISREG(meta.st_mode):
        raise ValueError('NON_REGULAR_TARGET')
    original.root_owned(path,file=True)
    if meta.st_size>original.MAX_BYTES:
        raise ValueError('TARGET_TOO_LARGE')
    return {'state':'PRESENT','sha256':original.digest(path.read_bytes()),
            'mode':stat.S_IMODE(meta.st_mode)}

def git_review_blob(repo,commit,source):
    # Structural review of Git bytes, including formats not yet admitted by v1.
    if not isinstance(commit,str) or not original.COMMIT.fullmatch(commit):
        raise ValueError('INVALID_COMMIT')
    path=review_path(source)
    original.root_owned(repo,file=False)
    def run(*args):
        return subprocess.run(['git','-C',str(repo),*args],capture_output=True,check=True,timeout=22).stdout
    row=run('ls-tree',commit,'--',str(path)).decode().strip()
    if not row.startswith(('100644 blob ','100755 blob ')):
        raise ValueError('NON_REGULAR_SOURCE')
    size=int(run('cat-file','-s',commit+':'+str(path)))
    if size<1 or size>original.MAX_BYTES:raise ValueError('SOURCE_SIZE_INVALID')
    data=run('show',commit+':'+str(path))
    if len(data)!=size:raise ValueError('SOURCE_SIZE_DRIFT')
    return original.digest(data)

def review(catalog,commit,target_root,files):
    # Catalog must pass original V1 validation. No candidate catalog is
    # written, and no V1 publication plan is returned by this function.
    original.catalog_data_validate(catalog)
    root=Path(target_root)
    worker_review=root==PREFLIGHT_WORKER_ROOT
    if not worker_review and (not root.is_absolute() or root==original.HOST_OWNER_BASE or
        not root.is_relative_to(original.HOST_OWNER_BASE)):
        raise ValueError('TARGET_OUTSIDE_HOST_OWNER')
    if not isinstance(files,list) or not 1<=len(files)<=original.MAX_FILES:
        raise ValueError('FILE_COUNT_INVALID')
    claims={}
    for oid,owner in catalog['owners'].items():
        for c in owner['file_claims']:
            claims[(str(Path(owner['target_root'])/c['target']))]=(oid,c['source'])
    rows=[];seen=set()
    for item in files:
        if not isinstance(item,dict) or set(item)!={'source','target','sha256'}:
            raise ValueError('FILE_ROW_INVALID')
        src,dst=review_path(item['source']),review_path(item['target'])
        if worker_review and (str(dst) not in PREFLIGHT_WORKER_FILES or str(src)!=PREFLIGHT_SOURCE_ROOT+'/'+str(dst)):
            raise ValueError('PREFLIGHT_WORKER_REVIEW_PATH_NOT_QUALIFIED')
        if dst in seen:raise ValueError('DUPLICATE_TARGET')
        seen.add(dst)
        digest=git_review_blob(Path(catalog['git_root']),commit,str(src))
        if digest!=item['sha256']:raise ValueError('SOURCE_DIGEST_MISMATCH')
        actual=observed_file(root,dst)
        claim=claims.get(str(root/dst))
        blockers=[]
        if worker_review:blockers.append('OWNER_ROOT_NOT_ADMITTED_V1')
        if claim is None:blockers.append('OWNER_CLAIM_MISSING')
        elif claim[1]!=str(src):blockers.append('OWNER_SOURCE_MISMATCH')
        if src.suffix.lower() not in original.ALLOWED or dst.suffix.lower() not in original.ALLOWED:
            blockers.append('FORMAT_NOT_ADMITTED_V1')
        action='CREATE' if actual['state']=='ABSENT' else ('UNCHANGED' if actual['sha256']==digest else 'REPLACE')
        if action=='CREATE':blockers.append('CREATE_NOT_ADMITTED_V1')
        rows.append({'source':str(src),'target':str(dst),'source_sha256':digest,
                     'observed_before':actual,'action':action,
                     'owner_id':claim[0] if claim and claim[1]==str(src) else None,
                     'blockers':blockers,'publication_authorized':False})
    return {'contract':CONTRACT,'git_commit':commit,'target_root':str(root),
            'owner_catalog_sha256':original.digest(original.canon(catalog)),
            'files':rows,'requires_lifecycle_contract_revision':any(
                any(x in r['blockers'] for x in ('CREATE_NOT_ADMITTED_V1','FORMAT_NOT_ADMITTED_V1','OWNER_ROOT_NOT_ADMITTED_V1')) for r in rows),
            'read_only':True,'publication_authorized':False,'mutation_performed':False}
