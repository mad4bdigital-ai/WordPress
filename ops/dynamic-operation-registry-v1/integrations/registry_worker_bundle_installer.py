#!/usr/bin/env python3
"""Stage and atomically exchange the fenced helper directory, with rollback.

Never touches the active original worker or enrolled Registry directory.
"""
import importlib.util
import os
from pathlib import Path
import shutil
import stat
import tempfile

BASE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('registry_worker_bundle_preflight',BASE/'registry_worker_bundle_preflight.py')
check=importlib.util.module_from_spec(spec);spec.loader.exec_module(check)
FILES=(*check.HELPERS,*check.DEPENDENCIES)

class InstallDenied(RuntimeError):pass

def _trusted_directory(path):
    if path.is_symlink() or not path.is_dir():raise InstallDenied('BUNDLE_PARENT_NOT_DIRECTORY')
    info=path.stat()
    if info.st_uid!=0 or info.st_mode&0o022:raise InstallDenied('BUNDLE_PARENT_NOT_TRUSTED')

def install(source,destination):
    """Root-only, same-parent atomic rename; existing installation retained for rollback."""
    if os.geteuid()!=0:raise InstallDenied('BUNDLE_INSTALL_ROOT_ONLY')
    source=Path(source);destination=Path(destination)
    check.preflight(source)
    parent=destination.parent
    _trusted_directory(parent)
    if destination.is_symlink():raise InstallDenied('BUNDLE_TARGET_SYMLINK')
    if destination.exists() and not destination.is_dir():raise InstallDenied('BUNDLE_TARGET_NOT_DIRECTORY')
    if destination.exists():
        _trusted_directory(destination)
        if not check.installed_readiness(destination,source)['ready']:
            raise InstallDenied('BUNDLE_EXISTING_INSTALL_UNKNOWN')
        return {'state':'ALREADY_INSTALLED','ready':True}
    stage=Path(tempfile.mkdtemp(prefix='.registry-helpers-stage-',dir=parent))
    installed_inode=None
    try:
        os.chmod(stage,0o700)
        for name in FILES:
            source_file=source/name
            fd=os.open(stage/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
            with os.fdopen(fd,'wb') as out:
                out.write(source_file.read_bytes());out.flush();os.fsync(out.fileno())
        if not check.installed_readiness(stage,source)['ready']:
            raise InstallDenied('BUNDLE_STAGE_INTEGRITY_FAILED')
        stage_inode=stage.stat().st_ino
        # Refuse a concurrent publisher creating the destination after precheck.
        if destination.exists() or destination.is_symlink():
            raise InstallDenied('BUNDLE_TARGET_APPEARED_DURING_STAGE')
        os.rename(stage,destination)
        stage=None
        installed_inode=stage_inode
        if not check.installed_readiness(destination,source)['ready']:
            if destination.is_dir() and not destination.is_symlink() and destination.stat().st_ino==installed_inode:
                rollback=Path(tempfile.mkdtemp(prefix='.registry-helpers-rollback-',dir=parent))
                rollback.rmdir()
                os.rename(destination,rollback)
                shutil.rmtree(rollback)
            raise InstallDenied('BUNDLE_POST_INSTALL_MISMATCH')
        return {'state':'INSTALLED','ready':True,'helper_files':len(FILES)}
    finally:
        if stage is not None and stage.exists():shutil.rmtree(stage)
