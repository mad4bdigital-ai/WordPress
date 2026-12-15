"""Aggregate invocation-bound journal observations; never qualify costs implicitly."""
import json
import re
from adaptive_completion_observation import PREFIX

COUNTERS = ('cpu_usage_usec', 'memory_peak_bytes', 'io_total_bytes')


def profiles(records, allowed):
    allowed = set(allowed)
    by_invocation = {}
    conflicts = set()
    rejected = 0
    for row in records:
        try:
            message = row['MESSAGE']
            if not isinstance(message, str) or not message.startswith(PREFIX):
                continue
            event = json.loads(message[len(PREFIX):])
            unit, boot, invocation = (event[k] for k in ('unit', 'boot_id', 'invocation_id'))
            if (event.get('contract') != 'mad4b.adaptive-completion-observation.v1'
                    or event.get('dispatch_authorized') is not False
                    or event.get('cost_verified') is not False
                    or unit not in allowed or row.get('_SYSTEMD_UNIT') != unit
                    or row.get('_UID') != '0' or row.get('_BOOT_ID') != boot
                    or row.get('_SYSTEMD_INVOCATION_ID') != invocation
                    or any(not isinstance(v, str) or not re.fullmatch(r'[0-9a-f]{32}', v) or v == '0'*32 for v in (boot, invocation))
                    or type(event.get('observed_monotonic_ns')) is not int
                    or event['observed_monotonic_ns'] <= 0):
                raise ValueError('identity_mismatch')
            for k in COUNTERS:
                v = event[k]
                if v is not None and (type(v) is not int or v < 0):
                    raise ValueError('invalid_counter')
            key = (unit, boot, invocation)
            if key in by_invocation and by_invocation[key] != event:
                conflicts.add(key)
            else:
                by_invocation[key] = event
        except (KeyError, TypeError, ValueError, AttributeError):
            rejected += 1
    result = {}
    for unit in sorted(allowed):
        events = [v for k,v in by_invocation.items() if k[0] == unit and k not in conflicts]
        complete = [e for e in events if e.get('service_result') == 'success' and all(e[k] is not None for k in COUNTERS)]
        result[unit] = {'unique_invocations':len(events), 'complete_successful_samples':len(complete),
                        'observed_maximum_totals':{k:max((e[k] for e in complete),default=None) for k in COUNTERS},
                        'cost_verified':False, 'peak_rate_bound_verified':False}
    return {'contract':'mad4b.adaptive-cost-history.v1', 'profiles':result,
            'rejected_records':rejected, 'conflicting_invocations':len(conflicts),
            'dispatch_authorized':False}


if __name__ == '__main__':
    import sys
    from adaptive_resource_observation import optional_units
    # Caller supplies journalctl -o json output from the reviewed unit scope.
    # No unbounded system journal scan is started here.
    def rows():
        for line in sys.stdin:
            try:
                value=json.loads(line)
                if isinstance(value,dict):yield value
            except ValueError:continue
    print(json.dumps(profiles(rows(),optional_units()),sort_keys=True))
