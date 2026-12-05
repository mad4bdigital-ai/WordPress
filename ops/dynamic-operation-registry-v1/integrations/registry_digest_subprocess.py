#!/usr/bin/env python3
"""Read-only original-worker discovery in a fresh, fenced interpreter."""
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

def discover(root,plan_store,lock_path):
    enforce_lock_namespace(lock_path)
    spec=importlib.util.spec_from_file_location('_registry_pinned_worker',BASE/'registry_pinned_import.py')
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    with module.fenced_session(root,lock_path) as (session,provider):
        index,digest_table,_=provider
        # Provider diagnostics must never corrupt the machine-readable digest JSON.
        with contextlib.redirect_stdout(sys.stderr):
            rows=session.run_checked(digest_table,index,plan_store)
        if not isinstance(rows,dict) or not all(isinstance(k,str) and isinstance(v,str) for k,v in rows.items()):
            raise RuntimeError('REGISTRY_DIGEST_TABLE_INVALID')
        return rows

if __name__=='__main__':
    if len(sys.argv)!=4:raise SystemExit('USAGE: root plan_store lock_path')
    print(json.dumps(discover(Path(sys.argv[1]),Path(sys.argv[2]),Path(sys.argv[3])),sort_keys=True))
