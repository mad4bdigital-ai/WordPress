#!/usr/bin/env python3
"""Deterministic isolated reproduction of mixed Python module versions on exchange."""
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile

BASE=Path(__file__).with_name('rehearse_registry_directory_exchange.py')
spec=importlib.util.spec_from_file_location('registry_import_race_base',BASE)
base=importlib.util.module_from_spec(spec);spec.loader.exec_module(base)

def probe():
    with tempfile.TemporaryDirectory(prefix='mad4b-registry-import-race-') as td:
        root=Path(td);active=root/'enrolled';staged=root/'candidate'
        active.mkdir();staged.mkdir()
        for folder,version in ((active,'old'),(staged,'new')):
            (folder/'registry.py').write_text('VERSION='+repr(version)+'\n')
            (folder/'worker_adapter.py').write_text('VERSION='+repr(version)+'\n')
        # One Python process imports the old registry, then exchange occurs,
        # then it imports worker_adapter from the same path string.
        script='''import json,sys
from pathlib import Path
sys.path.insert(0,sys.argv[1]);import registry
print('READY',flush=True)
if sys.stdin.readline().strip()!='GO':raise SystemExit(2)
import worker_adapter
print(json.dumps({'registry':registry.VERSION,'worker_adapter':worker_adapter.VERSION}),flush=True)
'''
        process=subprocess.Popen([sys.executable,'-I','-c',script,str(active)],
                                 stdin=subprocess.PIPE,stdout=subprocess.PIPE,
                                 stderr=subprocess.PIPE,text=True)
        try:
            ready=process.stdout.readline().strip()
            if ready!='READY':raise ValueError('READER_START_FAILED:'+ready)
            base.exchange(active,staged)
            process.stdin.write('GO\n');process.stdin.flush()
            line=process.stdout.readline()
            process.wait(timeout=10)
            if process.returncode:raise ValueError('READER_FAILED:'+process.stderr.read())
            observed=json.loads(line)
            if observed!={'registry':'old','worker_adapter':'new'}:
                raise ValueError('EXPECTED_MIXED_VERSION_NOT_REPRODUCED:'+repr(observed))
        finally:
            if process.poll() is None:process.kill();process.wait()
            for stream in (process.stdin, process.stdout, process.stderr):
                if stream is not None:stream.close()
    return {'state':'MIXED_PYTHON_IMPORT_VERSION_RACE_REPRODUCED',
            'registry_version':observed['registry'],
            'worker_adapter_version':observed['worker_adapter'],
            'requires_worker_snapshot_or_restart_barrier':True,
            'live_mutated':False,'deployment_authorized':False}

if __name__=='__main__':print(json.dumps(probe(),sort_keys=True))
