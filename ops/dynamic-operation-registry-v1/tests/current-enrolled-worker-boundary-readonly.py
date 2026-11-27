#!/usr/bin/env python3
"""Observe the installed Worker and test source admission with an empty fixture.
No live claims, reservations, signer calls, or execution.
"""
from pathlib import Path
import sys
import json
import subprocess
import tempfile
from unittest import mock

sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import catalog_observation as catalog
import registry


def check(condition, reason):
    if not condition:
        raise AssertionError(reason)


def review():
    import worker_adapter as worker
    index=registry.Registry(catalog.ROOT)
    names=sorted(index.manifests)
    check(bool(names),'EMPTY_ENROLLED_PROVIDER_INVENTORY')
    # Use a fresh interpreter for live observation: importing the source
    # adapter first would shadow the installed Worker adapter in sys.modules.
    # Keep source-boundary fixtures and live observation in distinct processes.
    observed=json.loads(subprocess.check_output(
        [sys.executable,'-B',str(Path(__file__).resolve()),'--observe-only'],
        text=True,timeout=30))
    check(observed is not None,'LIVE_WORKER_OBSERVATION_UNAVAILABLE')
    check(set(observed)<=set(names),'UNKNOWN_WORKER_PROVIDER')
    # An empty, root-owned plan fixture has no valid immutable plan. Even a
    # correctly formed reference to an enrolled operation must not admit it.
    with tempfile.TemporaryDirectory(prefix='mad4b-worker-boundary-') as tmp:
        store=Path(tmp)
        with mock.patch.object(registry,'load_provider_hook') as hook, \
             mock.patch.object(worker.admission,'fresh_original_312') as authority, \
             mock.patch.object(worker.subprocess,'run') as dispatch:
            check(worker.digest_table(index,store)=={},'EMPTY_PLAN_STORE_ROUTED')
            for name in names:
                command=index.command_sha256(name,'a'*64)
                check(worker.provider_preclaim(index,store,'b'*32,command) is False,
                      'MISSING_PLAN_PRECLAIM_ADMITTED:'+name)
                try:
                    worker.select(index,store,{'command_sha256':command},{})
                except registry.RegistryDenied as exc:
                    check(str(exc)=='DYNAMIC_OPERATION_NOT_REGISTERED',
                          'UNEXPECTED_REFUSAL:'+name)
                else:
                    raise AssertionError('MISSING_PLAN_SELECTED:'+name)
                print('PASS provider',name,'live_indexed_plans',observed.get(name,0),
                      'missing_plan_denied')
            hook.assert_not_called()
            authority.assert_not_called()
            dispatch.assert_not_called()
    print('WORKER_BOUNDARY=PASSED providers='+str(len(names)),
          'observed_indexed_plans='+str(sum(observed.values())),
          'no_claim_no_reservation_no_dispatch')


if __name__=='__main__':
    if sys.argv[1:]==['--observe-only']:
        print(json.dumps(catalog.observe_worker(registry.Registry(catalog.ROOT))))
    elif not sys.argv[1:]:
        review()
    else:
        raise SystemExit('UNKNOWN_REVIEW_MODE')
