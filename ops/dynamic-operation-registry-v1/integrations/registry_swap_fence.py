#!/usr/bin/env python3
"""Cooperative Registry swap fence; all writers and swappers must participate."""
import contextlib
import fcntl
import os
from pathlib import Path
import stat

@contextlib.contextmanager
def fence(lock_path,exclusive=False):
    """Hold a shared worker or exclusive swap lock across the entire action."""
    path=Path(lock_path)
    parent=path.parent
    parent_info=parent.lstat()
    if not stat.S_ISDIR(parent_info.st_mode) or parent_info.st_uid!=0 or parent_info.st_mode&0o022:
        raise RuntimeError('REGISTRY_LOCK_DIRECTORY_UNTRUSTED')
    fd=os.open(path,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_CLOEXEC,0o600)
    try:
        info=os.fstat(fd)
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o077 or info.st_nlink!=1:
            raise RuntimeError('REGISTRY_LOCK_FILE_UNTRUSTED')
        # Verify the lock pathname still names this inode. An unlink/recreate
        # would otherwise create two independent lock domains.
        fcntl.flock(fd,fcntl.LOCK_EX if exclusive else fcntl.LOCK_SH)
        named=os.stat(path,follow_symlinks=False)
        if (named.st_dev,named.st_ino)!=(info.st_dev,info.st_ino):
            raise RuntimeError('REGISTRY_LOCK_PATH_REPLACED')
        try:yield
        finally:fcntl.flock(fd,fcntl.LOCK_UN)
    finally:os.close(fd)
