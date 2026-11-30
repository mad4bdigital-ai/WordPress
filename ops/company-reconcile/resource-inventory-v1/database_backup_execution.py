"""Private native backup artifact transfer, shared by capture and restore.
This is an execution component, not a provider enrollment or authority issuer.
Callables are internal runtime adapters, never request-supplied commands.
"""
import os
import stat
from pathlib import Path
from database_historical_backup import MAX_COMPRESSED, inspect_artifact, inspect_stream, open_private, stamp

ARTIFACT='backup.sql.gz'

def private_directory(directory):
    directory=Path(directory)
    info=directory.lstat()
    if (not stat.S_ISDIR(info.st_mode) or info.st_uid!=os.geteuid()
        or info.st_mode&0o077):
        raise ValueError('PRIVATE_BACKUP_DIRECTORY_REQUIRED')
    return directory

def capture(directory, write):
    """Execute a capture adapter into an exclusive private file."""
    path=private_directory(directory)/ARTIFACT
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
    with os.fdopen(fd,'wb') as stream:
        source=write(stream)
        stream.flush()
        os.fsync(stream.fileno())
    return source,inspect_artifact(path)

def restore(directory, expected, read):
    """Execute restore using the same descriptor validated before import."""
    path=private_directory(directory)/ARTIFACT
    with open_private(path,MAX_COMPRESSED) as stream:
        before=stamp(os.fstat(stream.fileno()))
        if inspect_stream(stream)!=expected:
            raise ValueError('CAPTURE_ARTIFACT_CHANGED_BEFORE_RESTORE')
        result=read(stream)
        if (stamp(os.fstat(stream.fileno()))!=before
            or stamp(path.lstat())!=before or inspect_stream(stream)!=expected):
            raise ValueError('CAPTURE_ARTIFACT_CHANGED_DURING_RESTORE')
        return result
