#!/usr/bin/env python3
"""Create a signed qualification receipt only after checking a staged candidate.

The signing key is injected by the caller and is never created or stored here.
This helper does not authorize deployment or perform a directory exchange.
"""
import base64
import contextlib
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import stat

BASE=Path(__file__).resolve().parent
NAMES=('index.json','registry.py','admission.py','worker_adapter.py')

def _file_identity(info):
    return (info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns,info.st_ctime_ns)

def _read_verified_component(path,expected,error,dir_fd=None):
    """Read a regular root-owned component through a pinned descriptor."""
    fd=os.open(path.name if dir_fd is not None else path,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC|os.O_NONBLOCK,dir_fd=dir_fd)
    try:
        before=os.fstat(fd)
        named=os.stat(path.name,dir_fd=dir_fd,follow_symlinks=False) if dir_fd is not None else path.lstat()
        if (not stat.S_ISREG(before.st_mode) or before.st_uid!=0 or before.st_mode&0o022
            or _file_identity(before)!=_file_identity(expected)
            or _file_identity(named)!=_file_identity(before)):
            raise RuntimeError(error)
        with os.fdopen(os.dup(fd),'rb') as stream:
            data=stream.read()
        after=os.fstat(fd)
        named=os.stat(path.name,dir_fd=dir_fd,follow_symlinks=False) if dir_fd is not None else path.lstat()
        if (_file_identity(before)!=_file_identity(after)
            or _file_identity(before)!=_file_identity(named)
            or named.st_uid!=0 or named.st_mode&0o022):
            raise RuntimeError(error)
        return data
    finally:
        os.close(fd)

@contextlib.contextmanager
def _pinned_directory(path,expected,error,parent_fd=None):
    fd=os.open(path.name if parent_fd is not None else path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=parent_fd)
    try:
        current=os.fstat(fd)
        named=os.stat(path.name,dir_fd=parent_fd,follow_symlinks=False) if parent_fd is not None else path.lstat()
        if (not stat.S_ISDIR(current.st_mode) or current.st_uid!=0
            or current.st_mode&0o077
            or (current.st_dev,current.st_ino)!=(expected.st_dev,expected.st_ino)
            or (named.st_dev,named.st_ino)!=(current.st_dev,current.st_ino)):
            raise RuntimeError(error)
        yield fd
        current=os.fstat(fd)
        named=os.stat(path.name,dir_fd=parent_fd,follow_symlinks=False) if parent_fd is not None else path.lstat()
        if (current.st_uid!=0 or current.st_mode&0o077
            or (current.st_dev,current.st_ino)!=(expected.st_dev,expected.st_ino)
            or (named.st_dev,named.st_ino)!=(current.st_dev,current.st_ino)):
            raise RuntimeError(error)
    finally:
        os.close(fd)

@contextlib.contextmanager
def _pinned_parent(path,expected,error):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:
        for phase in (0,1):
            if phase: yield fd
            current=os.fstat(fd)
            named=path.lstat()
            if (not stat.S_ISDIR(current.st_mode) or current.st_uid!=0
                or current.st_mode&0o022
                or (current.st_dev,current.st_ino)!=(expected.st_dev,expected.st_ino)
                or (named.st_dev,named.st_ino)!=(current.st_dev,current.st_ino)):
                raise RuntimeError(error)
    finally:
        os.close(fd)

def issue(candidate,enrolled,private_key,plan_store):
    candidate=Path(candidate)
    enrolled=Path(enrolled)
    if candidate.is_symlink() or not candidate.is_dir():
        raise RuntimeError('REGISTRY_QUALIFIER_CANDIDATE_UNTRUSTED')
    root_info=candidate.lstat()
    parent=candidate.parent.lstat()
    if (not stat.S_ISDIR(root_info.st_mode) or root_info.st_uid!=0 or root_info.st_mode&0o077
        or not stat.S_ISDIR(parent.st_mode) or parent.st_uid!=0 or parent.st_mode&0o022):
        raise RuntimeError('REGISTRY_QUALIFIER_CANDIDATE_UNTRUSTED')
    if enrolled.is_symlink() or not enrolled.is_dir():
        raise RuntimeError('REGISTRY_QUALIFIER_BASELINE_UNTRUSTED')
    baseline_info=enrolled.lstat()
    baseline_parent=enrolled.parent.lstat()
    if (not stat.S_ISDIR(baseline_info.st_mode) or baseline_info.st_uid!=0
        or baseline_info.st_mode&0o077 or not stat.S_ISDIR(baseline_parent.st_mode)
        or baseline_parent.st_uid!=0 or baseline_parent.st_mode&0o022):
        raise RuntimeError('REGISTRY_QUALIFIER_BASELINE_UNTRUSTED')
    for name in NAMES:
        baseline_file=(enrolled/name).lstat()
        if (not stat.S_ISREG(baseline_file.st_mode) or baseline_file.st_uid!=0
            or baseline_file.st_mode&0o022):
            raise RuntimeError('REGISTRY_QUALIFIER_BASELINE_UNTRUSTED')
    for name in NAMES:
        item=candidate/name
        info=item.lstat()
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022:
            raise RuntimeError('REGISTRY_QUALIFIER_COMPONENT_UNTRUSTED')
    spec=importlib.util.spec_from_file_location('_registry_receipt_loader',BASE/'registry_pinned_import.py')
    loader=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(loader)
    with loader.RegistrySession(candidate) as (index,digest_table,_):
        digests=digest_table(index,Path(plan_store))
        if not isinstance(digests,dict) or not all(
            isinstance(key,str) and isinstance(value,str)
            for key,value in digests.items()
        ):
            raise RuntimeError('REGISTRY_QUALIFIER_DISCOVERY_INVALID')
    with _pinned_parent(candidate.parent,parent,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED') as candidate_parent_fd, \
         _pinned_parent(enrolled.parent,baseline_parent,'REGISTRY_QUALIFIER_BASELINE_CHANGED') as baseline_parent_fd, \
         _pinned_directory(candidate,root_info,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED',candidate_parent_fd) as candidate_fd, \
         _pinned_directory(enrolled,baseline_info,'REGISTRY_QUALIFIER_BASELINE_CHANGED',baseline_parent_fd) as baseline_fd:
        # Verify the parent-to-child binding before snapshotting any components.
        for directory,expected,fd,error in (
            (candidate,root_info,candidate_parent_fd,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED'),
            (enrolled,baseline_info,baseline_parent_fd,'REGISTRY_QUALIFIER_BASELINE_CHANGED'),
        ):
            child=os.stat(directory.name,dir_fd=fd,follow_symlinks=False)
            if (not stat.S_ISDIR(child.st_mode) or child.st_uid!=0 or child.st_mode&0o077
                or (child.st_dev,child.st_ino)!=(expected.st_dev,expected.st_ino)):
                raise RuntimeError(error)
        # Pin index snapshots before comparing; a direct Path.read_bytes() here
        # could observe a different inode than the one later qualified.
        component_identities={name:os.stat(name,dir_fd=candidate_fd,follow_symlinks=False) for name in NAMES}
        baseline_identities={name:os.stat(name,dir_fd=baseline_fd,follow_symlinks=False) for name in NAMES}
        current=json.loads(_read_verified_component(enrolled/'index.json',baseline_identities['index.json'],'REGISTRY_QUALIFIER_BASELINE_CHANGED',baseline_fd))
        staged=json.loads(_read_verified_component(candidate/'index.json',component_identities['index.json'],'REGISTRY_QUALIFIER_COMPONENT_CHANGED',candidate_fd))
        if current!=staged:
            raise RuntimeError('REGISTRY_QUALIFIER_INDEX_DRIFT')
        # The qualifier must not sign a generation that changed after discovery.
        # A publisher independently rechecks the same hashes under its swap fence.
        receipt={'contract':'mad4b.registry.candidate.v2',
                 'candidate_path':str(candidate),
                 'candidate_sha256':{name:hashlib.sha256(_read_verified_component(candidate/name,component_identities[name],'REGISTRY_QUALIFIER_COMPONENT_CHANGED',candidate_fd)).hexdigest() for name in NAMES},
                 'enrolled_sha256':{name:hashlib.sha256(_read_verified_component(enrolled/name,baseline_identities[name],'REGISTRY_QUALIFIER_BASELINE_CHANGED',baseline_fd)).hexdigest() for name in NAMES}}
        # Revalidate directory identity and component bytes before signing.
        updated=candidate.lstat()
        if ((updated.st_dev,updated.st_ino)!=(root_info.st_dev,root_info.st_ino)
            or updated.st_uid!=0 or updated.st_mode&0o077):
            raise RuntimeError('REGISTRY_QUALIFIER_CANDIDATE_CHANGED')
        for name in NAMES:
            info=os.stat(name,dir_fd=candidate_fd,follow_symlinks=False)
            original=component_identities[name]
            if (not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022
                or _file_identity(info)!=_file_identity(original)):
                raise RuntimeError('REGISTRY_QUALIFIER_COMPONENT_CHANGED')
            if hashlib.sha256(_read_verified_component(candidate/name,original,'REGISTRY_QUALIFIER_COMPONENT_CHANGED',candidate_fd)).hexdigest()!=receipt['candidate_sha256'][name]:
                raise RuntimeError('REGISTRY_QUALIFIER_CANDIDATE_CHANGED')
        current_baseline=enrolled.lstat()
        if ((current_baseline.st_dev,current_baseline.st_ino)!=(baseline_info.st_dev,baseline_info.st_ino)
            or current_baseline.st_uid!=0 or current_baseline.st_mode&0o077):
            raise RuntimeError('REGISTRY_QUALIFIER_BASELINE_CHANGED')
        for name in NAMES:
            baseline_file=os.stat(name,dir_fd=baseline_fd,follow_symlinks=False)
            original=baseline_identities[name]
            if (not stat.S_ISREG(baseline_file.st_mode) or baseline_file.st_uid!=0
                or baseline_file.st_mode&0o022
                or _file_identity(baseline_file)!=_file_identity(original)):
                raise RuntimeError('REGISTRY_QUALIFIER_BASELINE_CHANGED')
            if hashlib.sha256(_read_verified_component(enrolled/name,original,'REGISTRY_QUALIFIER_BASELINE_CHANGED',baseline_fd)).hexdigest()!=receipt['enrolled_sha256'][name]:
                raise RuntimeError('REGISTRY_QUALIFIER_BASELINE_CHANGED')
        # Recheck the complete directory chain after all component reads.
        # A root or parent exchanged while snapshots were collected must not sign.
        for directory,original,error,private in (
            (candidate,root_info,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED',True),
            (enrolled,baseline_info,'REGISTRY_QUALIFIER_BASELINE_CHANGED',True),
            (candidate.parent,parent,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED',False),
            (enrolled.parent,baseline_parent,'REGISTRY_QUALIFIER_BASELINE_CHANGED',False),
        ):
            current=directory.lstat()
            if (not stat.S_ISDIR(current.st_mode) or current.st_uid!=0
                or current.st_mode&(0o077 if private else 0o022)
                or (current.st_dev,current.st_ino)!=(original.st_dev,original.st_ino)):
                raise RuntimeError(error)
        # Recheck both parent directories immediately before signing. A parent
        # that became writable or was exchanged after discovery is not trusted.
        for directory,original,error in (
            (candidate.parent,parent,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED'),
            (enrolled.parent,baseline_parent,'REGISTRY_QUALIFIER_BASELINE_CHANGED'),
        ):
            current_parent=directory.lstat()
            if (not stat.S_ISDIR(current_parent.st_mode) or current_parent.st_uid!=0
                or current_parent.st_mode&0o022
                or (current_parent.st_dev,current_parent.st_ino)!=(original.st_dev,original.st_ino)):
                raise RuntimeError(error)
        canonical=json.dumps(receipt,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
        receipt['signature_ed25519']=base64.b64encode(private_key.sign(canonical)).decode()
        # Parent identity and permissions must also survive the signing call.
        for directory,original,fd,error in (
            (candidate.parent,parent,candidate_parent_fd,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED'),
            (enrolled.parent,baseline_parent,baseline_parent_fd,'REGISTRY_QUALIFIER_BASELINE_CHANGED'),
        ):
            pinned=os.fstat(fd)
            named=directory.lstat()
            if (not stat.S_ISDIR(pinned.st_mode) or pinned.st_uid!=0 or pinned.st_mode&0o022
                or any((info.st_dev,info.st_ino)!=(original.st_dev,original.st_ino)
                       for info in (pinned,named))
                or named.st_uid!=0 or named.st_mode&0o022):
                raise RuntimeError(error)
        # A signer may be slow or invoke external code. Refuse to return a
        # receipt if any qualified component or directory changed while signing.
        for directory,original,fd,parent_fd,error in (
            (candidate,root_info,candidate_fd,candidate_parent_fd,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED'),
            (enrolled,baseline_info,baseline_fd,baseline_parent_fd,'REGISTRY_QUALIFIER_BASELINE_CHANGED'),
        ):
            pinned=os.fstat(fd)
            linked=os.stat(directory.name,dir_fd=parent_fd,follow_symlinks=False)
            named=directory.lstat()
            if (not stat.S_ISDIR(pinned.st_mode) or pinned.st_uid!=0 or pinned.st_mode&0o077
                or any((info.st_dev,info.st_ino)!=(original.st_dev,original.st_ino)
                       for info in (pinned,linked,named))):
                raise RuntimeError(error)
        for directory,fd,identities,error in (
            (candidate,candidate_fd,component_identities,'REGISTRY_QUALIFIER_COMPONENT_CHANGED'),
            (enrolled,baseline_fd,baseline_identities,'REGISTRY_QUALIFIER_BASELINE_CHANGED'),
        ):
            for name in NAMES:
                info=os.stat(name,dir_fd=fd,follow_symlinks=False)
                if (not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022
                    or _file_identity(info)!=_file_identity(identities[name])):
                    raise RuntimeError(error)
        return receipt
