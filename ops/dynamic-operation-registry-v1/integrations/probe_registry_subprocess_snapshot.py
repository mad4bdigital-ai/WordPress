#!/usr/bin/env python3
"""Rehearse isolated worker module graph pinned to one directory inode."""
import importlib.util
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

BASE=Path(__file__).with_name('rehearse_registry_directory_exchange.py')
spec=importlib.util.spec_from_file_location('registry_snapshot_exchange_base',BASE)
base=importlib.util.module_from_spec(spec);spec.loader.exec_module(base)

CHILD='''import json,os,sys
fd=int(sys.argv[1]);p='/proc/self/fd/'+str(fd)
sys.path.insert(0,p)
import registry
print('READY',flush=True)
if sys.stdin.readline().strip()!='GO':raise SystemExit(3)
import admission,worker_adapter
from pathlib import Path
names=('registry','admission','worker_adapter')
modules={name:sys.modules[name] for name in names}
print(json.dumps({'paths':{name:str(Path(mod.__file__).resolve()) for name,mod in modules.items()},
  'registry_identity':modules['admission'].registry is registry and modules['worker_adapter'].registry is registry,
  'admission_identity':modules['worker_adapter'].admission is admission,
  'inode':os.fstat(fd).st_ino}),flush=True)
'''

def probe(source=base.qualifier.parity.SOURCE,installed=base.qualifier.parity.INSTALLED):
    with tempfile.TemporaryDirectory(prefix='mad4b-registry-snapshot-') as td:
        root=Path(td);active=root/'enrolled';staged=root/'candidate'
        shutil.copytree(installed,active,symlinks=True)
        shutil.copytree(installed,staged,symlinks=True)
        for name in base.qualifier.parity.COMPONENTS:
            shutil.copyfile(source/name,staged/name)
        fd=os.open(active,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
        old_inode=os.fstat(fd).st_ino
        process=None
        try:
            process=subprocess.Popen([sys.executable,'-I','-c',CHILD,str(fd)],pass_fds=(fd,),
                stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
            if process.stdout.readline().strip()!='READY':
                raise ValueError('SNAPSHOT_WORKER_START_FAILED:'+process.stderr.read())
            base.exchange(active,staged)
            process.stdin.write('GO\n');process.stdin.flush()
            line=process.stdout.readline();process.wait(timeout=15)
            if process.returncode:raise ValueError('SNAPSHOT_WORKER_IMPORT_FAILED:'+process.stderr.read())
            result=json.loads(line)
            if not result['registry_identity'] or not result['admission_identity']:
                raise ValueError('SNAPSHOT_MODULE_GRAPH_INCONSISTENT')
            if result['inode']!=old_inode:raise ValueError('SNAPSHOT_INODE_CHANGED')
            old_resolved=str(staged.resolve())
            if any(not path.startswith(old_resolved+'/') for path in result['paths'].values()):
                raise ValueError('SNAPSHOT_MODULE_LOADED_FROM_NEW_VERSION')
        finally:
            if process is not None and process.poll() is None:process.kill();process.wait()
            if process is not None:
                for stream in (process.stdin, process.stdout, process.stderr):
                    if stream is not None:stream.close()
            os.close(fd)
    return {'state':'ISOLATED_WORKER_MODULE_GRAPH_SNAPSHOT_PASS',
        'module_count':3,'module_graph_consistent':True,
        'pinned_inode_unchanged':True,'live_worker_integrated':False,
        'live_mutated':False,'deployment_authorized':False}

if __name__=='__main__':print(json.dumps(probe(),sort_keys=True))
