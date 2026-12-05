#!/usr/bin/env python3
"""Explicitly gated enrolled Registry directory exchange; no implicit deployment.

Caller must have already staged and qualified a private candidate. This
module does not create plans, jobs, grants or a deployment scheduler.
"""
import importlib.util
from pathlib import Path

BASE=Path(__file__).resolve().parent
ENROLLED=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')

def _load(filename, name):
    spec=importlib.util.spec_from_file_location(name,BASE/filename)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def exchange_qualified(candidate, *, qualified=False, apply=False, enrolled=ENROLLED):
    """Exchange a qualified candidate under the same exclusive worker fence.

    This is a primitive for a separately approved publisher, not a publisher
    itself. The exchanged-out generation stays at candidate for recovery.
    """
    if not qualified or not apply:
        raise RuntimeError('REGISTRY_ENROLLED_EXCHANGE_NOT_AUTHORIZED')
    if Path(enrolled)!=ENROLLED:
        raise RuntimeError('REGISTRY_ENROLLED_ROOT_MISMATCH')
    candidate=Path(candidate)
    if candidate==ENROLLED or candidate.parent!=ENROLLED.parent or candidate.is_symlink():
        raise RuntimeError('REGISTRY_CANDIDATE_PATH_UNTRUSTED')
    if not candidate.is_dir() or not (candidate/'index.json').is_file():
        raise RuntimeError('REGISTRY_CANDIDATE_NOT_STAGED')
    policy=_load('registry_fence_policy.py','_registry_exchange_policy')
    fence=_load('registry_swap_fence.py','_registry_exchange_fence')
    exchange=_load('rehearse_registry_directory_exchange.py','_registry_exchange_primitive')
    with fence.fence(policy.ENROLLED_SWAP_LOCK,exclusive=True):
        # Reject changed path targets after acquiring the exclusive lease.
        if candidate.is_symlink() or not candidate.is_dir() or not (candidate/'index.json').is_file():
            raise RuntimeError('REGISTRY_CANDIDATE_CHANGED_UNDER_LOCK')
        exchange.exchange(ENROLLED,candidate)
    return {'state':'ENROLLED_EXCHANGE_COMPLETED','rollback_directory':str(candidate)}
