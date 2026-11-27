#!/usr/bin/env python3
"""Build and execute real vendor boundary fixtures in disposable local folders."""
import argparse
import importlib.util
import io
import json
import re
from pathlib import Path
import subprocess
import tempfile
import zipfile

HERE = Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location('vendor_build', HERE / 'build.py')
builder = importlib.util.module_from_spec(spec)
spec.loader.exec_module(builder)


def probe_solution_archive(archive_path, solution_id, php):
    """Isolated, per-solution behavior check of candidate bytes; never an install or grant."""
    recipes=json.loads((HERE / 'recipes.json').read_text())
    catalog=builder.solution_catalog(recipes)
    spec=catalog.get(solution_id)
    if not spec or spec.get('probe')!='jetengine-independent-regression.v1':
        raise ValueError('independent solution probe not available')
    if spec['provider']!='jet-engine':
        raise ValueError('unsupported probe provider')
    selected={p['entry'].removeprefix('jet-engine/') for p in recipes['patches'] if p['solution_id']==solution_id}
    raw=Path(archive_path).read_bytes()
    report={'contract':'mad4b.managed-solution-behavior-probe.v1','solution_id':solution_id,
            'revision':spec['revision'],'archive_sha256':builder.sha(raw),'provider':spec['provider'],
            'state':'unresolved','runtime_acceptance_verified':False,'vendor_origin_verified':False,
            'retirement_allowed':False,'authorizing':False,'read_only':True}
    with tempfile.TemporaryDirectory(prefix='mad4b-solution-probe-') as scratch:
        base=Path(scratch)
        with zipfile.ZipFile(io.BytesIO(raw)) as z:
            names=z.namelist()
            if len(names)!=len(set(names)) or len(names)>25000:
                raise ValueError('ambiguous candidate archive')
            for relative in sorted(selected):
                matches=[n for n in names if n in (relative,'jet-engine/'+relative)]
                if len(matches)!=1:
                    return dict(report,reason='probe_target_missing_or_ambiguous')
                item=z.getinfo(matches[0])
                if item.file_size>524288 or (item.external_attr>>16)&0o170000 not in (0,0o100000):
                    return dict(report,reason='probe_target_not_regular_bounded_file')
                dest=base/'jet-engine'/relative
                dest.parent.mkdir(parents=True,exist_ok=True)
                dest.write_bytes(z.read(item))
        try:
            lint_results=[subprocess.run([php,'-d','error_reporting=-1','-d','display_errors=stderr','-l',str(base/'jet-engine'/p)],
                                         capture_output=True,text=True,timeout=20) for p in sorted(selected)]
            if any(x.returncode for x in lint_results):
                return dict(report,reason='candidate_php_lint_failed')
            warnings=[x.stderr+x.stdout for x in lint_results if re.search(r'Deprecated:|Warning:',x.stderr+x.stdout)]
            if warnings:
                if solution_id=='jetengine.maps-case-syntax' and all(re.search(r'Case statements followed by a semicolon',x) for x in warnings):
                    return dict(report,state='problem_observed',reason='candidate_php_lint_warning')
                return dict(report,reason='unrelated_candidate_php_lint_warning')
            test=subprocess.run([php,str(HERE/'regression.php'),str(base),solution_id],capture_output=True,text=True,timeout=20)
        except (OSError,subprocess.SubprocessError):
            return dict(report,reason='probe_runtime_unavailable')
        if test.returncode==0 and not test.stderr and 'PASS ' in test.stdout:
            return dict(report,state='behavior_contract_passed',reason='isolated_candidate_probe_passed',
                        assertions=sum(line.startswith('PASS ') for line in test.stdout.splitlines()))
        # Expected behavior failures are distinguished from fixture/loader failures.
        expected=(r'Illegal offset type|Cannot access offset of type array|Using null as an array offset|invalid block identity rejected|registered numeric key preserved'
                  if solution_id=='jetengine.block-identity' else
                  r'map provider fall-through preserved|deprecated Leaflet case separator removed')
        if re.search(expected,test.stderr+test.stdout):
            return dict(report,state='problem_observed',reason='behavior_contract_failed')
        return dict(report,reason='probe_fixture_or_runtime_failed')


def verify(source, php):
    recipes = json.loads((HERE / 'recipes.json').read_text())
    with tempfile.TemporaryDirectory(prefix='mad4b-vendor-regression-') as scratch:
        base = Path(scratch)
        manifest = builder.build(source, base / 'candidate', recipes)
        payload_count = 0
        for plugin in manifest['plugins']:
            assert plugin['input_plugin_version'] and plugin['installed_source_digest_match_required'] is True
            assert plugin['installed_version_verified'] is False
            with zipfile.ZipFile(Path(source) / (plugin['plugin'] + '.zip')) as original, \
                 zipfile.ZipFile(base / 'candidate' / plugin['archive']) as candidate:
                candidate.extractall(base / 'patched')
                modified = {item['path'] for item in plugin['modified_entries']}
                prefix = '' if plugin['plugin'] + '/' + plugin['plugin'] + '.php' in original.namelist() else plugin['plugin'] + '/'
                for item in original.infolist():
                    if item.is_dir():
                        continue
                    path = prefix + item.filename
                    before = original.read(item)
                    after = candidate.read(path)
                    if path not in modified:
                        assert before == after, path
                    else:
                        target = base / 'original' / path
                        target.parent.mkdir(parents=True, exist_ok=True)
                        target.write_bytes(before)
                    payload_count += 1
                assert len(candidate.namelist()) == len([i for i in original.infolist() if not i.is_dir()])
            for item in plugin['modified_entries']:
                path = base / 'patched' / item['path']
                command = [php, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-l', str(path)] if path.suffix == '.php' else ['node', '--check', str(path)]
                lint = subprocess.run(command, capture_output=True, text=True, check=True)
                assert not lint.stderr and not re.search(r'Warning:|Deprecated:|Fatal error:', lint.stdout, re.I), lint.stderr + lint.stdout
                print(lint.stdout.strip())
        # Prove these fixtures catch the original boundary bugs rather than only
        # mirroring the patched implementation.
        checks = [([php, str(HERE / 'regression.php'), str(base / 'original')], 'PHP', r'Illegal offset type|Cannot access offset of type array|Using null as an array offset'),
                  ([php, str(HERE / 'regression-lottie.php'), str(base / 'original')], 'Lottie PHP 8.5 syntax', r'Deprecated case separator'),
                  (['node', str(HERE / 'regression.mjs'), str(base / 'original/jet-smart-filters/assets/js/public.js')], 'JS', r'AssertionError')]
        for command, label, expected_failure in checks:
            result = subprocess.run(command, capture_output=True, text=True)
            assert result.returncode != 0, 'unpatched ' + label + ' unexpectedly passed'
            assert re.search(expected_failure, result.stderr + result.stdout), 'unpatched ' + label + ' failed for an unrelated reason: ' + result.stderr[-500:]
            print('PASS original ' + label + ' regression reproduced')
        subprocess.run([php, str(HERE / 'regression.php'), str(base / 'patched')], check=True)
        subprocess.run([php, str(HERE / 'regression-lottie.php'), str(base / 'patched')], check=True)
        subprocess.run(['node', str(HERE / 'regression.mjs'), str(base / 'patched/jet-smart-filters/assets/js/public.js')], check=True)
        # Run each declared JetEngine behavior independently. The same probe
        # is reusable on the next vendor release without re-pinning the fix.
        engine=next(p for p in manifest['plugins'] if p['plugin']=='jet-engine')
        for sid, spec in sorted(builder.solution_catalog(recipes).items()):
            if spec.get('probe')!='jetengine-independent-regression.v1':
                continue
            original_probe=probe_solution_archive(Path(source)/'jet-engine.zip',sid,php)
            candidate_probe=probe_solution_archive(base/'candidate'/engine['archive'],sid,php)
            assert original_probe['state']=='problem_observed', original_probe
            assert candidate_probe['state']=='behavior_contract_passed', candidate_probe
            assert not candidate_probe['retirement_allowed']
            print('PASS independent managed solution probe:',sid)

        # Exact archive identity is checked before any output is written.
        invalid = json.loads(json.dumps(recipes))
        invalid['archives']['elementor'] = '0' * 64
        try:
            builder.build(source, base / 'invalid', invalid)
        except ValueError as error:
            assert 'input archive drift' in str(error) and not (base / 'invalid').exists()
        else:
            raise AssertionError('drifted package accepted')
        print('PASS archive drift rejected before output')
        again = builder.build(source, base / 'repeat', recipes)
        assert again == manifest, 'non-deterministic package result'
        print('PASS deterministic repeat build')
        modified_count = sum(len(p['modified_entries']) for p in manifest['plugins'])
        print('PASS payload scope:', payload_count, 'files checked,', modified_count, 'intended modified files')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', default='wp-content/plugins')
    parser.add_argument('--php', default='php')
    parser.add_argument('--probe-archive')
    parser.add_argument('--solution')
    args = parser.parse_args()
    if args.probe_archive or args.solution:
        if not args.probe_archive or not args.solution:
            parser.error('both --probe-archive and --solution required')
        print(json.dumps(probe_solution_archive(args.probe_archive,args.solution,args.php),indent=2))
    else:
        verify(args.source, args.php)
