#!/usr/bin/env python3
"""Read-only source identity check for development and release preparation.
Does not alter Git, grant authorization, or certify a release.
"""
import argparse
import json
from pathlib import Path
import subprocess

def git(path, *args):
    return subprocess.check_output(['git','-C',str(path),*args], text=True, stderr=subprocess.DEVNULL, timeout=15).strip()

def inspect(path, policy):
    expected=Path(policy['canonical_git_common_dir']).resolve(strict=True)
    actual=Path(git(path,'rev-parse','--path-format=absolute','--git-common-dir')).resolve(strict=True)
    if actual != expected:
        return {'state':'BLOCKED_NONCANONICAL_REPOSITORY','authorizing':False}
    integration=git(path,'rev-parse','--verify',policy['integration_ref']+'^{commit}')
    upstream=git(path,'rev-parse','--verify',policy['upstream_ref']+'^{commit}')
    left,right=map(int,git(path,'rev-list','--left-right','--count',upstream+'...'+integration).split())
    return {'state':'CANONICAL_REPOSITORY','integration_commit':integration,
            'upstream_commit':upstream,'upstream_only_commits':left,'integration_only_commits':right,
            'upstream_ancestry_complete':left==0,'migration_state':policy['migration_state'],
            'authorizing':False}

def main():
    a=argparse.ArgumentParser();a.add_argument('repository'); args=a.parse_args()
    policy=json.loads(Path(__file__).with_name('repository-policy.json').read_text())
    try: result=inspect(args.repository,policy)
    except (OSError,ValueError,subprocess.SubprocessError) as e:result={'state':'BLOCKED_SOURCE_UNAVAILABLE','reason':type(e).__name__,'authorizing':False}
    print(json.dumps(result,sort_keys=True))
    return 0 if result['state']=='CANONICAL_REPOSITORY' else 2

if __name__=='__main__':raise SystemExit(main())
