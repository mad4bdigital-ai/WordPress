#!/usr/bin/env python3
"""Rehearse an interrupted three-component upgrade and exact rollback in a temp copy."""
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
import tempfile

BASE=Path(__file__).with_name('qualify_runtime_component_candidate.py')
spec=importlib.util.spec_from_file_location('runtime_candidate_rollback_base',BASE)
qualification=importlib.util.module_from_spec(spec)
spec.loader.exec_module(qualification)

def sha(raw):
    return hashlib.sha256(raw).hexdigest()

def rehearse(source=qualification.parity.SOURCE,
             installed=qualification.parity.INSTALLED,
             repo=qualification.parity.REPO):
    result=qualification.qualify(source,installed,repo)
    components=qualification.parity.COMPONENTS
    with tempfile.TemporaryDirectory(prefix='mad4b-registry-rollback-') as temp:
        root=Path(temp)
        candidate=root/'candidate'
        backup=root/'backup'
        shutil.copytree(installed,candidate,symlinks=True)
        backup.mkdir(mode=0o700)
        original={name:(candidate/name).read_bytes() for name in components}
        for name,blob in original.items():
            (backup/name).write_bytes(blob)
        baseline=(candidate/'index.json').read_bytes()
        for fail_after in range(1,len(components)+1):
            changed=[]
            try:
                for name in components[:fail_after]:
                    (candidate/name).write_bytes((source/name).read_bytes())
                    changed.append(name)
                raise RuntimeError('SIMULATED_INTERRUPTED_UPGRADE')
            except RuntimeError as exc:
                if str(exc)!='SIMULATED_INTERRUPTED_UPGRADE':
                    raise
                for name in reversed(changed):
                    (candidate/name).write_bytes((backup/name).read_bytes())
            if any((candidate/name).read_bytes()!=original[name] for name in components):
                raise ValueError('ROLLBACK_COMPONENT_MISMATCH')
            if (candidate/'index.json').read_bytes()!=baseline:
                raise ValueError('ROLLBACK_INDEX_MISMATCH')
        if any((installed/name).read_bytes()!=original[name] for name in components):
            raise ValueError('LIVE_COMPONENT_CHANGED')
        if (installed/'index.json').read_bytes()!=baseline:
            raise ValueError('LIVE_INDEX_CHANGED')
    return {'state':'ISOLATED_ROLLBACK_REHEARSAL_PASSED',
            'failure_points_tested':len(components),
            'restored_components':len(components),
            'baseline_index_sha256':sha(baseline),
            'source_head':result['source_head'],
            'live_mutated':False,'deployment_authorized':False}

if __name__=='__main__':
    print(json.dumps(rehearse(),sort_keys=True))
