"""Immutable source inventory; lexical observations are not ownership verdicts."""
import argparse
import hashlib
import sys
import tempfile
import os
import json
import re
import subprocess
from pathlib import Path


def inventory(repo, commit, extract=None, cache_dir=None, progress=None):
    def git(*args):
        return subprocess.check_output(['git','-C',str(repo),*args], timeout=120)
    if not re.fullmatch(r'[0-9a-f]{40}', commit) or git('rev-parse',commit+'^{commit}').decode().strip()!=commit:
        raise ValueError('EXACT_COMMIT_REQUIRED')
    if cache_dir is not None and extract is not None:
        raise ValueError("CUSTOM_EXTRACTOR_CACHE_UNSUPPORTED")
    if cache_dir is not None:
        cache_dir = Path(cache_dir)
        cache_dir.mkdir(parents=True, exist_ok=True)
        fingerprint = hashlib.sha256(Path(__file__).with_name("architecture_source_tokens.php").read_bytes() + subprocess.check_output(["php", "-v"])).hexdigest()
    if extract is None:
        def extract(body):
            return json.loads(subprocess.check_output(['php',str(Path(__file__).with_name('architecture_source_tokens.php'))],input=body,timeout=30))['evidence']
    cache, files, gaps = {}, [], []
    entries = [e for e in git('ls-tree','-rz',commit,'--','wp-content/plugins','wp-content/mu-plugins').split(b'\0') if e and e.lower().endswith(b'.php')]
    hits = 0
    for index, entry in enumerate(entries, 1):
        if not entry: continue
        meta, path = entry.decode().split('\t',1)
        mode, kind, oid = meta.split()
        if not path.lower().endswith('.php'): continue
        if kind != 'blob' or mode not in ('100644','100755'):
            gaps.append({'path':path,'reason':'NON_REGULAR_SOURCE'}); continue
        parts = path.split('/')
        placement = '/'.join(parts[:3])
        try:
            if oid not in cache:
                cached = cache_dir / (fingerprint + '-' + oid + '.json') if cache_dir is not None else None
                if cached is not None and cached.exists():
                    try:
                        value = json.loads(cached.read_text())
                        if not isinstance(value,list) or any(not isinstance(v,dict) or not {'operation','edge','line','literal','resolution'} <= v.keys() for v in value): raise ValueError('INVALID_CACHE')
                        cache[oid] = value; hits += 1
                    except (ValueError,OSError): pass
                if oid not in cache:
                    cache[oid] = extract(git('cat-file','blob',oid))
                    if cached is not None:
                        with tempfile.NamedTemporaryFile(mode='w',dir=cache_dir,delete=False) as tmp:
                            json.dump(cache[oid],tmp); name=tmp.name
                        os.replace(name,cached)
            files.append({'path':path,'blob':oid,'placement':placement,'observations':cache[oid]})
        except (subprocess.SubprocessError,ValueError,KeyError,OSError) as exc:
            gaps.append({'path':path,'reason':type(exc).__name__})
        if progress and (index == len(entries) or index % 100 == 0):
            progress({'processed':index,'total':len(entries),'files':len(files),'gaps':len(gaps),'cache_hits':hits})
    return {'contract':'mad4b.architecture.source-inventory.v1','source_commit':commit,'files':files,'gaps':gaps,'unique_blobs':len(cache),'persistent_cache_hits':hits,'ownership_certified':False,'runtime_certified':False}

if __name__ == '__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--repo',required=True,type=Path)
    parser.add_argument('--commit',required=True)
    args=parser.parse_args()
    result=inventory(args.repo,args.commit)
    print(json.dumps(result,ensure_ascii=True))
    raise SystemExit(bool(result['gaps']))
