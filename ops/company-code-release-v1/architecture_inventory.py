"""Immutable source inventory; lexical observations are not ownership verdicts."""
import argparse
import hashlib
import sys
import tempfile
import os
import json
import re
import subprocess
import select
import time
from pathlib import Path


class FramedProcess:
    """Deadline-bound binary request/reply channel with bounded read chunks."""
    def __init__(self, command, cwd=None):
        self.process=subprocess.Popen(command,cwd=cwd,stdin=subprocess.PIPE,stdout=subprocess.PIPE,bufsize=0)
        self.buffer=bytearray()
        os.set_blocking(self.process.stdin.fileno(),False)
        os.set_blocking(self.process.stdout.fileno(),False)

    def close(self):
        if self.process.poll() is None:
            self.process.terminate()
            try: self.process.wait(timeout=2)
            except subprocess.TimeoutExpired:
                self.process.kill(); self.process.wait()
        self.process.stdin.close(); self.process.stdout.close()

    def deadline(self, timeout=30):
        return time.monotonic()+timeout

    def wait(self, fd, deadline, writing=False):
        remaining=deadline-time.monotonic()
        if remaining<=0: raise subprocess.TimeoutExpired(self.process.args,0)
        readable,writable,_=select.select([] if writing else [fd],[fd] if writing else [],[],remaining)
        if not (writable if writing else readable): raise subprocess.TimeoutExpired(self.process.args,0)

    def send(self, data, deadline):
        fd=self.process.stdin.fileno()
        view=memoryview(data)
        while view:
            self.wait(fd,deadline,True)
            try: sent=os.write(fd,view[:65536])
            except BlockingIOError: continue
            if not sent: raise OSError('WORKER_WRITE_FAILED')
            view=view[sent:]

    def fill(self, deadline):
        fd=self.process.stdout.fileno()
        while True:
            self.wait(fd,deadline)
            try: chunk=os.read(fd,65536)
            except BlockingIOError: continue
            if not chunk: raise OSError('WORKER_EOF')
            self.buffer.extend(chunk)
            return

    def line(self, deadline):
        start=0
        while True:
            end=self.buffer.find(b'\n',start)
            if end>=0:
                result=bytes(self.buffer[:end]); del self.buffer[:end+1]
                return result
            start=len(self.buffer)
            self.fill(deadline)

    def read(self, size, deadline):
        while len(self.buffer)<size: self.fill(deadline)
        result=bytes(self.buffer[:size]); del self.buffer[:size]
        return result


class InventoryWorkers:
    def __init__(self, repo, tokenizer):
        self.repo=repo; self.tokenizer=tokenizer
        self.git_worker=None; self.php_worker=None
        self.stats={'git_worker_starts':0,'php_worker_starts':0,'git_batch_reads':0,'php_worker_requests':0,'fallback_reads':0,'fallback_extractions':0}

    def close(self):
        for worker in (self.git_worker,self.php_worker):
            if worker is not None: worker.close()
        self.git_worker=self.php_worker=None

    def blob(self, oid):
        try:
            if self.git_worker is None:
                self.git_worker=FramedProcess(['git','-C',str(self.repo),'cat-file','--batch'])
                self.stats['git_worker_starts']+=1
            worker=self.git_worker; deadline=worker.deadline(120)
            worker.send(oid.encode()+b'\n',deadline)
            header=worker.line(deadline).split()
            if len(header)!=3 or header[0]!=oid.encode() or header[1]!=b'blob' or not header[2].isdigit():
                raise ValueError('INVALID_GIT_BATCH_HEADER')
            body=worker.read(int(header[2]),deadline)
            if worker.read(1,deadline)!=b'\n': raise ValueError('INVALID_GIT_BATCH_TRAILER')
            self.stats['git_batch_reads']+=1
            return body
        except (OSError,ValueError,subprocess.SubprocessError):
            if self.git_worker is not None: self.git_worker.close(); self.git_worker=None
            self.stats['fallback_reads']+=1
            return subprocess.check_output(['git','-C',str(self.repo),'cat-file','blob',oid],timeout=120)

    def extract(self, body):
        try:
            if self.php_worker is None:
                self.php_worker=FramedProcess(['php',str(self.tokenizer),'--worker'],cwd=self.tokenizer.parent)
                self.stats['php_worker_starts']+=1
            worker=self.php_worker; deadline=worker.deadline()
            worker.send(str(len(body)).encode()+b'\n',deadline)
            worker.send(body,deadline)
            result=json.loads(worker.line(deadline))
            evidence=validated_evidence(result['evidence'])
            self.stats['php_worker_requests']+=1
            return evidence
        except (OSError,ValueError,KeyError,TypeError,subprocess.SubprocessError):
            if self.php_worker is not None: self.php_worker.close(); self.php_worker=None
            self.stats['fallback_extractions']+=1
            return validated_evidence(json.loads(subprocess.check_output(['php',str(self.tokenizer)],input=body,timeout=30,cwd=self.tokenizer.parent))['evidence'])


def validated_evidence(value):
    if not isinstance(value,list) or any(not isinstance(v,dict) or not {'operation','edge','line','literal','resolution'} <= v.keys() for v in value):
        raise ValueError('INVALID_EVIDENCE')
    return value


def inventory(repo, commit, extract=None, cache_dir=None, progress=None, paths=None):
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
    tokenizer=Path(__file__).resolve().with_name('architecture_source_tokens.php')
    workers=InventoryWorkers(repo,tokenizer)
    if extract is None: extract=workers.extract
    cache, files, gaps = {}, [], []
    entries = [e for e in git('ls-tree','-rz',commit,'--','wp-content/plugins','wp-content/mu-plugins').split(b'\0') if e and e.lower().endswith(b'.php')]
    # A focused consumer shares the same immutable extraction/cache engine.
    # An explicit empty scope is not equivalent to repository-wide coverage.
    scope = None
    if paths is not None:
        scope = sorted(set(paths))
        if not scope or any(not isinstance(p,str) or not p.lower().endswith('.php') for p in scope):
            raise ValueError('INVALID_FOCUSED_SCOPE')
        available = {e.decode().split('\t',1)[1]:e for e in entries}
        missing = sorted(set(scope)-available.keys())
        gaps.extend({'path':p,'reason':'FOCUSED_SOURCE_NOT_FOUND'} for p in missing)
        entries = [available[p] for p in scope if p in available]
    hits = 0
    try:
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
                            validated_evidence(value)
                            cache[oid] = value; hits += 1
                        except (ValueError,OSError): pass
                    if oid not in cache:
                        cache[oid] = validated_evidence(extract(workers.blob(oid)))
                        if cached is not None:
                            with tempfile.NamedTemporaryFile(mode='w',dir=cache_dir,delete=False) as tmp:
                                json.dump(cache[oid],tmp); name=tmp.name
                            os.replace(name,cached)
                files.append({'path':path,'blob':oid,'placement':placement,'observations':cache[oid]})
            except (subprocess.SubprocessError,ValueError,KeyError,OSError) as exc:
                gaps.append({'path':path,'reason':type(exc).__name__})
            if progress and (index == len(entries) or index % 100 == 0):
                progress({'processed':index,'total':len(entries),'files':len(files),'gaps':len(gaps),'cache_hits':hits})
    finally:
        workers.close()
    result={'contract':'mad4b.architecture.source-inventory.v1','source_commit':commit,'files':files,'gaps':gaps,'unique_blobs':len(cache),'persistent_cache_hits':hits,'worker_stats':workers.stats,'ownership_certified':False,'runtime_certified':False}
    if scope is not None:
        result.update(scope='focused',requested_paths=scope,repository_coverage_complete=False)
    return result

if __name__ == '__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--repo',required=True,type=Path)
    parser.add_argument('--commit',required=True)
    args=parser.parse_args()
    result=inventory(args.repo,args.commit)
    print(json.dumps(result,ensure_ascii=True))
    raise SystemExit(bool(result['gaps']))
