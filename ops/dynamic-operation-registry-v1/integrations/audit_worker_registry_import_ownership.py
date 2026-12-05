#!/usr/bin/env python3
"""Read-only check for the Original 306 worker's module ownership risk."""
import hashlib
import json
from pathlib import Path

SOURCE=Path(__file__).with_name('claimed-job-worker-private-v5-hostreadiness.py')

def audit(source=SOURCE):
    code=source.read_text()
    start=code.index('def dynamic_provider_registry():')
    end=code.index('\ndef dynamic_operation_digests():',start)
    block=code[start:end]
    uses_global_import='from registry import Registry' in block and 'from worker_adapter import' in block
    pinned_fd='O_DIRECTORY' in block and '/proc/self/fd/' in block
    fail_closed=uses_global_import and not pinned_fd
    return {'state':'WORKER_MODULE_IMPORT_OWNERSHIP_NOT_YET_QUALIFIED' if fail_closed else 'REVIEW_REQUIRED',
            'worker_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),
            'uses_process_global_module_imports':uses_global_import,
            'pinned_directory_fd_present':pinned_fd,
            'mixed_version_risk_unresolved':fail_closed,
            'live_mutated':False,'deployment_authorized':False}

if __name__=='__main__':print(json.dumps(audit(),sort_keys=True))
