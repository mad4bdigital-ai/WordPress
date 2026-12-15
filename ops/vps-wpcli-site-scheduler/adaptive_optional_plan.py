"""Non-authorizing capacity planner for independent optional workloads.

All resource vectors use measured CPU cores, bytes of RAM, and IO bytes/sec.
No fixed CPU-utilization ceiling, WP-CLI count, or maximum parallel job count.
This planner does not launch work or replace existing admission.
"""
import math
import time

RESOURCES = ('cpu_cores', 'memory_bytes', 'io_bytes_per_sec')


def vector(values):
    if not isinstance(values, dict) or set(values) != set(RESOURCES):
        raise ValueError('resource_vector_incomplete')
    if any(type(v) not in (int, float) or not math.isfinite(v) or v < 0
           for v in values.values()):
        raise ValueError('invalid_resource_measurement')
    return dict(values)


def plan(snapshot, tasks, now=None):
    now = time.time() if now is None else now
    result = {'contract': 'mad4b.adaptive-optional-plan.v1',
              'dispatch_authorized': False, 'planned': [], 'deferred': {}}
    try:
        capacity = vector(snapshot['available'])
        reserve = vector(snapshot['foreground_reserve'])
        stamp, expires = snapshot['observed_at'], snapshot['valid_until']
        if any(type(v) not in (int, float) or not math.isfinite(v)
               for v in (now, stamp, expires)) or not stamp <= now < expires:
            raise ValueError('stale_telemetry')
        if snapshot.get('health_verified') is not True:
            raise ValueError('health_not_verified')
        if snapshot.get('critical_pending') is not False:
            raise ValueError('critical_priority')
        locks = snapshot['held_exclusive_keys']
        if not isinstance(locks, list) or any(not isinstance(k, str) or not k for k in locks):
            raise ValueError('lock_inventory_invalid')
        held = set(locks)
    except (KeyError, TypeError, ValueError) as exc:
        result['state'] = 'DEFER_TELEMETRY_OR_PRIORITY'
        result['reason'] = str(exc)
        return result
    remaining = {k: max(0, capacity[k]-reserve[k]) for k in RESOURCES}
    result['initial_budget'] = dict(remaining)
    seen = set()
    valid = []
    for task in tasks:
        key = task.get('id')
        if not isinstance(key, str) or not key or key in seen:
            raise ValueError('duplicate_or_invalid_task')
        seen.add(key)
        try:
            due, retry = task['due'], task['retry_after']
            if any(type(v) not in (int, float) or not math.isfinite(v) for v in (due, retry)):
                raise ValueError('invalid_schedule')
            if task.get('optional_verified') is not True:
                raise ValueError('optional_ownership_unverified')
            if task.get('pending') is not False:
                raise ValueError('pending_or_unknown')
            if now < max(due, retry):
                raise ValueError('not_due_or_retry_pending')
            keys = task['exclusive_keys']
            if not isinstance(keys, list) or any(not isinstance(k, str) or not k for k in keys):
                raise ValueError('lock_inventory_invalid')
            cost = vector(task['measured_cost'])
            if cost['cpu_cores'] <= 0 or cost['memory_bytes'] <= 0:
                raise ValueError('unmeasured_cost')
            if task.get('cost_verified') is not True:
                raise ValueError('unmeasured_cost')
            valid.append((due, key, set(keys), cost))
        except (KeyError, TypeError, ValueError) as exc:
            result['deferred'][key] = str(exc)
    for _, key, keys, cost in sorted(valid, key=lambda t: (t[0], t[1])):
        if keys & held:
            result['deferred'][key] = 'exclusive_key_busy'
        elif any(cost[k] > remaining[k] for k in RESOURCES):
            result['deferred'][key] = 'projected_capacity_insufficient'
        else:
            result['planned'].append(key)
            held.update(keys)
            remaining = {k: remaining[k]-cost[k] for k in RESOURCES}
    result['remaining_budget'] = remaining
    result['state'] = 'OBSERVATION_ONLY'
    return result
