#!/usr/bin/env python3
"""Execute an existing original claim in a fresh Registry interpreter under shared fence."""
import importlib.util
import contextlib
import json
from pathlib import Path
import sys

BASE=Path(__file__).resolve().parent

def enforce_lock_namespace(lock_path):
    spec=importlib.util.spec_from_file_location('_registry_fence_policy',BASE/'registry_fence_policy.py')
    policy=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(policy)
    return policy.assert_enrolled_lock(lock_path)

def execute(root,lock_path,job,claim):
    if not isinstance(job,dict) or not isinstance(claim,dict):
        raise RuntimeError('REGISTRY_CLAIM_INPUT_INVALID')
    enforce_lock_namespace(lock_path)
    spec=importlib.util.spec_from_file_location('_registry_claimed_session',BASE/'registry_pinned_import.py')
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    with module.fenced_session(root,lock_path) as (session,provider):
        _,_,execute_claimed=provider
        session.verify_active()
        # The shared fence stays held through every external side effect.
        # Keep the stdout protocol strictly JSON even if a provider logs.
        # Diagnostics remain on stderr; never interpret provider output as a receipt.
        with contextlib.redirect_stdout(sys.stderr):
            result=execute_claimed(job,claim)
        session.verify_active()
        if not isinstance(result,dict):
            raise RuntimeError('REGISTRY_CLAIM_RESULT_INVALID')
        return result

if __name__=='__main__':
    if len(sys.argv)!=3:raise SystemExit('USAGE: registry_root lock_path')
    payload=json.load(sys.stdin)
    if not isinstance(payload,dict) or set(payload)!={'job','claim'}:
        raise RuntimeError('REGISTRY_CLAIM_ENVELOPE_INVALID')
    print(json.dumps(execute(Path(sys.argv[1]),Path(sys.argv[2]),payload['job'],payload['claim']),sort_keys=True))
