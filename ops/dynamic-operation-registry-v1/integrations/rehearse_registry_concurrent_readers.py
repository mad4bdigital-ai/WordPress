#!/usr/bin/env python3
"""Probe concurrent directory readers across exchange; read-only to live runtime."""
import importlib.util
import json
from pathlib import Path
import shutil
import tempfile
import threading
import time

BASE=Path(__file__).with_name('rehearse_registry_directory_exchange.py')
spec=importlib.util.spec_from_file_location('registry_concurrent_exchange_base',BASE)
base=importlib.util.module_from_spec(spec);spec.loader.exec_module(base)

def rehearse(source=base.qualifier.parity.SOURCE,
             installed=base.qualifier.parity.INSTALLED,
             repo=base.qualifier.parity.REPO):
    qualified=base.qualifier.qualify(source,installed,repo)
    with tempfile.TemporaryDirectory(prefix='mad4b-registry-readers-') as temp:
        root=Path(temp)
        active=root/'enrolled';staged=root/'candidate'
        shutil.copytree(installed,active,symlinks=True)
        shutil.copytree(installed,staged,symlinks=True)
        names=base.qualifier.parity.COMPONENTS
        before={n:(active/n).read_bytes() for n in names}
        after={n:(source/n).read_bytes() for n in names}
        for name,data in after.items():
            (staged/name).write_bytes(data)
        stop=threading.Event();started=threading.Event()
        observations=[];errors=[]
        def reader():
            started.set()
            while not stop.is_set():
                try:
                    # A reader that resolves a directory once can retain a
                    # consistent version through an exchange.
                    with __import__('os').scandir(active) as entries:
                        present={entry.name for entry in entries}
                    if not set(names).issubset(present):
                        errors.append('MISSING_COMPONENT')
                    observations.append(True)
                except OSError as exc:
                    errors.append(type(exc).__name__)
        worker=threading.Thread(target=reader)
        worker.start()
        try:
            if not started.wait(timeout=5):raise ValueError('READER_DID_NOT_START')
            for _ in range(20):
                base.exchange(active,staged)
            time.sleep(.01)
        finally:
            stop.set();worker.join(timeout=5)
        if worker.is_alive():raise ValueError('READER_DID_NOT_STOP')
        if errors:raise ValueError('CONCURRENT_READ_FAILURE:'+','.join(errors[:3]))
        if not observations:raise ValueError('NO_READER_OBSERVATIONS')
        if any((active/n).read_bytes()!=before[n] for n in names):
            raise ValueError('FINAL_ACTIVE_VERSION_MISMATCH')
        if any((staged/n).read_bytes()!=after[n] for n in names):
            raise ValueError('FINAL_STAGED_VERSION_MISMATCH')
    return {'state':'ISOLATED_CONCURRENT_DIRECTORY_READERS_PASSED',
            'exchange_count':20,'reader_observations':len(observations),
            'missing_directory_errors':len(errors),
            'candidate_plan_count':qualified['plan_discovery_count'],
            'per_request_module_version_consistency_verified':False,
            'live_mutated':False,'deployment_authorized':False}

if __name__=='__main__':print(json.dumps(rehearse(),sort_keys=True))
