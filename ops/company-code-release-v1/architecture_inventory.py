"""Immutable source inventory; lexical observations are not ownership verdicts."""
import argparse
import json
import re
import subprocess
from pathlib import Path


def inventory(repo, commit, extract=None):
    def git(*args):
        return subprocess.check_output(['git','-C',str(repo),*args], timeout=120)
    if not re.fullmatch(r'[0-9a-f]{40}', commit) or git('rev-parse',commit+'^{commit}').decode().strip()!=commit:
        raise ValueError('EXACT_COMMIT_REQUIRED')
    if extract is None:
        def extract(body):
            return json.loads(subprocess.check_output(['php',str(Path(__file__).with_name('architecture_source_tokens.php'))],input=body,timeout=30))['evidence']
    cache, files, gaps = {}, [], []
    for entry in git('ls-tree','-rz',commit,'--','wp-content/plugins','wp-content/mu-plugins').split(b'\0'):
        if not entry: continue
        meta, path = entry.decode().split('\t',1)
        mode, kind, oid = meta.split()
        if not path.lower().endswith('.php'): continue
        if kind != 'blob' or mode not in ('100644','100755'):
            gaps.append({'path':path,'reason':'NON_REGULAR_SOURCE'}); continue
        parts = path.split('/')
        placement = '/'.join(parts[:3])
        try:
            if oid not in cache: cache[oid] = extract(git('cat-file','blob',oid))
            files.append({'path':path,'blob':oid,'placement':placement,'observations':cache[oid]})
        except (subprocess.SubprocessError,ValueError,KeyError) as exc:
            gaps.append({'path':path,'reason':type(exc).__name__})
    return {'contract':'mad4b.architecture.source-inventory.v1','source_commit':commit,'files':files,'gaps':gaps,'unique_blobs':len(cache),'ownership_certified':False,'runtime_certified':False}

if __name__ == '__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--repo',required=True,type=Path)
    parser.add_argument('--commit',required=True)
    args=parser.parse_args()
    result=inventory(args.repo,args.commit)
    print(json.dumps(result,ensure_ascii=True))
    raise SystemExit(bool(result['gaps']))
