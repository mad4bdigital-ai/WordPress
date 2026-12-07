#!/usr/bin/env python3
"""Observe loaded module origins in an existing test interpreter.

No import of the candidate modules, no execution of a test suite, no runner
attestation. A terminal sys.modules snapshot does not cover unloaded modules,
native library dependencies, data reads, subprocesses or network effects.
"""
import argparse
import hashlib
import json
from pathlib import Path
import sys
import sysconfig
import types
from runtime_source_inventory import canonical_sha256, read_stable
from runtime_test_environment import binary_digest

def file_observation(origin,root,stdlib):
    try:
        path=Path(origin)
        if not path.is_absolute():return {'state':'RELATIVE_ORIGIN_UNRESOLVED'}
        path=path.resolve(strict=True)
        if path.is_relative_to(root):
            scope='fixture'
            name=path.relative_to(root).as_posix()
        elif any(part in {'site-packages','dist-packages'} for part in path.parts):
            scope='external_distribution'
            name=path.name
        elif path.is_relative_to(stdlib):
            scope='stdlib'
            name=path.relative_to(stdlib).as_posix()
        else:
            scope='other_file'
            name=path.name
        return {'state':'FILE_OBSERVED','scope':scope,'name':name,
                'sha256':binary_digest(path)}
    except (OSError,ValueError,RuntimeError):
        return {'state':'FILE_UNOBSERVED'}

def module_snapshot(modules,root,stdlib):
    root=Path(root).resolve(strict=True)
    stdlib=Path(stdlib).resolve(strict=True)
    rows=[]
    for name,module in sorted(list(modules.items())):
        row={'module':name}
        if not isinstance(module,types.ModuleType):
            row['state']='NON_MODULE_ENTRY'
        else:
            fields=vars(module)
            origin=fields.get('__file__')
            spec=fields.get('__spec__')
            if isinstance(origin,str) and origin:
                row.update(file_observation(origin,root,stdlib))
            elif name in sys.builtin_module_names:
                row['state']='BUILTIN_CANDIDATE'
            elif isinstance(spec,object) and getattr(spec,'origin',None)=='frozen':
                row['state']='FROZEN_CANDIDATE'
            else:
                row['state']='ORIGIN_UNOBSERVED'
        rows.append(row)
    return {'contract':'mad4b.loaded-test-module-observation.v1','modules':rows,
            'snapshot_complete':False,'runner_authenticated':False,
            'result_reuse_authorized':False}

def capture(root):
    return module_snapshot(sys.modules,root,sysconfig.get_path('stdlib'))

def compare(before,after,expected_inputs):
    if any(x.get('contract')!='mad4b.loaded-test-module-observation.v1' for x in (before,after)):
        raise ValueError('MODULE_OBSERVATION_CONTRACT_MISMATCH')
    previous={r['module']:r for r in before['modules']}
    current={r['module']:r for r in after['modules']}
    if len(previous)!=len(before['modules']) or len(current)!=len(after['modules']):
        raise ValueError('DUPLICATE_MODULE')
    added=sorted(current.keys()-previous.keys())
    removed=sorted(previous.keys()-current.keys())
    changed=sorted(n for n in previous.keys()&current.keys() if previous[n]!=current[n])
    fixture={}
    for row in current.values():
        if row.get('scope')=='fixture' and row.get('state')=='FILE_OBSERVED':
            fixture.setdefault(row['name'],set()).add(row['sha256'])
    unexpected=sorted(fixture.keys()-expected_inputs.keys())
    mismatched=sorted(n for n in fixture.keys()&expected_inputs.keys() if fixture[n]!={expected_inputs[n]})
    return {'contract':'mad4b.loaded-test-module-comparison.v1',
            'before_sha256':canonical_sha256(before),'after_sha256':canonical_sha256(after),
            'added_modules':added,'removed_modules':removed,'changed_module_origins':changed,
            'observed_fixture_files':sorted(fixture),
            'expected_inputs_not_seen_as_modules':sorted(expected_inputs.keys()-fixture.keys()),
            'unexpected_fixture_modules':unexpected,'fixture_digest_mismatches':mismatched,
            'observed_input_matches':not unexpected and not mismatched,
            'dependency_coverage_complete':False,'runner_authenticated':False,
            'result_reuse_authorized':False}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--before',type=Path,required=True)
    parser.add_argument('--after',type=Path,required=True)
    parser.add_argument('--inputs',type=Path,required=True)
    args=parser.parse_args()
    values=[json.loads(read_stable(p)) for p in (args.before,args.after,args.inputs)]
    print(json.dumps(compare(*values),sort_keys=True))
if __name__=='__main__':main()
