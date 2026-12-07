#!/usr/bin/env python3
"""Read-only guard for whether a three-component runtime swap can be atomic."""
import importlib.util
import json
from pathlib import Path
import stat

SCRIPT=Path(__file__).with_name('qualify_runtime_component_candidate.py')
spec=importlib.util.spec_from_file_location('atomic_switch_candidate',SCRIPT)
qualifier=importlib.util.module_from_spec(spec)
spec.loader.exec_module(qualifier)

def audit(installed=qualifier.parity.INSTALLED, qualify_first=True):
    candidate=qualifier.qualify(installed=installed) if qualify_first else None
    parent=installed.parent
    meta=installed.lstat()
    if not stat.S_ISDIR(meta.st_mode) or installed.is_symlink():
        raise ValueError('ENROLLED_DIRECTORY_TYPE_UNEXPECTED')
    if meta.st_uid!=0 or meta.st_mode&0o077:
        raise ValueError('ENROLLED_DIRECTORY_NOT_PRIVATE')
    # The current deployment has a real directory at the fixed path. An
    # ordinary os.replace cannot atomically replace a nonempty directory;
    # renaming it aside first leaves a gap. Never imply otherwise.
    return {'state':'ATOMIC_SWITCH_ADMISSION_BLOCKED',
            'reason':'ENROLLED_IS_NONEMPTY_DIRECTORY_NO_ATOMIC_EXCHANGE_CONTRACT',
            'enrolled_directory':str(installed),
            'parent_directory':str(parent),
            'requires_reader_compatibility_or_verified_rename_exchange':True,
            'candidate_qualified':candidate is not None,
            'deployment_authorized':False,'live_mutated':False}

if __name__=='__main__':
    print(json.dumps(audit(),sort_keys=True))
