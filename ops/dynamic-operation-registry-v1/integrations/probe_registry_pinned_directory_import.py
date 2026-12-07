#!/usr/bin/env python3
"""Demonstrate stable Python module imports through a pinned directory fd."""
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile

BASE=Path(__file__).with_name('rehearse_registry_directory_exchange.py')
spec=importlib.util.spec_from_file_location('pinned_directory_exchange_base',BASE)
base=importlib.util.module_from_spec(spec);spec.loader.exec_module(base)

def probe():
    with tempfile.TemporaryDirectory(prefix='mad4b-registry-pinned-import-') as td:
        root=Path(td);active=root/'enrolled';staged=root/'candidate'
        active.mkdir();staged.mkdir()
        for folder,version in ((active,'old'),(staged,'new')):
            for name in ('registry.py','worker_adapter.py'):
                (folder/name).write_text('VERSION='+repr(version)+'\n')
        script='''import json,os,sys
fd=os.open(sys.argv[1],os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
sys.path.insert(0,'/proc/self/fd/'+str(fd))
import registry
print('READY',flush=True)
if sys.stdin.readline().strip()!='GO':raise SystemExit(2)
import worker_adapter
print(json.dumps({'registry':registry.VERSION,'worker_adapter':worker_adapter.VERSION}),flush=True)
'''
        process=subprocess.Popen([sys.executable,'-I','-c',script,str(active)],
            stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
        try:
            if process.stdout.readline().strip()!='READY':
                raise ValueError('PINNED_READER_START_FAILED')
            base.exchange(active,staged)
            process.stdin.write('GO\n');process.stdin.flush()
            line=process.stdout.readline()
            process.wait(timeout=10)
            if process.returncode:raise ValueError('PINNED_READER_FAILED:'+process.stderr.read())
            observed=json.loads(line)
            if observed!={'registry':'old','worker_adapter':'old'}:
                raise ValueError('PINNED_READER_MIXED_VERSION:'+repr(observed))
        finally:
            if process.poll() is None:process.kill();process.wait()
            for stream in (process.stdin, process.stdout, process.stderr):
                if stream is not None:stream.close()
    return {'state':'PINNED_DIRECTORY_IMPORT_ISOLATION_PASSED',
            'registry_version':observed['registry'],
            'worker_adapter_version':observed['worker_adapter'],
            'production_worker_integrated':False,
            'live_mutated':False,'deployment_authorized':False}

if __name__=='__main__':print(json.dumps(probe(),sort_keys=True))
