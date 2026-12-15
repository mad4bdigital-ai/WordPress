#!/usr/bin/env python3
"""Read only the calling optional service's cgroup; emit non-authorizing evidence.

Intended for an appended, non-fatal ExecStopPost hook after unit-owner review.
No service start, state modification, configuration install or admission grant.
"""
import json
import os
import re
import time
from pathlib import Path
from adaptive_resource_observation import optional_units, number

PREFIX = 'MAD4B_ADAPTIVE_COMPLETION '


def cgroup_path(raw, unit):
    rows = [line[3:] for line in raw.splitlines() if line.startswith('0::')]
    if len(rows) != 1:
        raise ValueError('cgroup_identity_unavailable')
    path = Path(rows[0])
    if not path.is_absolute() or '..' in path.parts or path.name != unit:
        raise ValueError('cgroup_unit_mismatch')
    return path


def parse_cpu(raw):
    d = dict(line.split() for line in raw.splitlines())
    return number(d.get('usage_usec'))


def parse_io(raw):
    # An empty controller file is not a proof of zero IO. Require device rows.
    total = 0
    devices = set()
    for line in raw.splitlines():
        fields = line.split()
        if not fields:
            continue
        device = fields[0]
        if not re.fullmatch(r'[0-9]+:[0-9]+', device) or device in devices:
            return None
        devices.add(device)
        d = dict(x.split('=', 1) for x in fields[1:])
        read, write = number(d.get('rbytes')), number(d.get('wbytes'))
        if read is None or write is None:
            return None
        total += read + write
    return total if devices else None


def read_counter(path, parser):
    try:
        return parser(path.read_text().strip())
    except (OSError, ValueError, TypeError):
        return None


def capture(unit, invocation, boot, raw_group, group_root, allowed, result):
    if unit not in allowed:
        raise ValueError('not_optional_inventory_member')
    if not re.fullmatch(r'[0-9a-f]{32}', invocation) or invocation == '0'*32:
        raise ValueError('invocation_identity_unavailable')
    if not re.fullmatch(r'[0-9a-f]{32}', boot):
        raise ValueError('boot_identity_unavailable')
    group = group_root / cgroup_path(raw_group, unit).relative_to('/')
    if group.resolve() != group or not group.is_dir():
        raise ValueError('cgroup_unavailable')
    return {'contract': 'mad4b.adaptive-completion-observation.v1',
            'unit': unit, 'invocation_id': invocation, 'boot_id': boot,
            'observed_monotonic_ns': time.monotonic_ns(),
            'service_result': result,
            'cpu_usage_usec': read_counter(group/'cpu.stat', parse_cpu),
            'memory_peak_bytes': read_counter(group/'memory.peak', number),
            'io_total_bytes': read_counter(group/'io.stat', parse_io),
            'cost_verified': False, 'dispatch_authorized': False}


def main():
    import argparse
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('unit')
    args = parser.parse_args()
    if os.geteuid() != 0:
        raise ValueError('root_service_identity_required')
    event = capture(args.unit, os.environ.get('INVOCATION_ID', ''),
                    Path('/proc/sys/kernel/random/boot_id').read_text().strip().replace('-', ''),
                    Path('/proc/self/cgroup').read_text(), Path('/sys/fs/cgroup'),
                    optional_units(), os.environ.get('SERVICE_RESULT'))
    print(PREFIX+json.dumps(event, sort_keys=True), flush=True)


if __name__ == '__main__':
    main()
