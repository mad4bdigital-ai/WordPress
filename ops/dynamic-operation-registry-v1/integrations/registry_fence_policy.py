#!/usr/bin/env python3
"""Single canonical lock namespace for enrolled Registry readers and publishers."""
from pathlib import Path

ENROLLED_SWAP_LOCK=Path('/var/lib/mad4b/dynamic-operation-registry/swap.lock')

def assert_enrolled_lock(lock_path):
    if Path(lock_path)!=ENROLLED_SWAP_LOCK:
        raise RuntimeError('REGISTRY_SWAP_LOCK_NAMESPACE_MISMATCH')
    return ENROLLED_SWAP_LOCK
