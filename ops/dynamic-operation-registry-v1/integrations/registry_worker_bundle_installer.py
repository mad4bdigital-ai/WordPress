#!/usr/bin/env python3
"""Stage and atomically exchange the fenced helper directory, with rollback.

Never touches the active original worker or enrolled Registry directory.
"""
import importlib.util
import ast
import ctypes
import errno
import hashlib
import json
import fcntl
import contextlib
import os
from pathlib import Path
import shutil
import stat
import tempfile

BASE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('registry_worker_bundle_preflight',BASE/'registry_worker_bundle_preflight.py')
check=importlib.util.module_from_spec(spec);spec.loader.exec_module(check)
FILES=(*check.HELPERS,*check.DEPENDENCIES)
WORKER_ROOT=Path('/opt/mad4b-company-transport/native-313-independent')
TRUST_KEY=Path('/etc/mad4b/registry-qualification-ed25519.pub')

class InstallDenied(RuntimeError):pass

def _publish_no_replace(stage,destination):
    """Linux renameat2 RENAME_NOREPLACE; never fall back to replacing rename."""
    libc=ctypes.CDLL(None,use_errno=True)
    rename=getattr(libc,'renameat2',None)
    if rename is None:raise InstallDenied('BUNDLE_ATOMIC_NOREPLACE_UNAVAILABLE')
    rename.argtypes=(ctypes.c_int,ctypes.c_char_p,ctypes.c_int,ctypes.c_char_p,ctypes.c_uint)
    rename.restype=ctypes.c_int
    result=rename(-100,os.fsencode(stage),-100,os.fsencode(destination),1)
    if result!=0:
        code=ctypes.get_errno()
        if code in (errno.EEXIST,errno.ENOTEMPTY):
            raise InstallDenied('BUNDLE_TARGET_APPEARED_DURING_STAGE')
        raise InstallDenied('BUNDLE_ATOMIC_NOREPLACE_FAILED:'+str(code))


def _sync_directory(path):
    """Persist directory entries after publication; never silently ignore errors."""
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:os.fsync(fd)
    finally:os.close(fd)

def _trusted_directory(path):
    if path.is_symlink() or not path.is_dir():raise InstallDenied('BUNDLE_PARENT_NOT_DIRECTORY')
    info=path.stat()
    if info.st_uid!=0 or info.st_mode&0o022:raise InstallDenied('BUNDLE_PARENT_NOT_TRUSTED')

def _matches_snapshot(directory,expected):
    """Pin directory and file inodes for the complete trusted bundle snapshot."""
    try:
        directory=Path(directory)
        root_fd=os.open(directory,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        try:
            root=os.fstat(root_fd)
            named=directory.lstat()
            if (root.st_uid!=0 or root.st_mode&0o022
                or (root.st_dev,root.st_ino)!=(named.st_dev,named.st_ino)
                or set(os.listdir(root_fd))!=set(FILES)):
                return False
            for name in FILES:
                fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=root_fd)
                try:
                    info=os.fstat(fd)
                    named=os.stat(name,dir_fd=root_fd,follow_symlinks=False)
                    if (info.st_uid!=0 or info.st_mode&0o022 or not stat.S_ISREG(info.st_mode)
                        or info.st_nlink!=1 or (info.st_dev,info.st_ino)!=(named.st_dev,named.st_ino)):
                        return False
                    with os.fdopen(os.dup(fd),'rb') as stream:
                        if hashlib.file_digest(stream,'sha256').hexdigest()!=expected[name]:return False
                finally:
                    os.close(fd)
            named=directory.lstat()
            return (root.st_dev,root.st_ino)==(named.st_dev,named.st_ino) and set(os.listdir(root_fd))==set(FILES)
        finally:
            os.close(root_fd)
    except OSError:
        return False

@contextlib.contextmanager
def _installation_fence(parent):
    """Pin lock and parent inode to avoid namespace replacement after locking."""
    parent_fd=os.open(parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:
        parent_info=os.fstat(parent_fd)
        if parent_info.st_uid!=0 or parent_info.st_mode&0o022:
            raise InstallDenied('BUNDLE_INSTALL_PARENT_UNTRUSTED')
        lock_name='.registry-helpers-install.lock'
        fd=os.open(lock_name,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_CLOEXEC,
                   0o600,dir_fd=parent_fd)
        try:
            info=os.fstat(fd)
            if (info.st_uid!=0 or info.st_mode&0o077 or not stat.S_ISREG(info.st_mode)
                or info.st_nlink!=1):
                raise InstallDenied('BUNDLE_INSTALL_LOCK_UNTRUSTED')
            fcntl.flock(fd,fcntl.LOCK_EX)
            try:
                named_parent=os.stat(parent,follow_symlinks=False)
                named=os.stat(lock_name,dir_fd=parent_fd,follow_symlinks=False)
                if ((named_parent.st_dev,named_parent.st_ino)!=(parent_info.st_dev,parent_info.st_ino)
                    or (named.st_dev,named.st_ino)!=(info.st_dev,info.st_ino)):
                    raise InstallDenied('BUNDLE_INSTALL_LOCK_NAMESPACE_CHANGED')
                yield
            finally:
                fcntl.flock(fd,fcntl.LOCK_UN)
        finally:
            os.close(fd)
    finally:
        os.close(parent_fd)

def _trust_key_ready(path):
    """Pin key directory and raw 32-byte key; reject namespace changes."""
    path=Path(path)
    try:
        parent_fd=os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        try:
            parent=os.fstat(parent_fd)
            named_parent=path.parent.lstat()
            if (parent.st_uid!=0 or parent.st_mode&0o022
                or (parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino)):
                return False
            fd=os.open(path.name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=parent_fd)
            try:
                info=os.fstat(fd)
                if (not stat.S_ISREG(info.st_mode) or info.st_uid!=0
                    or info.st_mode&0o022 or info.st_nlink!=1):
                    return False
                data=os.read(fd,33)
                named=os.stat(path.name,dir_fd=parent_fd,follow_symlinks=False)
                if (named.st_dev,named.st_ino)!=(info.st_dev,info.st_ino):return False
                named_parent=path.parent.lstat()
                if (parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino):
                    return False
                return len(data)==32
            finally:
                os.close(fd)
        finally:
            os.close(parent_fd)
    except (OSError,ValueError):
        return False

def _pinned_worker_snapshot(path):
    """Read a worker through pinned directory/file descriptors, not a raced path."""
    path=Path(path)
    directory_fd=os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:
        parent=os.fstat(directory_fd)
        named_parent=path.parent.lstat()
        if (not stat.S_ISDIR(parent.st_mode) or parent.st_uid!=0 or parent.st_mode&0o022
            or (parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino)):
            raise InstallDenied('BUNDLE_WORKER_CAPABILITY_PARENT_UNTRUSTED')
        fd=os.open(path.name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=directory_fd)
        try:
            info=os.fstat(fd)
            named=os.stat(path.name,dir_fd=directory_fd,follow_symlinks=False)
            if (not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022
                or info.st_nlink!=1 or (info.st_dev,info.st_ino)!=(named.st_dev,named.st_ino)):
                raise InstallDenied('BUNDLE_WORKER_CAPABILITY_FILE_UNTRUSTED')
            with os.fdopen(os.dup(fd),'rb') as stream:
                data=stream.read()
            named=os.stat(path.name,dir_fd=directory_fd,follow_symlinks=False)
            after=os.fstat(fd)
            if ((info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns,info.st_ctime_ns)
                !=(after.st_dev,after.st_ino,after.st_size,after.st_mtime_ns,after.st_ctime_ns)
                or (info.st_dev,info.st_ino)!=(named.st_dev,named.st_ino)
                or named.st_mode&0o022 or named.st_uid!=0):
                raise InstallDenied('BUNDLE_WORKER_CAPABILITY_FILE_CHANGED')
        finally:
            os.close(fd)
        named_parent=path.parent.lstat()
        if (parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino):
            raise InstallDenied('BUNDLE_WORKER_CAPABILITY_PARENT_CHANGED')
    finally:
        os.close(directory_fd)
    return data

def _worker_gaps_from_snapshots(active_bytes,candidate_bytes):
    """Calculate all structural gaps from exactly one pair of pinned byte snapshots."""
    old=ast.parse(active_bytes);new=ast.parse(candidate_bytes)
    def names(tree,classes=False):
        kinds=(ast.FunctionDef,ast.AsyncFunctionDef,ast.ClassDef) if classes else (ast.FunctionDef,ast.AsyncFunctionDef)
        return {n.name for n in tree.body if isinstance(n,kinds)}
    def edges(tree):
        return {n.name:{c.func.id for c in ast.walk(n)
                if isinstance(c,ast.Call) and isinstance(c.func,ast.Name)}
                for n in tree.body if isinstance(n,(ast.FunctionDef,ast.AsyncFunctionDef))
                and n.name in ('main','claim_authorized_job')}
    original=edges(old);proposed=edges(new)
    dispatch={name:sorted(calls-proposed.get(name,set())) for name,calls in original.items()
              if calls-proposed.get(name,set())}
    return (sorted(names(old)-names(new)),
            sorted(names(old,True)-names(new,True)),dispatch)

def _pinned_worker_functions(path,include_classes=False):
    tree=ast.parse(_pinned_worker_snapshot(path))
    kinds=(ast.FunctionDef,ast.AsyncFunctionDef,ast.ClassDef) if include_classes else (ast.FunctionDef,ast.AsyncFunctionDef)
    return {n.name for n in tree.body if isinstance(n,kinds)}

def worker_entrypoint_gap(active,candidate):
    return _worker_gaps_from_snapshots(_pinned_worker_snapshot(active),_pinned_worker_snapshot(candidate))[1]

def worker_dispatch_gap(active,candidate):
    return _worker_gaps_from_snapshots(_pinned_worker_snapshot(active),_pinned_worker_snapshot(candidate))[2]

def worker_capability_gap(active,candidate):
    return _worker_gaps_from_snapshots(_pinned_worker_snapshot(active),_pinned_worker_snapshot(candidate))[0]

def qualify_worker_install(source=BASE,worker_root=WORKER_ROOT,trust_key=TRUST_KEY):
    """Read-only original-worker path qualification; never installs or starts worker."""
    source=Path(source);root=Path(worker_root)
    inventory=check.preflight(source)
    # Pin the source directory as well as the worker file after preflight.
    try:
        directory_fd=os.open(source,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        try:
            directory=os.fstat(directory_fd)
            named=source.lstat()
            if (directory.st_dev,directory.st_ino)!=(named.st_dev,named.st_ino):
                raise InstallDenied('BUNDLE_WORKER_SOURCE_DIRECTORY_CHANGED')
            fd=os.open(check.WORKER,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=directory_fd)
            try:
                info=os.fstat(fd)
                named=os.stat(check.WORKER,dir_fd=directory_fd,follow_symlinks=False)
                if (not stat.S_ISREG(info.st_mode) or info.st_nlink!=1
                    or (info.st_dev,info.st_ino)!=(named.st_dev,named.st_ino)):
                    raise InstallDenied('BUNDLE_WORKER_CHANGED_AFTER_PREFLIGHT')
                with os.fdopen(os.dup(fd),'rb') as stream:
                    data=stream.read()
            finally:
                os.close(fd)
            named=source.lstat()
            if (directory.st_dev,directory.st_ino)!=(named.st_dev,named.st_ino):
                raise InstallDenied('BUNDLE_WORKER_SOURCE_DIRECTORY_CHANGED')
        finally:
            os.close(directory_fd)
    except OSError as exc:
        raise InstallDenied('BUNDLE_WORKER_CHANGED_AFTER_PREFLIGHT') from exc
    if hashlib.sha256(data).hexdigest()!=inventory['files'][check.WORKER]:
        raise InstallDenied('BUNDLE_WORKER_CHANGED_AFTER_PREFLIGHT')
    worker=data.decode('utf-8')
    target=root/'dynamic-operation-registry-v1'/'integrations'
    expected=str(target)
    for name in check.HELPERS:
        if name not in worker:
            raise InstallDenied('BUNDLE_WORKER_HELPER_UNREFERENCED:'+name)
    if "ROOT=Path('/opt/mad4b-company-transport/native-313-independent')" not in worker:
        raise InstallDenied('BUNDLE_WORKER_ROOT_UNRECOGNIZED')
    if target.parent.is_symlink() or not target.parent.is_dir():
        raise InstallDenied('BUNDLE_WORKER_INSTALL_PARENT_MISSING')
    readiness=check.installed_readiness(target,source)
    active=root/'claimed-job-worker.py'
    try:
        # Candidate bytes were already pinned and digest-checked above.
        # Read the active worker once; never mix separate filesystem snapshots.
        active_bytes=_pinned_worker_snapshot(active)
        missing,missing_entrypoints,missing_dispatch=_worker_gaps_from_snapshots(active_bytes,data)
    except (OSError,SyntaxError,ValueError) as exc:
        raise InstallDenied('BUNDLE_WORKER_CAPABILITY_INVENTORY_UNAVAILABLE') from exc
    # Structural parity is necessary, not proof of behavioral parity.
    trusted=_trust_key_ready(trust_key)
    return {'contract':'mad4b.registry.original-worker-install-qualification.v1',
            'target':expected,'source_qualified':inventory['ready_for_candidate_qualification'],
            'installed_ready':readiness['ready'],'installed_files':readiness['files'],
            'trust_key_ready':trusted,'worker_capabilities_preserved':not missing,
            'missing_worker_functions':missing,
            'missing_worker_entrypoints':missing_entrypoints,
            'missing_worker_dispatch_calls':missing_dispatch,
            'activation_ready':readiness['ready'] and trusted and not missing and not missing_entrypoints and not missing_dispatch,
            'read_only':True}

def recover_uncertain_publication(source,destination):
    """Reconcile a previously published bundle; never replace or delete files."""
    if os.geteuid()!=0:raise InstallDenied('BUNDLE_RECOVERY_ROOT_ONLY')
    source=Path(source);destination=Path(destination)
    expected=check.preflight(source)['files']
    parent=destination.parent
    _trusted_directory(parent)
    with _installation_fence(parent):
        if destination.is_symlink() or not destination.is_dir():
            raise InstallDenied('BUNDLE_RECOVERY_TARGET_MISSING_OR_LINKED')
        _trusted_directory(destination)
        if not _matches_snapshot(destination,expected):
            raise InstallDenied('BUNDLE_RECOVERY_CONTENT_MISMATCH')
        _sync_directory(destination)
        _sync_directory(parent)
        if not _matches_snapshot(destination,expected):
            raise InstallDenied('BUNDLE_RECOVERY_CONTENT_CHANGED')
        return {'state':'RECOVERED','ready':True,'helper_files':len(FILES)}

def install(source,destination):
    """Root-only, same-parent atomic rename; existing installation retained for rollback."""
    if os.geteuid()!=0:raise InstallDenied('BUNDLE_INSTALL_ROOT_ONLY')
    source=Path(source);destination=Path(destination)
    expected=check.preflight(source)['files']
    parent=destination.parent
    _trusted_directory(parent)
    return _install_fenced(source,destination,parent,expected)

def _install_fenced(source,destination,parent,expected):
    with _installation_fence(parent):
        return _install_locked(source,destination,parent,expected)

def _install_locked(source,destination,parent,expected):
    if destination.is_symlink():raise InstallDenied('BUNDLE_TARGET_SYMLINK')
    if destination.exists() and not destination.is_dir():raise InstallDenied('BUNDLE_TARGET_NOT_DIRECTORY')
    if destination.exists():
        _trusted_directory(destination)
        if not _matches_snapshot(destination,expected):
            raise InstallDenied('BUNDLE_EXISTING_INSTALL_UNKNOWN')
        return {'state':'ALREADY_INSTALLED','ready':True}
    stage=Path(tempfile.mkdtemp(prefix='.registry-helpers-stage-',dir=parent))
    installed_inode=None
    try:
        os.chmod(stage,0o700)
        source_dir_fd=os.open(source,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        try:
            source_dir=os.fstat(source_dir_fd)
            source_named=source.lstat()
            if (source_dir.st_dev,source_dir.st_ino)!=(source_named.st_dev,source_named.st_ino):
                raise InstallDenied('BUNDLE_SOURCE_DIRECTORY_CHANGED_DURING_STAGE')
            for name in FILES:
                try:
                    source_fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=source_dir_fd)
                    try:
                        info=os.fstat(source_fd)
                        named=os.stat(name,dir_fd=source_dir_fd,follow_symlinks=False)
                        if (not stat.S_ISREG(info.st_mode) or info.st_nlink!=1
                            or (info.st_dev,info.st_ino)!=(named.st_dev,named.st_ino)):
                            raise InstallDenied('BUNDLE_SOURCE_CHANGED_DURING_STAGE:'+name)
                        with os.fdopen(os.dup(source_fd),'rb') as stream:
                            data=stream.read()
                    finally:
                        os.close(source_fd)
                except OSError as exc:
                    raise InstallDenied('BUNDLE_SOURCE_CHANGED_DURING_STAGE:'+name) from exc
                if hashlib.sha256(data).hexdigest()!=expected[name]:
                    raise InstallDenied('BUNDLE_SOURCE_CHANGED_DURING_STAGE:'+name)
                fd=os.open(stage/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
                with os.fdopen(fd,'wb') as out:
                    out.write(data);out.flush();os.fsync(out.fileno())
            source_named=source.lstat()
            if (source_dir.st_dev,source_dir.st_ino)!=(source_named.st_dev,source_named.st_ino):
                raise InstallDenied('BUNDLE_SOURCE_DIRECTORY_CHANGED_DURING_STAGE')
        finally:
            os.close(source_dir_fd)
        if not _matches_snapshot(stage,expected):
            raise InstallDenied('BUNDLE_STAGE_INTEGRITY_FAILED')
        _sync_directory(stage)
        stage_inode=stage.stat().st_ino
        # Refuse a concurrent publisher creating the destination after precheck.
        if destination.exists() or destination.is_symlink():
            raise InstallDenied('BUNDLE_TARGET_APPEARED_DURING_STAGE')
        _publish_no_replace(stage,destination)
        stage=None
        installed_inode=stage_inode
        try:
            _sync_directory(parent)
        except OSError as exc:
            # The rename may already be visible. Do not retry publication or
            # claim a rollback: the outcome is uncertain until inspected.
            raise InstallDenied('BUNDLE_PUBLISHED_DURABILITY_UNCERTAIN') from exc
        if not _matches_snapshot(destination,expected):
            if destination.is_dir() and not destination.is_symlink() and destination.stat().st_ino==installed_inode:
                rollback=Path(tempfile.mkdtemp(prefix='.registry-helpers-rollback-',dir=parent))
                rollback.rmdir()
                # Never overwrite another rollback directory. Check the moved
                # inode, not just the path before rename: a foreign publisher
                # may have replaced the destination between those operations.
                _publish_no_replace(destination,rollback)
                _sync_directory(parent)
                if rollback.stat().st_ino!=installed_inode:
                    raise InstallDenied('BUNDLE_ROLLBACK_FOREIGN_INODE_QUARANTINED')
                shutil.rmtree(rollback)
                _sync_directory(parent)
            raise InstallDenied('BUNDLE_POST_INSTALL_MISMATCH')
        return {'state':'INSTALLED','ready':True,'helper_files':len(FILES)}
    finally:
        if stage is not None and stage.exists():shutil.rmtree(stage)
