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
    # Pin the parent inode: a rename between lstat and open must not
    # redirect the lock into a different namespace.
    parent_fd=os.open(parent,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:
        parent_info=os.fstat(parent_fd)
        if parent_info.st_uid!=0 or parent_info.st_mode&0o022:
            raise RuntimeError('REGISTRY_LOCK_DIRECTORY_UNTRUSTED')
        fd=os.open(path.name,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_CLOEXEC,
                   0o600,dir_fd=parent_fd)
        try:
            info=os.fstat(fd)
            if not stat.S_ISREG(info.st_mode) or info.st_uid!=0 or info.st_mode&0o077 or info.st_nlink!=1:
                raise RuntimeError('REGISTRY_LOCK_FILE_UNTRUSTED')
            fcntl.flock(fd,fcntl.LOCK_EX if exclusive else fcntl.LOCK_SH)
            try:
                # Check both namespace components AFTER lock acquisition.
                named_parent=os.stat(parent,follow_symlinks=False)
                named=os.stat(path.name,dir_fd=parent_fd,follow_symlinks=False)
                if ((named_parent.st_dev,named_parent.st_ino)!=(parent_info.st_dev,parent_info.st_ino)
                    or (named.st_dev,named.st_ino)!=(info.st_dev,info.st_ino)):
                    raise RuntimeError('REGISTRY_LOCK_PATH_REPLACED')
                yield
            finally:
                fcntl.flock(fd,fcntl.LOCK_UN)
        finally:os.close(fd)
    finally:os.close(parent_fd)
