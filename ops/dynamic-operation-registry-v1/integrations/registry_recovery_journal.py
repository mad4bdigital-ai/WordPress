#!/usr/bin/env python3
"""Durable, fail-closed journal for an interrupted Registry generation exchange."""
import json, os, stat, tempfile
from pathlib import Path

CONTRACT='mad4b.registry.exchange-recovery.v1'

def _identity(path):
    info=Path(path).lstat()
    if not stat.S_ISDIR(info.st_mode) or info.st_uid!=0 or info.st_mode&0o077:
        raise RuntimeError('REGISTRY_RECOVERY_GENERATION_UNTRUSTED')
    return {'dev':info.st_dev,'ino':info.st_ino}

def write_journal(path,active,candidate):
    path=Path(path);parent=path.parent
    pfd=os.open(parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:
        pinfo=os.fstat(pfd)
        if pinfo.st_uid!=0 or pinfo.st_mode&0o022:raise RuntimeError('REGISTRY_RECOVERY_PARENT_UNTRUSTED')
        candidate_name=Path(candidate).name
        if not candidate_name or candidate_name in ('.','..') or '/' in candidate_name:
            raise RuntimeError('REGISTRY_RECOVERY_CANDIDATE_NAME_INVALID')
        payload={'contract':CONTRACT,'state':'PREPARED','active':_identity(active),
                 'candidate':_identity(candidate),'candidate_name':candidate_name}
        data=(json.dumps(payload,sort_keys=True,separators=(',',':'))+'\n').encode()
        fd,name=tempfile.mkstemp(prefix='.registry-recovery-',dir=parent)
        try:
            os.fchmod(fd,0o600)
            with os.fdopen(fd,'wb',closefd=False) as stream:
                stream.write(data);stream.flush();os.fsync(fd)
            os.rename(name,path.name,src_dir_fd=pfd,dst_dir_fd=pfd)
            os.fsync(pfd)
        finally:
            try:os.close(fd)
            except OSError:pass
            try:os.unlink(name,dir_fd=pfd)
            except FileNotFoundError:pass
    finally:os.close(pfd)

def load_journal(path):
    path=Path(path);fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:
        info=os.fstat(fd)
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o077 or info.st_nlink!=1:
            raise RuntimeError('REGISTRY_RECOVERY_JOURNAL_UNTRUSTED')
        raw=os.read(fd,8193)
        if len(raw)>8192:raise RuntimeError('REGISTRY_RECOVERY_JOURNAL_INVALID')
        named=path.lstat();after=os.fstat(fd)
        if (info.st_dev,info.st_ino)!=(after.st_dev,after.st_ino) or (info.st_dev,info.st_ino)!=(named.st_dev,named.st_ino):
            raise RuntimeError('REGISTRY_RECOVERY_JOURNAL_CHANGED')
        payload=json.loads(raw)
        if payload.get('contract')!=CONTRACT or payload.get('state')!='PREPARED':
            raise RuntimeError('REGISTRY_RECOVERY_JOURNAL_INVALID')
        if not isinstance(payload.get('candidate_name'),str) or payload['candidate_name'] in ('','.','..') or '/' in payload['candidate_name']:
            raise RuntimeError('REGISTRY_RECOVERY_JOURNAL_INVALID')
        for key in ('active','candidate'):
            item=payload.get(key)
            if not isinstance(item,dict) or set(item)!={'dev','ino'} or not all(type(item[x]) is int and item[x]>=0 for x in item):
                raise RuntimeError('REGISTRY_RECOVERY_JOURNAL_INVALID')
        return payload
    finally:os.close(fd)

def recover_exchange(path,active,candidate=None,exchange_at=None):
    """Under the caller's exclusive fence, restore original active inode.

    If the active name already points to the pre-exchange inode, recovery is
    complete. If the two names hold the exact reversed inode pair, exchange
    them back. Any third state fails closed and retains the journal.
    """
    path=Path(path)
    if not path.exists():return {'state':'NO_RECOVERY_REQUIRED'}
    payload=load_journal(path);old=payload['active'];new=payload['candidate']
    candidate=Path(active).parent/payload['candidate_name'] if candidate is None else Path(candidate)
    if candidate.parent!=Path(active).parent or exchange_at is None:
        raise RuntimeError('REGISTRY_RECOVERY_CANDIDATE_PATH_INVALID')
    a=_identity(active);c=_identity(candidate)
    if a==old and c==new:state='ALREADY_ACTIVE'
    elif a==new and c==old:
        exchange_at(Path(active),Path(candidate))
        if _identity(active)!=old or _identity(candidate)!=new:
            raise RuntimeError('REGISTRY_RECOVERY_POSTCHECK_FAILED')
        state='ROLLED_BACK'
    else:raise RuntimeError('REGISTRY_RECOVERY_AMBIGUOUS_GENERATION')
    path.unlink();dfd=os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:os.fsync(dfd)
    finally:os.close(dfd)
    return {'state':state}


def clear_journal(path):
    path=Path(path)
    try:path.unlink()
    except FileNotFoundError:return
    fd=os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:os.fsync(fd)
    finally:os.close(fd)
