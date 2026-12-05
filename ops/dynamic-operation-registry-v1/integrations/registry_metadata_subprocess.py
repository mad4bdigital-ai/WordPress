#!/usr/bin/env python3
"""Read exact Registry metadata in a fresh interpreter under the shared swap fence."""
import contextlib
import importlib.util
import json
from pathlib import Path
import sys

BASE=Path(__file__).resolve().parent

def inspect(root,lock_path,operation):
    if operation!='company.code.release':
        raise RuntimeError('REGISTRY_METADATA_OPERATION_NOT_ALLOWED')
    spec=importlib.util.spec_from_file_location('_registry_metadata_policy',BASE/'registry_fence_policy.py')
    policy=importlib.util.module_from_spec(spec);spec.loader.exec_module(policy)
    policy.assert_enrolled_lock(lock_path)
    spec=importlib.util.spec_from_file_location('_registry_metadata_session',BASE/'registry_pinned_import.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    with module.fenced_session(root,lock_path) as (session,provider):
        index,_,_=provider
        with contextlib.redirect_stdout(sys.stderr):
            metadata=session.run_checked(index.resolve,operation)
            verifier=index.independent_verifier_public_key
        if not isinstance(metadata,dict) or not isinstance(verifier,bytes) or len(verifier)!=32:
            raise RuntimeError('REGISTRY_METADATA_RESPONSE_INVALID')
        result={'version':metadata.get('version'),
                'evidence_schema':metadata.get('evidence_schema'),
                'dependencies_count':len(metadata.get('dependencies',[])) if isinstance(metadata.get('dependencies'),list) else -1,
                'verifier_public_key_hex':verifier.hex()}
        session.verify_active()
        return result

if __name__=='__main__':
    if len(sys.argv)!=4:raise SystemExit('USAGE: root lock_path operation')
    print(json.dumps(inspect(Path(sys.argv[1]),Path(sys.argv[2]),sys.argv[3]),sort_keys=True))
