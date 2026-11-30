"""Atomic full-directory exchange. Internal worker primitive; no public CLI.
A trusted caller must provide live original admission and health readback.
The private staging parent must be on the same filesystem as the plugin.
"""
from __future__ import annotations
import ctypes,hashlib,json,os,stat,zipfile,fcntl
from pathlib import Path,PurePosixPath
from package_admission import require,canonical_digest,package_identity,COMPONENT_CONTRACT
PLUGIN='mad4b-site-control-plane'
MAX_UNPACK=128*1024*1024
MAX_FILES=5000

def digest(path):
    with path.open('rb') as f:return hashlib.file_digest(f,'sha256').hexdigest()

def inventory(root):
    require(root.is_dir() and root.resolve()==root,'PACKAGE_DIRECTORY_INVALID')
    out={}
    for p in root.rglob('*'):
        st=p.lstat()
        require(stat.S_ISREG(st.st_mode) or stat.S_ISDIR(st.st_mode),'PACKAGE_NONREGULAR_MEMBER')
        if p.is_dir():continue
        require(st.st_size<=MAX_UNPACK and st.st_nlink==1,'PACKAGE_MEMBER_INVALID')
        out[p.relative_to(root).as_posix()]={'sha256':digest(p),'bytes':st.st_size,'mode':stat.S_IMODE(st.st_mode)}
    require(0<len(out)<=MAX_FILES and sum(x['bytes'] for x in out.values())<=MAX_UNPACK,'PACKAGE_LIMIT')
    return out

def sync_dir(path):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try:os.fsync(fd)
    finally:os.close(fd)

def archive_members(entries, plugin):
    """Pure archive layout validation for review; does not confer write authority."""
    require(isinstance(plugin,str) and bool(plugin) and '/' not in plugin and plugin not in ('.','..') and chr(92) not in plugin,'PACKAGE_PLUGIN_INVALID')
    require(0<len(entries)<=MAX_FILES and sum(x.file_size for x in entries)<=MAX_UNPACK,'PACKAGE_ZIP_LIMIT')
    seen=set()
    members=[]
    for entry in entries:
        path=PurePosixPath(entry.filename)
        require(not path.is_absolute() and path.parts[:1]==(plugin,) and len(path.parts)>1
                and '..' not in path.parts and not entry.is_dir()
                and path.as_posix()==entry.filename and chr(92) not in entry.filename
                and stat.S_IFMT(entry.external_attr>>16) in (0,stat.S_IFREG),'PACKAGE_ZIP_PATH_INVALID')
        rel=PurePosixPath(*path.parts[1:]).as_posix()
        require(rel not in seen,'PACKAGE_DUPLICATE_MEMBER')
        seen.add(rel)
        members.append((entry,rel))
    require(not any(str(parent) in seen for rel in seen for parent in PurePosixPath(rel).parents if str(parent)!='.'),'PACKAGE_MEMBER_PATH_COLLISION')
    return members


def review_archive(archive, expected_sha, plugin):
    """Read only: validate exact package and hash members, never stage or install."""
    require(digest(archive)==expected_sha,'PACKAGE_ARCHIVE_DRIFT')
    with zipfile.ZipFile(archive) as z:
        members=archive_members(z.infolist(),plugin)
        files={}
        for entry,rel in members:
            with z.open(entry) as src:
                files[rel]={'sha256':hashlib.file_digest(src,'sha256').hexdigest(),'bytes':entry.file_size}
    require(digest(archive)==expected_sha,'PACKAGE_ARCHIVE_DRIFT')
    return {'plugin':plugin,'artifact_sha256':expected_sha,'files':files,'file_count':len(files),
            'archive_layout_verified':True,'execution_authorized':False,'mutation_performed':False}


def stage_package(archive,stage,expected_sha,preimage,*,plugin=PLUGIN):
    require(digest(archive)==expected_sha,'PACKAGE_ARCHIVE_DRIFT')
    stage.mkdir(mode=0o700)
    desired={}
    with zipfile.ZipFile(archive) as z:
        for entry,rel in archive_members(z.infolist(),plugin):
            dest=stage/rel;dest.parent.mkdir(parents=True,exist_ok=True)
            mode=preimage.get(rel,{}).get('mode',0o644)
            require(type(mode) is int and mode>=0 and mode<=0o777,'PACKAGE_FILE_MODE_INVALID')
            with z.open(entry) as src, dest.open('xb') as dst:
                while chunk:=src.read(65536):dst.write(chunk)
                os.fchmod(dst.fileno(),mode);dst.flush();os.fsync(dst.fileno())
            desired[rel]={'sha256':digest(dest),'bytes':entry.file_size,'mode':mode}
        require(inventory(stage)==desired and digest(archive)==expected_sha,'PACKAGE_STAGE_DRIFT')
    for d in sorted((p for p in stage.rglob('*') if p.is_dir()),key=lambda p:len(p.parts),reverse=True):sync_dir(d)
    sync_dir(stage);sync_dir(stage.parent)
    return desired

def atomic_exchange(a,b):
    require(a.stat().st_dev==b.stat().st_dev,'PACKAGE_EXCHANGE_CROSS_DEVICE')
    libc=ctypes.CDLL(None,use_errno=True)
    exchange=getattr(libc,'renameat2',None)
    require(exchange is not None,'PACKAGE_ATOMIC_EXCHANGE_UNAVAILABLE')
    if exchange(-100,os.fsencode(a),-100,os.fsencode(b),2)!=0:
        raise OSError(ctypes.get_errno(),'PACKAGE_ATOMIC_EXCHANGE_FAILED')
    sync_dir(a.parent);sync_dir(b.parent)

def record(path,obj):
    with path.open('x') as f:
        os.fchmod(f.fileno(),0o600);json.dump(obj,f,sort_keys=True);f.flush();os.fsync(f.fileno())
    sync_dir(path.parent)

def transact(*,live,private,archive,plan,preimage,admit,health):
    """No dispatch here. The exact admitted job must call this under its broker reservation."""
    plugin,group,path=package_identity(plan)
    require(live.name==plugin and live.resolve()==live and live.is_dir()
            and private.resolve()==private and private.is_dir()
            and not private.stat().st_mode&0o077 and not private.is_relative_to(live)
            and not live.is_relative_to(private),'PACKAGE_TRANSACTION_PATH_INVALID')
    require(live.stat().st_dev==private.stat().st_dev,'PACKAGE_EXCHANGE_CROSS_DEVICE')
    require(plan['preimage_files']==len(preimage),'PACKAGE_PREIMAGE_COUNT')
    lock=os.open(private/'.package.lock',os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        require(not any(private.glob('*.intent.json')),'PACKAGE_PRIOR_INTENT_RECONCILE_REQUIRED')
        require(inventory(live)==preimage,'PACKAGE_LIVE_PREIMAGE_DRIFT')
        stage=private/'exchange'
        desired=stage_package(archive,stage,plan['artifact_sha256'],preimage,plugin=plugin)
        require(len(desired)==plan['candidate_files'],'PACKAGE_CANDIDATE_COUNT')
        # Preserve live root mode; runtime ownership/ACLs must be checked by the registered host adapter.
        stage.chmod(stat.S_IMODE(live.stat().st_mode))
        receipt=admit()
        require(receipt.get('state')=='EXACT_PACKAGE_ADMITTED' and receipt.get('plan_sha256')==plan['plan_sha256'],
                'PACKAGE_ORIGINAL_ADMISSION_REQUIRED')
        if plan.get('contract')==COMPONENT_CONTRACT:
            require(receipt.get('package_contract')==COMPONENT_CONTRACT and receipt.get('plugin')==plugin
                and receipt.get('group_id')==group and receipt.get('plugin_path')==path,
                'PACKAGE_COMPONENT_ADMISSION_MISMATCH')
        require(inventory(live)==preimage and inventory(stage)==desired,'PACKAGE_COMMIT_CAS_FAILED')
        journal={'plan_sha256':plan['plan_sha256'],'operation_id':receipt['operation_id'],
                 'preimage_digest':canonical_digest(preimage),'postimage_digest':canonical_digest(desired)}
        record(private/'install.intent.json',journal)
        atomic_exchange(live,stage)
        try:
            require(inventory(live)==desired and inventory(stage)==preimage and health() is True,
                    'PACKAGE_POSTIMAGE_OR_HEALTH_FAILED')
        except Exception:
            # Only restore the exact original directory as part of the same transaction;
            # unexpected concurrent drift remains held for independent reconciliation.
            require(inventory(live)==desired and inventory(stage)==preimage,'PACKAGE_ROLLBACK_DRIFT_HOLD')
            atomic_exchange(live,stage)
            require(inventory(live)==preimage,'PACKAGE_ROLLBACK_READBACK_FAILED')
            record(private/'rollback.receipt.json',dict(journal,state='PREIMAGE_RESTORED'))
            raise
        result=dict(journal,state='HOST_APPLIED_PENDING_INDEPENDENT_ORIGINAL_313',files_verified=len(desired),
                    original_313_certified=False)
        record(private/'apply.receipt.json',result)
        return result
    finally:os.close(lock)
