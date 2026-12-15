#!/usr/bin/env python3
"""Read-only inventory of kernel and systemd resource accounting.

Observed consumption is NOT available IO capacity or a qualified cost bound.
No scheduler, timer, unit, or admission policy is changed by this collector.
"""
import json
import os
import re
import stat
import subprocess
import time
from pathlib import Path

ALLOW = Path('/etc/mad4b/cpu-budget-optional-services.txt')
FIELDS = ('Id', 'LoadState', 'Type', 'ActiveState', 'InvocationID', 'CPUAccounting', 'CPUUsageNSec',
          'MemoryAccounting', 'MemoryPeak', 'IOAccounting', 'IOReadBytes',
          'IOWriteBytes', 'ExecMainStartTimestampMonotonic',
          'ExecMainExitTimestampMonotonic')


def optional_units(path=ALLOW):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
    with os.fdopen(fd, 'r') as f:
        st = os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022:
            raise ValueError('untrusted_optional_inventory')
        units = [line.strip() for line in f if line.strip()]
    if len(set(units)) != len(units) or any(
            not re.fullmatch(r'[A-Za-z0-9_.@:-]+\.service', u) or u.startswith('-')
            for u in units):
        raise ValueError('invalid_optional_inventory')
    return sorted(units)


def number(value):
    # systemd prints UINT64_MAX or [not set] for unavailable accounting.
    return int(value) if isinstance(value, str) and re.fullmatch(r'[0-9]+', value) and int(value) < 2**64-1 else None


def unit_observations(raw, expected):
    rows = {}
    for block in raw.strip().split('\n\n'):
        if not block.strip():
            continue
        d = dict(line.split('=', 1) for line in block.splitlines() if '=' in line)
        name = d.get('Id')
        if name not in expected or name in rows:
            raise ValueError('unexpected_unit_identity')
        cpu = number(d.get('CPUUsageNSec')) if d.get('CPUAccounting') == 'yes' else None
        mem = number(d.get('MemoryPeak')) if d.get('MemoryAccounting') == 'yes' else None
        read = number(d.get('IOReadBytes')) if d.get('IOAccounting') == 'yes' else None
        write = number(d.get('IOWriteBytes')) if d.get('IOAccounting') == 'yes' else None
        start = number(d.get('ExecMainStartTimestampMonotonic'))
        end = number(d.get('ExecMainExitTimestampMonotonic'))
        invocation = d.get('InvocationID', '')
        completed = (d.get('ActiveState') in ('inactive', 'failed') and
                     re.fullmatch(r'[0-9a-f]{32}', invocation) is not None and
                     invocation != '0'*32 and start is not None and
                     end is not None and 0 < start < end)
        elapsed = (end-start)/1e6 if completed else None
        # CPU time / elapsed is an invocation average, not peak CPU demand.
        rows[name] = {'active_state': d.get('ActiveState'),
                      'load_state': d.get('LoadState'),
                      'unit_type': d.get('Type'),
                      'accounting_enabled': {k: d.get(field) == 'yes' if d.get(field) in ('yes', 'no') else None
                                             for k, field in (('cpu', 'CPUAccounting'),
                                                              ('memory', 'MemoryAccounting'),
                                                              ('io', 'IOAccounting'))},
                      'invocation_id': invocation,
                      'elapsed_seconds': elapsed,
                      'cpu_time_ns': cpu,
                      'memory_peak_bytes': mem,
                      'io_total_bytes': read+write if read is not None and write is not None else None,
                      'cpu_average_cores': cpu/1e9/elapsed if cpu is not None and elapsed else None,
                      'io_average_bytes_per_sec': (read+write)/elapsed if read is not None and write is not None and elapsed else None,
                      'cost_verified': False}
    if set(rows) != set(expected):
        raise ValueError('unit_inventory_incomplete')
    return rows


def host_observation():
    mem = dict(line.split(':', 1) for line in Path('/proc/meminfo').read_text().splitlines())
    pressure = {}
    for key in ('cpu', 'memory', 'io'):
        pressure[key] = {}
        for line in (Path('/proc/pressure')/key).read_text().splitlines():
            fields = line.split()
            pressure[key][fields[0]] = dict(x.split('=', 1) for x in fields[1:])
    return {'logical_cpu_count': os.cpu_count(),
            'observer_affinity_cpu_count': len(os.sched_getaffinity(0)),
            'mem_available_bytes': int(mem['MemAvailable'].split()[0])*1024,
            'pressure': pressure,
            'io_available_bytes_per_sec': None,
            'capacity_verified': False}


def collect():
    units = optional_units()
    raw = subprocess.check_output(['systemctl', 'show', '--property='+','.join(FIELDS),
                                   *units], text=True, timeout=15) if units else ''
    return {'contract': 'mad4b.adaptive-resource-observation.v1',
            'observed_at': time.time(), 'host': host_observation(),
            'optional_units': unit_observations(raw, units),
            'dispatch_authorized': False, 'admission_replaced': False}


if __name__ == '__main__':
    print(json.dumps(collect(), sort_keys=True))
