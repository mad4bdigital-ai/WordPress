"""Bind additive accounting/hook candidates to exact existing unit configuration.
Read-only: never install, reload, start or modify a service.
"""
import hashlib
import json
import os
import re
import stat
import subprocess
from pathlib import Path
from adaptive_resource_observation import optional_units

FIELDS = ('Id', 'LoadState', 'Type', 'User', 'DynamicUser', 'StandardOutput',
          'FragmentPath', 'DropInPaths', 'NeedDaemonReload', 'IOAccounting')
NAME = '99-mad4b-adaptive-accounting.conf'
HELPER = '/opt/mad4b/operations/adaptive-resource-observation/adaptive_completion_observation.py'


def digest(path):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
    with os.fdopen(fd, 'rb') as f:
        st = os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022:
            raise ValueError('untrusted_unit_file')
        return hashlib.file_digest(f, 'sha256').hexdigest()


def review(raw, expected, fingerprint=digest):
    candidates, deferred, seen = {}, {}, set()
    for block in raw.strip().split('\n\n'):
        if not block.strip():
            continue
        d = dict(line.split('=', 1) for line in block.splitlines() if '=' in line)
        unit = d.get('Id')
        if unit not in expected or unit in seen or not re.fullmatch(r'[A-Za-z0-9_.@:-]+\.service', unit) or unit.startswith('-'):
            raise ValueError('unit_identity_mismatch')
        seen.add(unit)
        try:
            if (d.get('LoadState') != 'loaded' or d.get('Type') != 'oneshot'
                    or d.get('User') not in ('', 'root') or d.get('DynamicUser') != 'no'
                    or d.get('StandardOutput') != 'journal' or d.get('NeedDaemonReload') != 'no'
                    or d.get('IOAccounting') not in ('yes', 'no')):
                raise ValueError('unit_configuration_not_eligible')
            files = [Path(d['FragmentPath'])] + [Path(x) for x in d['DropInPaths'].split()]
            if any(not p.is_absolute() or '..' in p.parts or p.name == NAME for p in files):
                raise ValueError('existing_candidate_or_invalid_path')
            content = '[Service]\n'
            if d['IOAccounting'] == 'no':
                content += 'IOAccounting=yes\n'
            content += 'ExecStopPost=-/usr/bin/python3 -B '+HELPER+' '+unit+'\n'
            # No reset directive, no ExecStart, no permission or resource changes.
            candidates[unit] = {'unit_files_sha256':{str(p):fingerprint(p) for p in files},
                                'filename':NAME, 'content':content,
                                'candidate_sha256':hashlib.sha256(content.encode()).hexdigest()}
        except (KeyError, OSError, ValueError) as exc:
            deferred[unit] = str(exc)
    if seen != set(expected):
        raise ValueError('unit_inventory_incomplete')
    return {'contract':'mad4b.adaptive-hook-review.v1','candidates':candidates,
            'deferred':deferred,'configuration_applied':False,'dispatch_authorized':False}


if __name__ == '__main__':
    units = optional_units()
    raw = subprocess.check_output(['systemctl','show','--property='+','.join(FIELDS),*units],text=True,timeout=15) if units else ''
    print(json.dumps(review(raw,units),sort_keys=True))
