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
    recipes=json.loads(builder.CATALOG_PATH.read_text())
    catalog=builder.solution_catalog(recipes)
    spec=catalog.get(solution_id)
    if not spec or spec.get('probe')!='independent-regression.v1':
        raise ValueError('independent solution probe not available')
    provider=spec['provider']
    selected={p['entry'].removeprefix(provider+'/') for p in recipes['patches'] if p['solution_id']==solution_id}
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
                matches=[n for n in names if n in (relative,provider+'/'+relative)]
                if len(matches)!=1:
                    return dict(report,reason='probe_target_missing_or_ambiguous')
                item=z.getinfo(matches[0])
                if item.file_size>4194304 or (item.external_attr>>16)&0o170000 not in (0,0o100000):
                    return dict(report,reason='probe_target_not_regular_bounded_file')
                dest=base/provider/relative
                dest.parent.mkdir(parents=True,exist_ok=True)
                dest.write_bytes(z.read(item))
        try:
            lint_results=[subprocess.run([php,'-d','error_reporting=-1','-d','display_errors=stderr','-l',str(base/provider/p)],
                                         capture_output=True,text=True,timeout=20) for p in sorted(selected) if p.endswith('.php')]
            if any(x.returncode for x in lint_results):
                return dict(report,reason='candidate_php_lint_failed')
            warnings=[x.stderr+x.stdout for x in lint_results if re.search(r'Deprecated:|Warning:',x.stderr+x.stdout)]
            if warnings:
                if solution_id in ('jetengine.maps-case-syntax','jetelements.lottie-case-syntax') and all(re.search(r'Case statements followed by a semicolon',x) for x in warnings):
                    return dict(report,state='problem_observed',reason='candidate_php_lint_warning')
                return dict(report,reason='unrelated_candidate_php_lint_warning')
            commands=([[php,str(HERE/'regression-lottie.php'),str(base)]]
                      if solution_id=='jetelements.lottie-case-syntax' else
                      [[php,str(HERE/'regression.php'),str(base),solution_id]])
            if solution_id=='jetsmartfilters.pagination-url':
                commands.append(['node',str(HERE/'regression.mjs'),str(base/provider/'assets/js/public.js')])
            tests=[subprocess.run(c,capture_output=True,text=True,timeout=20) for c in commands]
        except (OSError,subprocess.SubprocessError):
            return dict(report,reason='probe_runtime_unavailable')
        expected={
            'jetengine.block-identity':r'Illegal offset type|Cannot access offset of type array|Using null as an array offset|invalid block identity rejected|registered numeric key preserved',
            'jetengine.maps-case-syntax':r'map provider fall-through preserved|deprecated Leaflet case separator removed',
            'elementor.text-dynamic-tag':r'Array to string conversion|Object of class .* could not be converted to string|text result type:|structured image return preserved|stringable object preserved',
            'jetsmartfilters.pagination-url':r'PHP permalink puts page before query and fragment|PHP plain URL preserves search and replaces provider',
            # PHP 7.4 reports a notice with a colon; PHP 8+ reports a warning with '
            'jetelements.lottie-case-syntax':r'Deprecated case separator|Lottie source dispatch changed',
        }[solution_id]
        assertions=0
        failed=False
        for i,test in enumerate(tests):
            if test.returncode==0 and not test.stderr and 'PASS ' in test.stdout:
                assertions+=sum(line.startswith('PASS ') for line in test.stdout.splitlines())
                continue
            pattern=expected if i==0 else r'AssertionError.*|ERR_ASSERTION'
            # Missing methods and unrelated loader failures are not proof of the defect.
            if i>0 and 'real pagination method exists' in test.stderr:
                return dict(report,reason='probe_fixture_or_runtime_failed')
            if not re.search(pattern,test.stderr+test.stdout):
                return dict(report,reason='probe_fixture_or_runtime_failed')
            failed=True
        if failed:
            return dict(report,state='problem_observed',reason='behavior_contract_failed')
        return dict(report,state='behavior_contract_passed',reason='isolated_candidate_probe_passed',assertions=assertions)


def match_target_transition(snapshot, expected, observation):
    """Compare candidate bytes to supplied exact-site readback, not an authority check."""
    import time
    if (not isinstance(observation,dict)
            or observation.get('contract')!='mad4b.company-managed-solution-observation.v1'
            or observation.get('state')!='FRESH_HOST_WPCLI_UNSIGNED'
            or observation.get('catalog_identity_matched') is not True
            or observation.get('catalog_sha256')!=expected['catalog_sha256']
            or observation.get('read_only') is not True
            or observation.get('authorizing') is not False
            or observation.get('runtime_acceptance_verified') is not False
            or observation.get('retirement_allowed') is not False
            or type(observation.get('observed_epoch')) is not int
            or not 0<=time.time()-observation['observed_epoch']<=3600
            or not re.fullmatch(r'[a-z0-9-]{1,64}',str(observation.get('company','')))
            or observation.get('environment') not in ('staging','production')
            or not re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}',str(observation.get('site_uuid','')))):
        raise ValueError('target observation stale or not bound')
    plans=observation.get('overlay_candidates')
    if not isinstance(plans,list) or len(plans)>100:
        raise ValueError('target transition list invalid')
    matches=[p for p in plans if isinstance(p,dict) and p.get('provider')==expected['provider']]
    if len(matches)!=1:
        raise ValueError('exact target transition required')
    plan=matches[0];provider=expected['provider']
    if (plan.get('state')!='EXACT_TRANSITION_REVIEW_CANDIDATE'
            or plan.get('executor_admission_verified') is not False
            or plan.get('execution_authorized') is not False
            or plan.get('candidate_bytes_verified') is not False
            or plan.get('runtime_acceptance_verified') is not False
            or plan.get('installed_version')!=expected['observed_version']
            or plan.get('requested_solution_ids')!=expected['requested_solution_ids']
            or plan.get('files')!=expected['files']
            or plan.get('changed_count')!=expected['changed_count']):
        raise ValueError('target transition does not match candidate')
    preimages=plan.get('file_preimages')
    recipes=json.loads(builder.CATALOG_PATH.read_text())
    wanted={p['entry'].removeprefix(provider+'/') for p in recipes['patches']
            if p['plugin']==provider and p['solution_id'] in expected['requested_solution_ids']}
    if (not isinstance(preimages,list) or len(preimages)!=len(wanted)
            or any(not isinstance(p,dict) or not isinstance(p.get('path'),str) for p in preimages)
            or {p['path'] for p in preimages}!=wanted):
        raise ValueError('target transition preimage coverage incomplete')
    with zipfile.ZipFile(snapshot) as z:
        names=z.namelist()
        def exact_bytes(path):
            matches=[n for n in names if n in (path,provider+'/'+path)]
            if len(matches)!=1:raise ValueError('target observation archive entry mismatch')
            item=z.getinfo(matches[0])
            if item.file_size>4194304 or (item.external_attr>>16)&0o170000 not in (0,0o100000):
                raise ValueError('target observation archive entry invalid')
            return z.read(item)
        if builder.sha(exact_bytes(provider+'.php'))!=plan.get('main_file_sha256'):
            raise ValueError('target provider main digest mismatch')
        changes={p['path']:p for p in expected['files']}
        for row in preimages:
            digest=builder.sha(exact_bytes(row['path']))
            if digest!=row.get('before_sha256'):
                raise ValueError('target observation preimage mismatch')
            if row['path'] in changes:
                if row!=changes[row['path']]:
                    raise ValueError('target changed preimage transition mismatch')
            else:
                present=recipes['implementation_profiles'][provider][row['path']].get(digest)
                if (not isinstance(present,list) or row.get('after_sha256')!=digest
                        or row.get('preserved_solution_ids')!=present or row.get('added_solution_ids')!=[]):
                    raise ValueError('unexpected target transition')
    return {'state':'SUPPLIED_TARGET_TRANSITION_MATCHES','site_uuid':observation['site_uuid'],
            'company':observation['company'],'environment':observation['environment'],
            'observed_epoch':observation['observed_epoch'],'observation_independently_verified':False,
            'executor_admission_verified':False,'execution_authorized':False}


def verify_selective_candidate(source, target_archive, candidate_dir, provider, requested, php, *, target_observation=None):
    """Replay the original deterministic planner and test a reconstructed copy.

    No live writes. Rollback verification is against exact observed file bytes,
    not an assertion that a production transaction or browser test succeeded.
    """
    import copy
    recipes=json.loads(builder.CATALOG_PATH.read_text())
    candidate_dir=Path(candidate_dir)
    with tempfile.TemporaryDirectory(prefix='mad4b-selective-verification-') as scratch:
        base=Path(scratch); snapshot=base/'target.zip'
        if Path(target_archive).stat().st_size>512*1024*1024:
            raise ValueError('target archive budget exceeded')
        snapshot.write_bytes(Path(target_archive).read_bytes())
        expected=builder.selective_candidate(source,snapshot,base/'expected',recipes,provider,requested)
        manifest=json.loads((candidate_dir/'manifest.json').read_text())
        if manifest!=expected:raise ValueError('selective manifest mismatch')
        transition=match_target_transition(snapshot,expected,target_observation) if target_observation is not None else None
        for name,key in [('overlay.zip','overlay_sha256'),('rollback.zip','rollback_sha256')]:
            if (candidate_dir/name).stat().st_size!=(base/'expected'/name).stat().st_size or builder.sha((candidate_dir/name).read_bytes())!=expected[key]:
                raise ValueError('selective bundle digest mismatch')
        with zipfile.ZipFile(snapshot) as z, zipfile.ZipFile(base/'expected'/'overlay.zip') as overlay, zipfile.ZipFile(base/'expected'/'rollback.zip') as rollback:
            rows={r['path']:r for r in expected['files']}
            targets={}
            for rel,row in rows.items():
                matches=[n for n in z.namelist() if n in (rel,provider+'/'+rel)]
                if len(matches)!=1:raise ValueError('selective target mismatch')
                name=matches[0];old=z.read(name);new=overlay.read(provider+'/'+rel)
                if builder.sha(old)!=row['before_sha256'] or builder.sha(new)!=row['after_sha256'] or rollback.read(provider+'/'+rel)!=old:
                    raise ValueError('selective before/after/rollback mismatch')
                targets[name]=new
            reconstructed=base/'reconstructed.zip'
            with zipfile.ZipFile(reconstructed,'w',compression=zipfile.ZIP_DEFLATED) as out:
                for item in z.infolist():
                    out.writestr(copy.copy(item),targets[item.filename] if item.filename in targets else z.read(item))
            with zipfile.ZipFile(reconstructed) as after:
                for item in z.infolist():
                    name=item.filename
                    if after.read(name)!=(targets[name] if name in targets else z.read(name)):
                        raise ValueError('unselected file changed')
                    restored=rollback.read(provider+'/'+name.removeprefix(provider+'/')) if name in targets else after.read(name)
                    if restored!=z.read(name):raise ValueError('rollback replay mismatch')
        ids=set(requested)
        for row in expected['files']:ids.update(row['preserved_solution_ids'])
        probes=[probe_solution_archive(reconstructed,sid,php) for sid in sorted(ids)]
        passed=all(p['state']=='behavior_contract_passed' for p in probes)
        return {'contract':'mad4b.managed-solution-selective-verification.v1',
                'manifest_sha256':builder.sha((candidate_dir/'manifest.json').read_bytes()),
                'observed_archive_sha256':expected['observed_archive_sha256'],'changed_count':expected['changed_count'],
                'untouched_file_contents_verified':True,'rollback_replay_verified':True,'probes':probes,
                'state':'ISOLATED_ACCEPTANCE_PASSED' if passed else 'ISOLATED_ACCEPTANCE_FAILED',
                'target_transition_comparison':transition,
                'site_identity_verified':False,'runtime_acceptance_verified':False,'execution_authorized':False,'installed':False}


def plan_solution_lifecycle(source, provider, archive_path, php):
    """Plan from observed candidate behavior, not version numbers or caller verdicts."""
    recipes=json.loads(builder.CATALOG_PATH.read_text())
    catalog=builder.solution_catalog(recipes)
    specs={sid:spec for sid,spec in catalog.items() if spec['provider']==provider}
    if not specs:
        raise ValueError('unknown managed provider')
    archive_path=Path(archive_path)
    if archive_path.stat().st_size>512*1024*1024:
        raise ValueError('candidate archive budget exceeded')
    raw=archive_path.read_bytes()
    digest=builder.sha(raw)
    with zipfile.ZipFile(io.BytesIO(raw)) as z:
        names=z.namelist()
        if len(names)!=len(set(names)) or len(names)>25000:
            raise ValueError('ambiguous candidate archive')
        headers=[n for n in names if n in (provider+'.php',provider+'/'+provider+'.php')]
        if len(headers)!=1 or z.getinfo(headers[0]).file_size>4194304:
            raise ValueError('candidate provider header not bound')
        header=z.read(headers[0])[:8192]
        versions=re.findall(rb'^\s*\*?\s*Version:\s*([^\s]+)',header,re.M|re.I)
        if len(versions)!=1 or not re.fullmatch(rb'[A-Za-z0-9.+_-]{1,80}',versions[0]):
            raise ValueError('candidate provider version not bound')
        version=versions[0].decode('ascii')
        files={}
        for patch in recipes['patches']:
            if patch['plugin']!=provider:
                continue
            relative=patch['entry'].removeprefix(provider+'/')
            matches=[n for n in names if n in (relative,provider+'/'+relative)]
            if len(matches)==1:
                entry=z.getinfo(matches[0])
                if entry.file_size<=4194304 and (entry.external_attr>>16)&0o170000 in (0,0o100000):
                    files[relative]=builder.sha(z.read(entry))
    review=builder.review_installed_files(source,recipes,provider,
                                        {'plugin':provider,'version':version,'files':files})
    observations={row['solution_id']:row for row in review['solutions']}
    rows=[]
    # Probe the same immutable byte snapshot used for the identity calculation.
    with tempfile.TemporaryDirectory(prefix='mad4b-solution-lifecycle-') as scratch:
        snapshot=Path(scratch)/'candidate.zip'
        snapshot.write_bytes(raw)
        for sid,spec in sorted(specs.items()):
            observed=observations[sid]['state']
            probe=None
            if spec['preferred_delivery']=='wordpress_hook':
                decision='qualify_existing_central_hook'
            elif spec.get('probe')!='independent-regression.v1':
                decision='review_affected_solution_only'
            else:
                probe=probe_solution_archive(snapshot,sid,php)
                if probe.get('archive_sha256')!=digest:
                    raise ValueError('probe candidate identity changed')
                if probe['state']=='problem_observed':
                    decision=('retain_existing_solution' if observed=='existing_solution_applicable_candidate'
                              else 'review_existing_solution_implementation')
                elif probe['state']=='behavior_contract_passed':
                    decision=('retain_observed_managed_solution' if observed=='managed_implementation_observed'
                              else 'review_possible_upstream_resolution')
                else:
                    decision='review_affected_solution_only'
            rows.append({'solution_id':sid,'revision':spec['revision'],'owner':spec['owner'],
                         'preferred_delivery':spec['preferred_delivery'],'decision':decision,
                         'implementation_observation':observed,'probe':probe,
                         'solution_identity_depends_on_vendor_version':False,
                         'upstream_resolution_verified':False,'retirement_allowed':False,
                         'runtime_acceptance_verified':False,'execution_authorized':False})
    counts={}
    for row in rows:
        counts[row['decision']]=counts.get(row['decision'],0)+1
    return {'contract':'mad4b.managed-solution-lifecycle-plan.v1','provider':provider,
            'candidate_version':version,'candidate_archive_sha256':digest,
            'catalog_sha256':builder.sha(builder.CATALOG_PATH.read_bytes()),
            'solutions':rows,'decision_counts':counts,'read_only':True,
            'mutation_performed':False,'authorizing':False}


def verify(source, php):
    recipes = json.loads(builder.CATALOG_PATH.read_text())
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
        # Run each declared independent behavior independently. The same probe
        # is reusable on the next vendor release without re-pinning the fix.
        packages={p['plugin']:p for p in manifest['plugins']}
        for sid, spec in sorted(builder.solution_catalog(recipes).items()):
            if spec.get('probe')!='independent-regression.v1':
                continue
            provider=spec['provider']
            original_probe=probe_solution_archive(Path(source)/(provider+'.zip'),sid,php)
            candidate_probe=probe_solution_archive(base/'candidate'/packages[provider]['archive'],sid,php)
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
    parser.add_argument('--selective-directory', help='Verify a selective candidate from a reviewed target snapshot')
    parser.add_argument('--selective-provider')
    parser.add_argument('--target-observation', help='Optional supplied exact-site observation JSON for comparison only')
    parser.add_argument('--select-solution', action='append', default=[])
    parser.add_argument('--lifecycle-provider', help='Project all managed solutions for a reviewed provider archive')
    args = parser.parse_args()
    if args.selective_directory or args.selective_provider or args.select_solution or args.target_observation:
        if not args.selective_directory or not args.selective_provider or not args.select_solution or not args.probe_archive or args.lifecycle_provider or args.solution:
            parser.error('selective verification requires directory, provider, solution and probe archive')
        observation=None
        if args.target_observation:
            observation_path=Path(args.target_observation)
            if observation_path.stat().st_size>1048576:parser.error('target observation exceeds review budget')
            observation=json.loads(observation_path.read_text())
        result=verify_selective_candidate(args.source,args.probe_archive,args.selective_directory,args.selective_provider,args.select_solution,args.php,target_observation=observation)
        print(json.dumps(result,indent=2))
        if result['state']!='ISOLATED_ACCEPTANCE_PASSED':
            raise SystemExit(2)
    elif args.lifecycle_provider:
        if not args.probe_archive or args.solution:
            parser.error('lifecycle requires --probe-archive and no --solution')
        print(json.dumps(plan_solution_lifecycle(args.source,args.lifecycle_provider,args.probe_archive,args.php),indent=2))
    elif args.probe_archive or args.solution:
        if not args.probe_archive or not args.solution:
            parser.error('both --probe-archive and --solution required')
        print(json.dumps(probe_solution_archive(args.probe_archive,args.solution,args.php),indent=2))
    else:
        verify(args.source, args.php)
.
            'jetsmartfilters.sort-type':r'Undefined variable(?::\s*|\s+\$)query_type\b|sort type initialized independently',
            'jetelements.lottie-case-syntax':r'Deprecated case separator|Lottie source dispatch changed',
        }[solution_id]
        assertions=0
        failed=False
        for i,test in enumerate(tests):
            if test.returncode==0 and not test.stderr and 'PASS ' in test.stdout:
                assertions+=sum(line.startswith('PASS ') for line in test.stdout.splitlines())
                continue
            pattern=expected if i==0 else r'AssertionError.*|ERR_ASSERTION'
            # Missing methods and unrelated loader failures are not proof of the defect.
            if i>0 and 'real pagination method exists' in test.stderr:
                return dict(report,reason='probe_fixture_or_runtime_failed')
            if not re.search(pattern,test.stderr+test.stdout):
                return dict(report,reason='probe_fixture_or_runtime_failed')
            failed=True
        if failed:
            return dict(report,state='problem_observed',reason='behavior_contract_failed')
        return dict(report,state='behavior_contract_passed',reason='isolated_candidate_probe_passed',assertions=assertions)


def match_target_transition(snapshot, expected, observation):
    """Compare candidate bytes to supplied exact-site readback, not an authority check."""
    import time
    if (not isinstance(observation,dict)
            or observation.get('contract')!='mad4b.company-managed-solution-observation.v1'
            or observation.get('state')!='FRESH_HOST_WPCLI_UNSIGNED'
            or observation.get('catalog_identity_matched') is not True
            or observation.get('catalog_sha256')!=expected['catalog_sha256']
            or observation.get('read_only') is not True
            or observation.get('authorizing') is not False
            or observation.get('runtime_acceptance_verified') is not False
            or observation.get('retirement_allowed') is not False
            or type(observation.get('observed_epoch')) is not int
            or not 0<=time.time()-observation['observed_epoch']<=3600
            or not re.fullmatch(r'[a-z0-9-]{1,64}',str(observation.get('company','')))
            or observation.get('environment') not in ('staging','production')
            or not re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}',str(observation.get('site_uuid','')))):
        raise ValueError('target observation stale or not bound')
    plans=observation.get('overlay_candidates')
    if not isinstance(plans,list) or len(plans)>100:
        raise ValueError('target transition list invalid')
    matches=[p for p in plans if isinstance(p,dict) and p.get('provider')==expected['provider']]
    if len(matches)!=1:
        raise ValueError('exact target transition required')
    plan=matches[0];provider=expected['provider']
    if (plan.get('state')!='EXACT_TRANSITION_REVIEW_CANDIDATE'
            or plan.get('executor_admission_verified') is not False
            or plan.get('execution_authorized') is not False
            or plan.get('candidate_bytes_verified') is not False
            or plan.get('runtime_acceptance_verified') is not False
            or plan.get('installed_version')!=expected['observed_version']
            or plan.get('requested_solution_ids')!=expected['requested_solution_ids']
            or plan.get('files')!=expected['files']
            or plan.get('changed_count')!=expected['changed_count']):
        raise ValueError('target transition does not match candidate')
    preimages=plan.get('file_preimages')
    recipes=json.loads(builder.CATALOG_PATH.read_text())
    wanted={p['entry'].removeprefix(provider+'/') for p in recipes['patches']
            if p['plugin']==provider and p['solution_id'] in expected['requested_solution_ids']}
    if (not isinstance(preimages,list) or len(preimages)!=len(wanted)
            or any(not isinstance(p,dict) or not isinstance(p.get('path'),str) for p in preimages)
            or {p['path'] for p in preimages}!=wanted):
        raise ValueError('target transition preimage coverage incomplete')
    with zipfile.ZipFile(snapshot) as z:
        names=z.namelist()
        def exact_bytes(path):
            matches=[n for n in names if n in (path,provider+'/'+path)]
            if len(matches)!=1:raise ValueError('target observation archive entry mismatch')
            item=z.getinfo(matches[0])
            if item.file_size>4194304 or (item.external_attr>>16)&0o170000 not in (0,0o100000):
                raise ValueError('target observation archive entry invalid')
            return z.read(item)
        if builder.sha(exact_bytes(provider+'.php'))!=plan.get('main_file_sha256'):
            raise ValueError('target provider main digest mismatch')
        changes={p['path']:p for p in expected['files']}
        for row in preimages:
            digest=builder.sha(exact_bytes(row['path']))
            if digest!=row.get('before_sha256'):
                raise ValueError('target observation preimage mismatch')
            if row['path'] in changes:
                if row!=changes[row['path']]:
                    raise ValueError('target changed preimage transition mismatch')
            else:
                present=recipes['implementation_profiles'][provider][row['path']].get(digest)
                if (not isinstance(present,list) or row.get('after_sha256')!=digest
                        or row.get('preserved_solution_ids')!=present or row.get('added_solution_ids')!=[]):
                    raise ValueError('unexpected target transition')
    return {'state':'SUPPLIED_TARGET_TRANSITION_MATCHES','site_uuid':observation['site_uuid'],
            'company':observation['company'],'environment':observation['environment'],
            'observed_epoch':observation['observed_epoch'],'observation_independently_verified':False,
            'executor_admission_verified':False,'execution_authorized':False}


def verify_selective_candidate(source, target_archive, candidate_dir, provider, requested, php, *, target_observation=None):
    """Replay the original deterministic planner and test a reconstructed copy.

    No live writes. Rollback verification is against exact observed file bytes,
    not an assertion that a production transaction or browser test succeeded.
    """
    import copy
    recipes=json.loads(builder.CATALOG_PATH.read_text())
    candidate_dir=Path(candidate_dir)
    with tempfile.TemporaryDirectory(prefix='mad4b-selective-verification-') as scratch:
        base=Path(scratch); snapshot=base/'target.zip'
        if Path(target_archive).stat().st_size>512*1024*1024:
            raise ValueError('target archive budget exceeded')
        snapshot.write_bytes(Path(target_archive).read_bytes())
        expected=builder.selective_candidate(source,snapshot,base/'expected',recipes,provider,requested)
        manifest=json.loads((candidate_dir/'manifest.json').read_text())
        if manifest!=expected:raise ValueError('selective manifest mismatch')
        transition=match_target_transition(snapshot,expected,target_observation) if target_observation is not None else None
        for name,key in [('overlay.zip','overlay_sha256'),('rollback.zip','rollback_sha256')]:
            if (candidate_dir/name).stat().st_size!=(base/'expected'/name).stat().st_size or builder.sha((candidate_dir/name).read_bytes())!=expected[key]:
                raise ValueError('selective bundle digest mismatch')
        with zipfile.ZipFile(snapshot) as z, zipfile.ZipFile(base/'expected'/'overlay.zip') as overlay, zipfile.ZipFile(base/'expected'/'rollback.zip') as rollback:
            rows={r['path']:r for r in expected['files']}
            targets={}
            for rel,row in rows.items():
                matches=[n for n in z.namelist() if n in (rel,provider+'/'+rel)]
                if len(matches)!=1:raise ValueError('selective target mismatch')
                name=matches[0];old=z.read(name);new=overlay.read(provider+'/'+rel)
                if builder.sha(old)!=row['before_sha256'] or builder.sha(new)!=row['after_sha256'] or rollback.read(provider+'/'+rel)!=old:
                    raise ValueError('selective before/after/rollback mismatch')
                targets[name]=new
            reconstructed=base/'reconstructed.zip'
            with zipfile.ZipFile(reconstructed,'w',compression=zipfile.ZIP_DEFLATED) as out:
                for item in z.infolist():
                    out.writestr(copy.copy(item),targets[item.filename] if item.filename in targets else z.read(item))
            with zipfile.ZipFile(reconstructed) as after:
                for item in z.infolist():
                    name=item.filename
                    if after.read(name)!=(targets[name] if name in targets else z.read(name)):
                        raise ValueError('unselected file changed')
                    restored=rollback.read(provider+'/'+name.removeprefix(provider+'/')) if name in targets else after.read(name)
                    if restored!=z.read(name):raise ValueError('rollback replay mismatch')
        ids=set(requested)
        for row in expected['files']:ids.update(row['preserved_solution_ids'])
        probes=[probe_solution_archive(reconstructed,sid,php) for sid in sorted(ids)]
        passed=all(p['state']=='behavior_contract_passed' for p in probes)
        return {'contract':'mad4b.managed-solution-selective-verification.v1',
                'manifest_sha256':builder.sha((candidate_dir/'manifest.json').read_bytes()),
                'observed_archive_sha256':expected['observed_archive_sha256'],'changed_count':expected['changed_count'],
                'untouched_file_contents_verified':True,'rollback_replay_verified':True,'probes':probes,
                'state':'ISOLATED_ACCEPTANCE_PASSED' if passed else 'ISOLATED_ACCEPTANCE_FAILED',
                'target_transition_comparison':transition,
                'site_identity_verified':False,'runtime_acceptance_verified':False,'execution_authorized':False,'installed':False}


def plan_solution_lifecycle(source, provider, archive_path, php):
    """Plan from observed candidate behavior, not version numbers or caller verdicts."""
    recipes=json.loads(builder.CATALOG_PATH.read_text())
    catalog=builder.solution_catalog(recipes)
    specs={sid:spec for sid,spec in catalog.items() if spec['provider']==provider}
    if not specs:
        raise ValueError('unknown managed provider')
    archive_path=Path(archive_path)
    if archive_path.stat().st_size>512*1024*1024:
        raise ValueError('candidate archive budget exceeded')
    raw=archive_path.read_bytes()
    digest=builder.sha(raw)
    with zipfile.ZipFile(io.BytesIO(raw)) as z:
        names=z.namelist()
        if len(names)!=len(set(names)) or len(names)>25000:
            raise ValueError('ambiguous candidate archive')
        headers=[n for n in names if n in (provider+'.php',provider+'/'+provider+'.php')]
        if len(headers)!=1 or z.getinfo(headers[0]).file_size>4194304:
            raise ValueError('candidate provider header not bound')
        header=z.read(headers[0])[:8192]
        versions=re.findall(rb'^\s*\*?\s*Version:\s*([^\s]+)',header,re.M|re.I)
        if len(versions)!=1 or not re.fullmatch(rb'[A-Za-z0-9.+_-]{1,80}',versions[0]):
            raise ValueError('candidate provider version not bound')
        version=versions[0].decode('ascii')
        files={}
        for patch in recipes['patches']:
            if patch['plugin']!=provider:
                continue
            relative=patch['entry'].removeprefix(provider+'/')
            matches=[n for n in names if n in (relative,provider+'/'+relative)]
            if len(matches)==1:
                entry=z.getinfo(matches[0])
                if entry.file_size<=4194304 and (entry.external_attr>>16)&0o170000 in (0,0o100000):
                    files[relative]=builder.sha(z.read(entry))
    review=builder.review_installed_files(source,recipes,provider,
                                        {'plugin':provider,'version':version,'files':files})
    observations={row['solution_id']:row for row in review['solutions']}
    rows=[]
    # Probe the same immutable byte snapshot used for the identity calculation.
    with tempfile.TemporaryDirectory(prefix='mad4b-solution-lifecycle-') as scratch:
        snapshot=Path(scratch)/'candidate.zip'
        snapshot.write_bytes(raw)
        for sid,spec in sorted(specs.items()):
            observed=observations[sid]['state']
            probe=None
            if spec['preferred_delivery']=='wordpress_hook':
                decision='qualify_existing_central_hook'
            elif spec.get('probe')!='independent-regression.v1':
                decision='review_affected_solution_only'
            else:
                probe=probe_solution_archive(snapshot,sid,php)
                if probe.get('archive_sha256')!=digest:
                    raise ValueError('probe candidate identity changed')
                if probe['state']=='problem_observed':
                    decision=('retain_existing_solution' if observed=='existing_solution_applicable_candidate'
                              else 'review_existing_solution_implementation')
                elif probe['state']=='behavior_contract_passed':
                    decision=('retain_observed_managed_solution' if observed=='managed_implementation_observed'
                              else 'review_possible_upstream_resolution')
                else:
                    decision='review_affected_solution_only'
            rows.append({'solution_id':sid,'revision':spec['revision'],'owner':spec['owner'],
                         'preferred_delivery':spec['preferred_delivery'],'decision':decision,
                         'implementation_observation':observed,'probe':probe,
                         'solution_identity_depends_on_vendor_version':False,
                         'upstream_resolution_verified':False,'retirement_allowed':False,
                         'runtime_acceptance_verified':False,'execution_authorized':False})
    counts={}
    for row in rows:
        counts[row['decision']]=counts.get(row['decision'],0)+1
    return {'contract':'mad4b.managed-solution-lifecycle-plan.v1','provider':provider,
            'candidate_version':version,'candidate_archive_sha256':digest,
            'catalog_sha256':builder.sha(builder.CATALOG_PATH.read_bytes()),
            'solutions':rows,'decision_counts':counts,'read_only':True,
            'mutation_performed':False,'authorizing':False}


def verify(source, php):
    recipes = json.loads(builder.CATALOG_PATH.read_text())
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
        # Run each declared independent behavior independently. The same probe
        # is reusable on the next vendor release without re-pinning the fix.
        packages={p['plugin']:p for p in manifest['plugins']}
        for sid, spec in sorted(builder.solution_catalog(recipes).items()):
            if spec.get('probe')!='independent-regression.v1':
                continue
            provider=spec['provider']
            original_probe=probe_solution_archive(Path(source)/(provider+'.zip'),sid,php)
            candidate_probe=probe_solution_archive(base/'candidate'/packages[provider]['archive'],sid,php)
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
    parser.add_argument('--selective-directory', help='Verify a selective candidate from a reviewed target snapshot')
    parser.add_argument('--selective-provider')
    parser.add_argument('--target-observation', help='Optional supplied exact-site observation JSON for comparison only')
    parser.add_argument('--select-solution', action='append', default=[])
    parser.add_argument('--lifecycle-provider', help='Project all managed solutions for a reviewed provider archive')
    args = parser.parse_args()
    if args.selective_directory or args.selective_provider or args.select_solution or args.target_observation:
        if not args.selective_directory or not args.selective_provider or not args.select_solution or not args.probe_archive or args.lifecycle_provider or args.solution:
            parser.error('selective verification requires directory, provider, solution and probe archive')
        observation=None
        if args.target_observation:
            observation_path=Path(args.target_observation)
            if observation_path.stat().st_size>1048576:parser.error('target observation exceeds review budget')
            observation=json.loads(observation_path.read_text())
        result=verify_selective_candidate(args.source,args.probe_archive,args.selective_directory,args.selective_provider,args.select_solution,args.php,target_observation=observation)
        print(json.dumps(result,indent=2))
        if result['state']!='ISOLATED_ACCEPTANCE_PASSED':
            raise SystemExit(2)
    elif args.lifecycle_provider:
        if not args.probe_archive or args.solution:
            parser.error('lifecycle requires --probe-archive and no --solution')
        print(json.dumps(plan_solution_lifecycle(args.source,args.lifecycle_provider,args.probe_archive,args.php),indent=2))
    elif args.probe_archive or args.solution:
        if not args.probe_archive or not args.solution:
            parser.error('both --probe-archive and --solution required')
        print(json.dumps(probe_solution_archive(args.probe_archive,args.solution,args.php),indent=2))
    else:
        verify(args.source, args.php)
