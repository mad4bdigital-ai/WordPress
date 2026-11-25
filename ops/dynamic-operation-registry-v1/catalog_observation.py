#!/usr/bin/env python3
"""Read-only catalogue projection of the installed first-party registry."""
import json
import os
from pathlib import Path
import sys
import tempfile
import time

ROOT = Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
OUTPUT = Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/runtime/native-ability-authority/native-host-catalog.json')
CONTRACT = 'mad4b.native-host-catalog-observation.v1'

def observe(registry):
    rows = [
        {'operation_id': name, 'provider': m['provider'], 'version': m['version']}
        for name, m in sorted(registry.manifests.items())
    ]
    return {'contract': CONTRACT, 'state': 'OBSERVED_FIRST_PARTY_REGISTRY',
            'observed_at': int(time.time()), 'count': len(rows), 'operations': rows,
            'authorizing': False, 'execution_performed': False}

def publish(record):
    if os.geteuid() != 0 or OUTPUT.parent.is_symlink() or not OUTPUT.parent.is_dir():
        raise RuntimeError('Trusted observation destination unavailable')
    fd, tmp = tempfile.mkstemp(prefix='.native-host-catalog-', dir=OUTPUT.parent)
    try:
        os.fchmod(fd, 0o640)
        os.fchown(fd, 0, 33)
        with os.fdopen(fd, 'w') as stream:
            json.dump(record, stream, sort_keys=True)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(tmp, OUTPUT)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def main():
    sys.path.insert(0, str(ROOT))
    import registry
    try:
        record = observe(registry.Registry(ROOT))
    except Exception:
        record = {'contract': CONTRACT, 'state': 'SOURCE_UNAVAILABLE',
                  'observed_at': int(time.time()), 'count': 0, 'operations': [],
                  'authorizing': False, 'execution_performed': False}
    publish(record)
    print(json.dumps({'state': record['state'], 'count': record['count']}))

if __name__ == '__main__':
    main()
