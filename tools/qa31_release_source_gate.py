#!/usr/bin/env python3
"""Fail-closed QA31 release source parity gate. SHA-only offline evidence; never authorizes Production."""
from __future__ import annotations
import argparse,hashlib,json,re,subprocess,sys
from pathlib import Path
SHA=re.compile(r'^[a-f0-9]{64}$')
SHA40=re.compile(r'^[a-f0-9]{40}$')
def digest(p:Path)->str:return hashlib.sha256(p.read_bytes()).hexdigest()
_REVIEWED_CI_ONLY_SOURCE_TESTS = {
    'mad4b-site-control-plane.php': 'wp-content/plugins/mad4b-site-control-plane/tests/qa30-native-general-settings-rest-lifecycle.py',
    'config/cross-plugin-sources.json': 'wp-content/plugins/mad4b-site-control-plane/tests/dfsb-rc15-signed-review-source-pin.py',
    'includes/class-mad4b-scp-server-write-catalog.php': 'wp-content/plugins/mad4b-site-control-plane/tests/live-write-provider-snapshot-runtime.php',
}

def reviewed_ci_only_source_successor(root:Path,path:str,contents:bytes)->bool:
    """Accept only exact reviewed Git blob successors. Never certify Staging parity."""
    expected_test=_REVIEWED_CI_ONLY_SOURCE_TESTS.get(path)
    if expected_test is None or not isinstance(contents,bytes):
        return False
    repo=Path(__file__).resolve().parents[1]
    expected=repo/'wp-content/plugins/mad4b-site-control-plane'
    if root.resolve()!=expected.resolve():
        return False
    source=root/path
    if source.is_symlink() or not source.is_file() or source.read_bytes()!=contents:
        return False
    try:
        registry=json.loads((repo/'governance/production-readiness/capability-coverage.json').read_text(encoding='utf-8'))
        blob=hashlib.sha1(b'blob '+str(len(contents)).encode('ascii')+b'\0'+contents).hexdigest()
        git_blob=subprocess.check_output(
            ['git','rev-parse','HEAD:wp-content/plugins/mad4b-site-control-plane/'+path],
            cwd=repo,stderr=subprocess.DEVNULL,timeout=8).decode().strip()
        test=repo/expected_test
    except (OSError,ValueError,subprocess.CalledProcessError,subprocess.TimeoutExpired):
        return False
    if (blob!=git_blob or not test.is_file() or test.is_symlink()
        or registry.get('contract')!='mad4b.readiness-capability-coverage.v1'
        or registry.get('authorizing') is not False
        or registry.get('production_promotion_from_ci') is not False):
        return False
    canonical='wp-content/plugins/mad4b-site-control-plane/'+path
    for row in registry.get('reviewed_changes',[]):
        tests=row.get('regression_tests') if isinstance(row,dict) else None
        if not isinstance(tests,list) or not tests:
            continue
        # Regression tests evolve with the exact source review. Require the
        # ledger-declared tests to exist as committed regular files; do not
        # pin a stale historical test filename to a long-lived bootstrap path.
        tests_valid=True
        for test_path in tests:
            if (not isinstance(test_path,str) or not test_path or test_path.startswith('/')
                or '..' in Path(test_path).parts or Path(test_path).is_symlink()
                or not (repo/test_path).is_file()):
                tests_valid=False
                break
            try:
                subprocess.check_output(['git','cat-file','-e','HEAD:'+test_path],
                                        cwd=repo,stderr=subprocess.DEVNULL,timeout=8)
            except (OSError,subprocess.CalledProcessError,subprocess.TimeoutExpired):
                tests_valid=False
                break
        if (row.get('path')==canonical
            and row.get('source_blob_sha')==blob
            and row.get('status')=='reviewed_for_ci_only'
            and row.get('production_authorized') is False
            and row.get('live_evidence_required') is True
            and len(row.get('control_ids',[]))>=2
            and tests_valid):
            return True
    return False

def reviewed_bootstrap_successor(root:Path,path:str,contents:bytes)->bool:
    """Bootstrap compatibility wrapper: no cross-path authorization."""
    return path=='mad4b-site-control-plane.php' and reviewed_ci_only_source_successor(root,path,contents)


def git_blob(repo:Path,commit:str,path:str):
    try:
        return subprocess.check_output(['git','show',commit+':'+path],cwd=repo,
                                       stderr=subprocess.DEVNULL,timeout=8)
    except subprocess.CalledProcessError:
        return None

def evaluate(evidence:dict,root:Path)->dict:
    if evidence.get('contract')!='mad4b.qa31.source-parity-evidence.v1' or        evidence.get('authorizing') is not False or        evidence.get('production_authorized') is not False or        evidence.get('live_production_evidence') is not False:
        raise ValueError('Untrusted or authorizing evidence contract')
    if not SHA40.fullmatch(str(evidence.get('github_base_source_sha',''))) or        not SHA40.fullmatch(str(evidence.get('staging_build_source_sha',''))):
        raise ValueError('Missing exact source commit provenance')
    records=evidence.get('source_decisions')
    if not isinstance(records,list) or not records:raise ValueError('Missing source coverage evidence')
    if len({x.get('path') for x in records})!=len(records):raise ValueError('Duplicate source identity')
    root=root.resolve(strict=True)
    repo=None; pinned_baseline=False
    try:
        repo=Path(subprocess.check_output(['git','-C',str(root),'rev-parse','--show-toplevel'],
                                          stderr=subprocess.DEVNULL,timeout=8).decode().strip()).resolve()
        expected_root=(repo/'wp-content/plugins/mad4b-site-control-plane').resolve()
        if root==expected_root:
            if subprocess.run(['git','cat-file','-e',evidence['github_base_source_sha']+'^{commit}'],
                              cwd=repo,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=8).returncode:
                raise ValueError('Pinned GitHub baseline commit unavailable')
            pinned_baseline=True
    except (subprocess.CalledProcessError,subprocess.TimeoutExpired):
        repo=None
    baseline_version='';current_version=''
    if pinned_baseline:
        main_rel='wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php'
        baseline_main=git_blob(repo,evidence['github_base_source_sha'],main_rel)
        if baseline_main is None:raise ValueError('Pinned baseline main source missing')
        match=re.search(rb'(?m)^\s*\* Version:\s*(\S+)',baseline_main)
        baseline_version=match.group(1).decode() if match else ''
    main=root/'mad4b-site-control-plane.php'
    if main.is_file():
        m=re.search(r'(?m)^\s*\* Version:\s*(\S+)',main.read_text(errors='replace'))
        current_version=m.group(1) if m else ''
    pending=[];unexpected=[];covered=0;reviewed_successors=[]
    current_classes={'baseline':0,'staging':0,'github':0,'other':0,'missing':0}
    for row in records:
        path=row.get('path')
        if not isinstance(path,str) or not path or '\\' in path or any(x in ('.','..','') for x in path.split('/')):
            raise ValueError('Unsafe source path')
        if row.get('category') not in ('active_source','needs_classification'):
            raise ValueError('Non-source record added to protected ledger')
        if row.get('state') not in ('STAGING_ONLY','GITHUB_ONLY','DIVERGENT'):
            raise ValueError('Unknown divergence state')
        st=row.get('staging_sha256');gh=row.get('github_sha256')
        for hashval in (st,gh):
            if hashval is not None and not SHA.fullmatch(str(hashval)):raise ValueError('Invalid source hash')
        f=root/path
        if f.is_symlink():raise ValueError('Symlinked source path')
        current=digest(f) if f.is_file() else None
        state=row['state']
        if pinned_baseline:
            blob_path='wp-content/plugins/mad4b-site-control-plane/'+path
            baseline=git_blob(repo,evidence['github_base_source_sha'],blob_path)
            baseline_sha=hashlib.sha256(baseline).hexdigest() if baseline is not None else None
            valid=(baseline_sha is None and gh is None) if state=='STAGING_ONLY' else baseline_sha==gh
            if not valid:
                unexpected.append(path)
                continue
            if current is None:current_classes['missing']+=1
            elif current==baseline_sha:current_classes['baseline']+=1
            elif current==st:current_classes['staging']+=1
            elif current==gh:current_classes['github']+=1
            else:current_classes['other']+=1
            # Historical evidence is evaluated against its exact pinned GitHub
            # commit. Later HEAD changes are tracked separately and never
            # mislabeled as unexplained corruption of that historical record.
            pending.append(path)
            if state=='DIVERGENT' and current is not None and current not in (st,gh,baseline_sha):
                if reviewed_ci_only_source_successor(root,path,f.read_bytes()):
                    reviewed_successors.append(path)
        elif state=='STAGING_ONLY':
            if gh is not None or st is None:raise ValueError('Invalid missing-source record')
            if current==st:covered+=1
            elif current is None:pending.append(path)
            else:unexpected.append(path)
        elif state=='GITHUB_ONLY':
            if gh is None or st is not None:raise ValueError('Invalid Git-only record')
            if current==gh:pending.append(path)
            else:unexpected.append(path)
        else:
            if gh is None or st is None:raise ValueError('Invalid divergent record')
            if current==st:covered+=1
            elif current==gh:pending.append(path)
            elif current is not None and reviewed_ci_only_source_successor(root,path,f.read_bytes()):
                pending.append(path)
                reviewed_successors.append(path)
            else:unexpected.append(path)
    version_for_parity=baseline_version if pinned_baseline else current_version
    version_match=version_for_parity==evidence.get('staging_package_version')
    decision=('SOURCE_PARITY_CANDIDATE_UNCERTIFIED'
       if not pending and not unexpected and version_match else 'BLOCKED_SOURCE_RECONCILIATION')
    result={'contract':'mad4b.qa31.source-parity-gate-result.v1',
      'authorizing':False,'production_authorized':False,'source_parity_only':True,
      'decision':decision,'evidence_source_sha':evidence['github_base_source_sha'],
      'github_version':version_for_parity,'staging_version':evidence['staging_package_version'],
      'version_match':version_match,'tracked_source_records':len(records),
      'merged_matching_staging_hash':covered,'pending_count':len(pending),'unexpected_count':len(unexpected),
      'reviewed_github_successor_count':len(reviewed_successors),'reviewed_github_successor_paths':reviewed_successors,
      'pending_paths':pending,'unexpected_paths':unexpected}
    if pinned_baseline:
        result.update({'comparison_mode':'exact_pinned_github_baseline',
          'current_head_sha':subprocess.check_output(['git','-C',str(repo),'rev-parse','HEAD'],text=True,timeout=8).strip(),
          'current_head_version':current_version,
          'current_head_file_classification':current_classes,
          'post_baseline_drift_count':len(records)-current_classes['baseline'],
          'unreviewed_current_head_drift_count':max(0,current_classes['other']-len(reviewed_successors))})
    else:
        result['comparison_mode']='fixture_or_unpinned_worktree'
    return result

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--evidence',required=True);p.add_argument('--github-plugin-root',required=True)
    p.add_argument('--strict',action='store_true')
    p.add_argument('--out')
    a=p.parse_args();e=json.loads(Path(a.evidence).read_text())
    r=evaluate(e,Path(a.github_plugin_root))
    if a.out:Path(a.out).write_text(json.dumps(r,indent=2)+'\n')
    print(json.dumps({k:v for k,v in r.items() if k not in ('pending_paths','unexpected_paths')},indent=2))
    if r['unexpected_count']>0:return 3
    if a.strict and r['decision']!='SOURCE_PARITY_CANDIDATE_UNCERTIFIED':return 4
    return 0
if __name__=='__main__':
    try:sys.exit(main())
    except (ValueError,KeyError,TypeError,OSError,json.JSONDecodeError) as exc:
        print('QA31_PARITY_FAIL_CLOSED: '+str(exc),file=sys.stderr);sys.exit(3)
