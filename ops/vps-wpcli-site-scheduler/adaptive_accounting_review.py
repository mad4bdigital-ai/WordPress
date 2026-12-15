"""Propose accounting-only configuration for the existing optional inventory.

The output is a review artifact, never a systemd mutation or admission grant.
No inferred task identity, commands, service starts, or runtime overrides.
"""
import json
import re
from adaptive_resource_observation import collect

DIRECTIVES = {'cpu': 'CPUAccounting', 'memory': 'MemoryAccounting', 'io': 'IOAccounting'}
COUNTERS = {'cpu': 'cpu_time_ns', 'memory': 'memory_peak_bytes', 'io': 'io_total_bytes'}


def review(observation):
    if observation.get('contract') != 'mad4b.adaptive-resource-observation.v1' or observation.get('dispatch_authorized') is not False:
        raise ValueError('observation_contract_invalid')
    rows = observation['optional_units']
    if not isinstance(rows, dict):
        raise ValueError('optional_inventory_invalid')
    result = {'contract': 'mad4b.adaptive-accounting-review.v1',
              'observed_at': observation['observed_at'], 'unit_count': len(rows),
              'configured': dict.fromkeys(DIRECTIVES, 0),
              'counters_available': dict.fromkeys(DIRECTIVES, 0),
              'candidate_dropins': {}, 'unavailable_measurements': {},
              'unreviewable_units': {}, 'dispatch_authorized': False,
              'configuration_applied': False}
    for unit, row in sorted(rows.items()):
        if not re.fullmatch(r'[A-Za-z0-9_.@:-]+\.service', unit) or unit.startswith('-'):
            raise ValueError('invalid_unit_identity')
        enabled = row.get('accounting_enabled', {})
        if (row.get('load_state') != 'loaded' or row.get('unit_type') != 'oneshot'
                or set(enabled) != set(DIRECTIVES)
                or any(type(v) is not bool for v in enabled.values())):
            result['unreviewable_units'][unit] = 'unit_or_accounting_identity_unverified'
            continue
        missing = []
        unavailable = []
        for key, field in DIRECTIVES.items():
            if enabled[key]:
                result['configured'][key] += 1
                value = row.get(COUNTERS[key])
                if type(value) is int and value >= 0:
                    result['counters_available'][key] += 1
                else:
                    unavailable.append(key)
            else:
                missing.append(field+'=yes')
        if missing:
            result['candidate_dropins'][unit] = {'filename': '99-mad4b-adaptive-accounting.conf',
                                                'content': '[Service]\n'+'\n'.join(missing)+'\n',
                                                'requires_original_unit_review': True}
        if unavailable:
            result['unavailable_measurements'][unit] = unavailable
    return result


if __name__ == '__main__':
    print(json.dumps(review(collect()), sort_keys=True))
