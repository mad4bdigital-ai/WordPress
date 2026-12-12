#!/usr/bin/env python3
"""Independent local source-verification negative and positive contracts."""
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import zipfile

sys.dont_write_bytecode = True
HERE = Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location('local_verifier', HERE/'verify-local-control-plane-candidate.py')
v = importlib.util.module_from_spec(spec)
spec.loader.exec_module(v)
BUILDER = HERE.parent/v.PLUGIN/'tests/build-deterministic-control-plane-package.py'

with tempfile.TemporaryDirectory(prefix='mad4b-local-verify-') as td:
    base = Path(td)
    repo = base/'repo'
    repo.mkdir()
    def git(*args):
        return subprocess.check_output(['git','-C',str(repo),*args],stderr=subprocess.DEVNULL).decode().strip()
    git('init')
    root = repo/v.PLUGIN
    root.mkdir(parents=True)
    (root/'mad4b-site-control-plane.php').write_text('<?php\n/*\n * Version: 0.4.151\n */\n')
    (root/'fixture.php').write_text('<?php echo "fixture";')
    git('add','.')
    git('-c','user.name=QA Fixture','-c','user.email=qa@localhost','commit','-m','fixture')
    sha=git('rev-parse','HEAD')
    package=base/'package.zip'
    subprocess.check_output([sys.executable,str(BUILDER),'--root',str(root),'--output-zip',str(package),'--version','0.4.151','--source-sha',sha,'--adapter-version','0.7.1','--adapter-sha','a'*64])
    def check(path=package, commit=sha, archive_sha=None, adapter_sha='a'*64):
        return v.verify(repo,commit,path,archive_sha or hashlib.sha256(path.read_bytes()).hexdigest(),'0.7.1',adapter_sha)
    def reject(label, fn, reason):
        try:
            fn()
        except ValueError as exc:
            assert reason in str(exc), (label,str(exc))
            print('PASS',label)
        else:
            raise AssertionError(label+' unexpectedly accepted')
    report=check()
    assert report['matched_files']==2 and report['source_verified'] and not report['authorizing'] and not report['deployment_authorized'] and not report['release_certified']
    print('PASS exact commit and package, no authority conferred')
    reject('wrong archive digest',lambda:check(archive_sha='f'*64),'archive_sha256_mismatch')
    reject('malformed commit',lambda:check(commit='HEAD'),'exact_commit_required')
    reject('wrong adapter identity',lambda:check(adapter_sha='b'*64),'provenance_mismatch')
    def alter(name, fn, remove=False):
        dst=base/(name+'.zip')
        with zipfile.ZipFile(package) as src, zipfile.ZipFile(dst,'w') as out:
            for info in src.infolist():
                data=src.read(info)
                if info.filename.endswith('/fixture.php'):
                    if remove:
                        continue
                    data=fn(data)
                out.writestr(info,data)
        return dst
    bad=alter('tampered',lambda data:data+b'\n// modified')
    reject('modified source even with recomputed archive digest',lambda:check(bad),'git_blob_mismatch')
    missing=alter('missing',lambda data:data,remove=True)
    reject('missing shipping file',lambda:check(missing),'archive_inventory_mismatch')
    badprov=base/'badprov.zip'
    with zipfile.ZipFile(package) as src, zipfile.ZipFile(badprov,'w') as out:
        for info in src.infolist():
            data=src.read(info)
            if info.filename.endswith(v.PROVENANCE):
                obj=json.loads(data)
                obj['source_commit_sha']='b'*40
                data=json.dumps(obj).encode()
            out.writestr(info,data)
    reject('false provenance',lambda:check(badprov),'provenance_mismatch')
    print('7/7 PASS')
