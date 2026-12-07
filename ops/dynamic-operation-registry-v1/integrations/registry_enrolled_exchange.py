#!/usr/bin/env python3
"""Explicitly gated enrolled Registry directory exchange; no implicit deployment.

Caller must have already staged and qualified a private candidate. This
module does not create plans, jobs, grants or a deployment scheduler.
"""
import importlib.util
import hashlib
import json
import os
import stat
import base64
from pathlib import Path

BASE=Path(__file__).resolve().parent
ENROLLED=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
QUALIFIER_PUBLIC_KEY=Path('/etc/mad4b/registry-qualification-ed25519.pub')

def _load(filename, name):
    spec=importlib.util.spec_from_file_location(name,BASE/filename)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def _verified_component_digest(path, error, directory_fd=None):
    """Hash one component from a pinned parent and file descriptor."""
    path=Path(path)
    owned_parent_fd=directory_fd is None
    parent_fd=(os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
               if owned_parent_fd else directory_fd)
    try:
        parent=os.fstat(parent_fd)
        named_parent=path.parent.lstat() if owned_parent_fd else parent
        if (not stat.S_ISDIR(parent.st_mode) or parent.st_uid!=0 or parent.st_mode&0o022
            or (parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino)):
            raise RuntimeError(error)
        fd=os.open(path.name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC|os.O_NONBLOCK,dir_fd=parent_fd)
        try:
            before=os.fstat(fd)
            named=os.stat(path.name,dir_fd=parent_fd,follow_symlinks=False)
            fingerprint=lambda info:(info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns,info.st_ctime_ns)
            if (not stat.S_ISREG(before.st_mode) or before.st_uid!=0 or before.st_mode&0o022
                or fingerprint(before)!=fingerprint(named)):
                raise RuntimeError(error)
            digest=hashlib.sha256()
            while True:
                chunk=os.read(fd,65536)
                if not chunk:break
                digest.update(chunk)
            after=os.fstat(fd)
            named=os.stat(path.name,dir_fd=parent_fd,follow_symlinks=False)
            after_parent=os.fstat(parent_fd)
            named_parent=path.parent.lstat() if owned_parent_fd else after_parent
            if (fingerprint(before)!=fingerprint(after) or fingerprint(before)!=fingerprint(named)
                or named.st_uid!=0 or named.st_mode&0o022
                or (parent.st_dev,parent.st_ino)!=(after_parent.st_dev,after_parent.st_ino)
                or (owned_parent_fd and (parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino))
                or after_parent.st_uid!=0 or after_parent.st_mode&0o022
                or named_parent.st_uid!=0 or named_parent.st_mode&0o022
                or not stat.S_ISDIR(named_parent.st_mode)):
                raise RuntimeError(error)
            return digest.hexdigest()
        finally:os.close(fd)
    finally:
        if owned_parent_fd:os.close(parent_fd)

def verify_candidate_receipt(candidate, receipt):
    """Bind approval to exact candidate bytes and enrolled baseline."""
    candidate=Path(candidate)
    if not isinstance(receipt,dict) or receipt.get('contract')!='mad4b.registry.candidate.v2':
        raise RuntimeError('REGISTRY_QUALIFICATION_RECEIPT_INVALID')
    # A digest table supplied by the caller is not an authorization. Only
    # receipts signed by a separately provisioned qualification authority
    # may authorize exchange. No key is generated or installed here.
    signature=receipt.get('signature_ed25519')
    if not isinstance(signature,str):
        raise RuntimeError('REGISTRY_QUALIFICATION_SIGNATURE_REQUIRED')
    try:
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
        parent_fd=os.open(QUALIFIER_PUBLIC_KEY.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        try:
            parent=os.fstat(parent_fd)
            named_parent=QUALIFIER_PUBLIC_KEY.parent.lstat()
            if (not stat.S_ISDIR(parent.st_mode) or parent.st_uid!=0
                or parent.st_mode&0o022
                or (parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino)):
                raise RuntimeError('REGISTRY_QUALIFICATION_KEY_PARENT_UNTRUSTED')
            fd=os.open(QUALIFIER_PUBLIC_KEY.name,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=parent_fd)
            try:
                info=os.fstat(fd)
                if (not stat.S_ISREG(info.st_mode) or info.st_uid!=0
                    or info.st_mode&0o022 or info.st_nlink!=1):
                    raise RuntimeError('REGISTRY_QUALIFICATION_KEY_UNTRUSTED')
                key_bytes=os.read(fd,33)
                if len(key_bytes)!=32:raise RuntimeError('REGISTRY_QUALIFICATION_KEY_INVALID')
                named=os.stat(QUALIFIER_PUBLIC_KEY.name,dir_fd=parent_fd,follow_symlinks=False)
                after=os.fstat(fd)
                fingerprint=lambda item:(item.st_dev,item.st_ino,item.st_size,item.st_mtime_ns,item.st_ctime_ns)
                if (fingerprint(info)!=fingerprint(after) or fingerprint(info)!=fingerprint(named)
                    or named.st_uid!=0 or named.st_mode&0o022):
                    raise RuntimeError('REGISTRY_QUALIFICATION_KEY_CHANGED')
                named_parent=QUALIFIER_PUBLIC_KEY.parent.lstat()
                after_parent=os.fstat(parent_fd)
                if ((parent.st_dev,parent.st_ino)!=(named_parent.st_dev,named_parent.st_ino)
                    or (parent.st_dev,parent.st_ino)!=(after_parent.st_dev,after_parent.st_ino)
                    or named_parent.st_uid!=0 or named_parent.st_mode&0o022
                    or after_parent.st_uid!=0 or after_parent.st_mode&0o022):
                    raise RuntimeError('REGISTRY_QUALIFICATION_KEY_PARENT_CHANGED')
            finally:os.close(fd)
        finally:os.close(parent_fd)
        body={key:value for key,value in receipt.items() if key!='signature_ed25519'}
        canonical=json.dumps(body,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
        Ed25519PublicKey.from_public_bytes(key_bytes).verify(
            base64.b64decode(signature,validate=True),canonical)
    except Exception as exc:
        raise RuntimeError('REGISTRY_QUALIFICATION_SIGNATURE_UNVERIFIED') from exc
    if receipt.get('candidate_path')!=str(candidate):
        raise RuntimeError('REGISTRY_QUALIFICATION_CANDIDATE_MISMATCH')
    names=('index.json','registry.py','admission.py','worker_adapter.py')
    expected=receipt.get('candidate_sha256')
    if not isinstance(expected,dict) or set(expected)!=set(names):
        raise RuntimeError('REGISTRY_QUALIFICATION_COMPONENT_SET_INVALID')
    baseline=receipt.get('enrolled_sha256')
    if not isinstance(baseline,dict) or set(baseline)!=set(names):
        raise RuntimeError('REGISTRY_QUALIFICATION_BASELINE_COMPONENT_SET_INVALID')
    # Pin both generation directories once; all component metadata and reads
    # are then relative to those descriptors, never re-resolved by pathname.
    candidate_parent_fd=os.open(candidate.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    baseline_parent_fd=os.open(ENROLLED.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    candidate_fd=baseline_fd=None
    try:
        candidate_parent=os.fstat(candidate_parent_fd)
        baseline_parent=os.fstat(baseline_parent_fd)
        if (candidate_parent.st_uid!=0 or candidate_parent.st_mode&0o022
            or baseline_parent.st_uid!=0 or baseline_parent.st_mode&0o022):
            raise RuntimeError('REGISTRY_QUALIFICATION_PARENT_UNTRUSTED')
        candidate_fd=os.open(candidate.name,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=candidate_parent_fd)
        baseline_fd=os.open(ENROLLED.name,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=baseline_parent_fd)
        candidate_info=os.fstat(candidate_fd);baseline_info=os.fstat(baseline_fd)
        for info in (candidate_info,baseline_info):
            if not stat.S_ISDIR(info.st_mode) or info.st_uid!=0 or info.st_mode&0o077:
                raise RuntimeError('REGISTRY_QUALIFICATION_DIRECTORY_UNTRUSTED')
        if ((os.stat(candidate.name,dir_fd=candidate_parent_fd,follow_symlinks=False).st_ino!=candidate_info.st_ino)
            or (os.stat(ENROLLED.name,dir_fd=baseline_parent_fd,follow_symlinks=False).st_ino!=baseline_info.st_ino)):
            raise RuntimeError('REGISTRY_QUALIFICATION_DIRECTORY_CHANGED')
        for directory_fd,component_root,error in (
            (candidate_fd,candidate,'REGISTRY_QUALIFICATION_COMPONENT_UNTRUSTED'),
            (baseline_fd,ENROLLED,'REGISTRY_QUALIFICATION_BASELINE_UNTRUSTED'),
        ):
            expected_map=expected if component_root==candidate else baseline
            for name in names:
                info=os.stat(name,dir_fd=directory_fd,follow_symlinks=False)
                if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o022:
                    raise RuntimeError(error)
                digest=_verified_component_digest(component_root/name,error,directory_fd)
                if digest!=expected_map[name]:
                    raise RuntimeError('REGISTRY_QUALIFICATION_DIGEST_MISMATCH' if component_root==candidate else 'REGISTRY_QUALIFICATION_BASELINE_CHANGED')
        for parent_fd,parent_path,parent_original,error in (
            (candidate_parent_fd,candidate.parent,candidate_parent,'REGISTRY_QUALIFICATION_PARENT_CHANGED'),
            (baseline_parent_fd,ENROLLED.parent,baseline_parent,'REGISTRY_QUALIFICATION_BASELINE_CHANGED'),
        ):
            pinned=os.fstat(parent_fd);named=parent_path.lstat()
            if ((pinned.st_dev,pinned.st_ino)!=(parent_original.st_dev,parent_original.st_ino)
                or (named.st_dev,named.st_ino)!=(parent_original.st_dev,parent_original.st_ino)
                or pinned.st_uid!=0 or pinned.st_mode&0o022
                or named.st_uid!=0 or named.st_mode&0o022):
                raise RuntimeError(error)
        for fd,original,parent_fd,name,error in (
            (candidate_fd,candidate_info,candidate_parent_fd,candidate.name,'REGISTRY_QUALIFICATION_DIRECTORY_CHANGED'),
            (baseline_fd,baseline_info,baseline_parent_fd,ENROLLED.name,'REGISTRY_QUALIFICATION_BASELINE_CHANGED'),
        ):
            pinned=os.fstat(fd);linked=os.stat(name,dir_fd=parent_fd,follow_symlinks=False)
            if ((pinned.st_dev,pinned.st_ino)!=(original.st_dev,original.st_ino)
                or (linked.st_dev,linked.st_ino)!=(original.st_dev,original.st_ino)
                or pinned.st_uid!=0 or pinned.st_mode&0o077):
                raise RuntimeError(error)
    finally:
        if candidate_fd is not None:os.close(candidate_fd)
        if baseline_fd is not None:os.close(baseline_fd)
        os.close(candidate_parent_fd);os.close(baseline_parent_fd)
    return True

def exchange_qualified(candidate, *, receipt=None, apply=False, enrolled=ENROLLED):
    """Exchange a qualified candidate under the same exclusive worker fence.

    This is a primitive for a separately approved publisher, not a publisher
    itself. The exchanged-out generation stays at candidate for recovery.
    """
    if not apply or receipt is None:
        raise RuntimeError('REGISTRY_ENROLLED_EXCHANGE_NOT_AUTHORIZED')
    if Path(enrolled)!=ENROLLED:
        raise RuntimeError('REGISTRY_ENROLLED_ROOT_MISMATCH')
    candidate=Path(candidate)
    if candidate==ENROLLED or candidate.parent!=ENROLLED.parent or candidate.is_symlink():
        raise RuntimeError('REGISTRY_CANDIDATE_PATH_UNTRUSTED')
    if not candidate.is_dir() or not (candidate/'index.json').is_file():
        raise RuntimeError('REGISTRY_CANDIDATE_NOT_STAGED')
    # The candidate must be a root-owned private generation. A writable
    # parent would permit renaming it after verification but before exchange.
    parent=candidate.parent.lstat()
    candidate_info=candidate.lstat()
    if (not stat.S_ISDIR(parent.st_mode) or parent.st_uid!=0 or parent.st_mode&0o022
        or not stat.S_ISDIR(candidate_info.st_mode) or candidate_info.st_uid!=0
        or candidate_info.st_mode&0o077):
        raise RuntimeError('REGISTRY_CANDIDATE_DIRECTORY_UNTRUSTED')
    active_info=ENROLLED.lstat()
    if (not stat.S_ISDIR(active_info.st_mode) or active_info.st_uid!=0
        or active_info.st_mode&0o077):
        raise RuntimeError('REGISTRY_ACTIVE_DIRECTORY_UNTRUSTED')
    policy=_load('registry_fence_policy.py','_registry_exchange_policy')
    fence=_load('registry_swap_fence.py','_registry_exchange_fence')
    exchange=_load('rehearse_registry_directory_exchange.py','_registry_exchange_primitive')
    journal=_load('registry_recovery_journal.py','_registry_recovery_journal')
    with fence.fence(policy.ENROLLED_SWAP_LOCK,exclusive=True):
        journal_path=ENROLLED.parent/'registry-recovery.json'
        journal.recover_exchange(journal_path,ENROLLED,candidate,exchange.exchange)
        # Reject changed path targets after acquiring the exclusive lease.
        if candidate.is_symlink() or not candidate.is_dir() or not (candidate/'index.json').is_file():
            raise RuntimeError('REGISTRY_CANDIDATE_CHANGED_UNDER_LOCK')
        parent_locked=candidate.parent.lstat()
        candidate_locked=candidate.lstat()
        if (not stat.S_ISDIR(parent_locked.st_mode) or parent_locked.st_uid!=0
            or parent_locked.st_mode&0o022 or not stat.S_ISDIR(candidate_locked.st_mode)
            or candidate_locked.st_uid!=0 or candidate_locked.st_mode&0o077
            or (candidate_locked.st_dev,candidate_locked.st_ino)!=(candidate_info.st_dev,candidate_info.st_ino)):
            raise RuntimeError('REGISTRY_CANDIDATE_CHANGED_UNDER_LOCK')
        active_locked=ENROLLED.lstat()
        parent_active=ENROLLED.parent.lstat()
        if (not stat.S_ISDIR(active_locked.st_mode) or active_locked.st_uid!=0
            or active_locked.st_mode&0o077
            or (active_locked.st_dev,active_locked.st_ino)!=(active_info.st_dev,active_info.st_ino)
            or not stat.S_ISDIR(parent_active.st_mode) or parent_active.st_uid!=0
            or parent_active.st_mode&0o022):
            raise RuntimeError('REGISTRY_ACTIVE_CHANGED_UNDER_LOCK')
        # Keep the shared parent pinned from the final identity check through
        # the atomic exchange; renameat2 operates on sibling names via dir_fd.
        parent_fd=os.open(ENROLLED.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
        try:
            parent_before=os.fstat(parent_fd)
            named_parent=ENROLLED.parent.lstat()
            if ((parent_before.st_dev,parent_before.st_ino)!=(named_parent.st_dev,named_parent.st_ino)
                or parent_before.st_uid!=0 or parent_before.st_mode&0o022):
                raise RuntimeError('REGISTRY_ACTIVE_PARENT_CHANGED_UNDER_LOCK')
            active_fd=os.open(ENROLLED.name,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=parent_fd)
            candidate_fd=os.open(candidate.name,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=parent_fd)
            try:
                active_pinned=os.fstat(active_fd);candidate_pinned=os.fstat(candidate_fd)
                verify_candidate_receipt(candidate,receipt)
                for name,fd,expected in ((ENROLLED.name,active_fd,active_info),(candidate.name,candidate_fd,candidate_info)):
                    pinned=os.fstat(fd);linked=os.stat(name,dir_fd=parent_fd,follow_symlinks=False)
                    if ((pinned.st_dev,pinned.st_ino)!=(expected.st_dev,expected.st_ino)
                        or (linked.st_dev,linked.st_ino)!=(expected.st_dev,expected.st_ino)):
                        raise RuntimeError('REGISTRY_GENERATION_CHANGED_BEFORE_EXCHANGE')
                journal.write_journal(journal_path,ENROLLED,candidate)
                exchange.exchange_at(parent_fd,ENROLLED.name,candidate.name)
                journal.clear_journal(journal_path)
            finally:
                os.close(active_fd);os.close(candidate_fd)
        finally:os.close(parent_fd)
    return {'state':'ENROLLED_EXCHANGE_COMPLETED','rollback_directory':str(candidate)}
