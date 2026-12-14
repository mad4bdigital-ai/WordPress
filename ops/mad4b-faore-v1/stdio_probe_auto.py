"""Auto-renew bounded local MCP read evidence using the existing tested canary.

No OAuth, enqueue, broker job, write authorization or content export.
"""
import json
import sys
import time
from typing import Callable

from stdio_scope import central_target
from stdio_read_probe import run_once


def run_dynamic(*, discover: Callable = central_target,
                execute: Callable | None = None,
                sleeper: Callable = time.sleep) -> dict:
    # Production uses the original enrolled scope resolver and independently
    # verified actor. Custom executors retain their existing test interface.
    native = execute is None
    if native:
        sys.path.insert(0, '/opt/mad4b-company-transport')
        from wpcli_dynamic_actor import enrolled_target, resolve_actor
        execute = run_once
    for attempt in range(2):
        # Discovery already owns its bounded busy retries.
        target = enrolled_target(discover=discover) if native else discover('staging')
        def exact_target(uuid, origin, environment):
            if (uuid == target['site_uuid'] and
                origin == target['canonical_origin'] and
                environment == target['environment']):
                return target['container']
            return _reject_scope()
        try:
            kwargs = {'target': exact_target}
            if native:
                # Actor readback checks the same live profile again, without
                # another Docker/WordPress discovery bootstrap.
                kwargs['actor_resolver'] = lambda: resolve_actor(
                    target_resolver=lambda: target)
            result = execute(
                target['site_uuid'], target['canonical_origin'],
                target['environment'], **kwargs)
            return dict(result, original_313_verified=False)
        except RuntimeError as exc:
            if attempt or str(exc) != "MCP_STDIO_READ_SLOT_BUSY":
                raise
            sleeper(3)
    raise RuntimeError("MCP_READ_RETRY_EXHAUSTED")


def _reject_scope():
    raise RuntimeError('CENTRAL_SCOPE_CHANGED')


# Keep capacity exhaustion separate from an actual probe failure.
# The deployed service already accepts exit 75 as a deferred slot outcome;
# the scheduler must still treat it as incomplete, never as a fresh proof.
BUSY_REASONS = frozenset({
    "CENTRAL_WORDPRESS_BUSY", "MCP_STDIO_READ_SLOT_BUSY", "WPCLI_DYNAMIC_ACTOR_BUSY",
})


def main(execute=None):
    execute = run_dynamic if execute is None else execute
    try:
        print(json.dumps(execute(), sort_keys=True))
        return 0
    except Exception as exc:
        reason = str(exc)
        busy = isinstance(exc, RuntimeError) and reason in BUSY_REASONS
        print(json.dumps({
            'state': 'READ_PROBE_DEFERRED' if busy else 'READ_PROBE_UNAVAILABLE',
            'reason': reason[:110],
            'authorization_granted': False,
            'mutation_performed': False,
            'original_313_verified': False,
        }, sort_keys=True))
        return 75 if busy else 2


if __name__ == '__main__':
    sys.exit(main())
