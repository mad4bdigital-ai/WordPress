#!/usr/bin/env python3
"""Build and validate an isolated first-party runtime candidate; never install."""
import importlib.util
import json
from pathlib import Path
import shutil
import tempfile

AUDIT=Path(__file__).with_name('audit_runtime_component_parity.py')
spec=importlib.util.spec_from_file_location('registry_runtime_parity',AUDIT)
parity=importlib.util.module_from_spec(spec)
spec.loader.exec_module(parity)


def qualify(source=parity.SOURCE, installed=parity.INSTALLED, repo=parity.REPO):
    result=parity.audit(source,installed,repo)
    with tempfile.TemporaryDirectory(prefix='mad4b-registry-qualification-') as temporary:
        candidate=Path(temporary)/'enrolled'
        shutil.copytree(installed,candidate,symlinks=True)
        for row in result['components']:
            name=row['component']
            dest=candidate/name
            if dest.is_symlink() or not dest.is_file():
                raise ValueError('CANDIDATE_COMPONENT_UNTRUSTED:'+name)
            shutil.copyfile(source/name,dest)
        # Load the candidate registry under its own module name, with no
        # imports from the live enrolled directory or changes to sys.path.
        spec=importlib.util.spec_from_file_location('isolated_registry_candidate',candidate/'registry.py')
        module=importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        index=module.Registry(candidate)
        original=json.loads((installed/'index.json').read_bytes())
        candidate_index=json.loads((candidate/'index.json').read_bytes())
        if candidate_index!=original:
            raise ValueError('CANDIDATE_INDEX_CHANGED')
        expected={row['manifest'] for row in original['providers']}
        if len(expected)!=len(original['providers']):
            raise ValueError('DUPLICATE_ENROLLED_PROVIDER')
        if len(index.manifests)!=len(expected):
            raise ValueError('CANDIDATE_PROVIDER_COUNT_CHANGED')
        result.update(state='ISOLATED_RUNTIME_CANDIDATE_VALIDATED',
                      candidate_provider_count=len(index.manifests),
                      index_unchanged=True,rollback_required_before_apply=True,
                      deployment_authorized=False,production_mutated=False)
        return result

if __name__=='__main__':
    print(json.dumps(qualify(),sort_keys=True))
