import importlib.util
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_swap_fence.py'

class RegistrySwapFenceTests(unittest.TestCase):
    def test_exclusive_swap_waits_for_worker_shared_fence(self):
        code='''import importlib.util,subprocess,sys,time
from pathlib import Path
s=importlib.util.spec_from_file_location('fence',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
path=Path(sys.argv[2])
child='''+repr('''import importlib.util,sys
from pathlib import Path
s=importlib.util.spec_from_file_location('fence',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with m.fence(Path(sys.argv[2]),exclusive=True):print('ACQUIRED',flush=True)
''')+'''
with m.fence(path):
 p=subprocess.Popen([sys.executable,'-I','-c',child,sys.argv[1],str(path)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
 time.sleep(.2)
 assert p.poll() is None,'exclusive acquired while shared active'
output,err=p.communicate(timeout=5)
assert p.returncode==0,err
assert output.strip()=='ACQUIRED'
print('FENCE_ORDER_PASS')
'''
        with tempfile.TemporaryDirectory() as td:
            path=Path(td)/'registry.lock'
            # The fence requires a root-owned private parent.
            result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(path)],capture_output=True,text=True,timeout=15)
            self.assertEqual(result.returncode,0,result.stderr)
            self.assertIn('FENCE_ORDER_PASS',result.stdout)

    def test_rejects_untrusted_parent(self):
        with tempfile.TemporaryDirectory() as td:
            path=Path(td)/'registry.lock'
            path.parent.chmod(0o777)
            spec=importlib.util.spec_from_file_location('registry_fence_test',SOURCE)
            module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
            with self.assertRaisesRegex(RuntimeError,'REGISTRY_LOCK_DIRECTORY_UNTRUSTED'):
                with module.fence(path):pass

if __name__=='__main__':unittest.main()

class RegistryFencedSessionTests(unittest.TestCase):
    def test_session_holds_shared_fence_through_callback(self):
        code='''import importlib.util,os,subprocess,sys,time
from pathlib import Path
s=importlib.util.spec_from_file_location('session',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
lock=Path(sys.argv[3]);child='''+repr('''import importlib.util,sys
from pathlib import Path
s=importlib.util.spec_from_file_location('fence',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with m.fence(Path(sys.argv[2]),exclusive=True):print('SWAP_LOCK_ACQUIRED',flush=True)
''')+'''
with m.fenced_session(Path(sys.argv[2]),lock) as (session,provider):
 assert session.verify_active()
 p=subprocess.Popen([sys.executable,'-I','-c',child,sys.argv[4],str(lock)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
 time.sleep(.15)
 assert p.poll() is None,'swap entered during worker session'
output,err=p.communicate(timeout=5)
assert p.returncode==0,err
assert output.strip()=='SWAP_LOCK_ACQUIRED'
assert session.fd is None
print('FENCED_SESSION_PASS')
'''
        root=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
        session_source=SOURCE.with_name('registry_pinned_import.py')
        with tempfile.TemporaryDirectory() as td:
            result=subprocess.run([sys.executable,'-I','-c',code,str(session_source),str(root),str(Path(td)/'registry.lock'),str(SOURCE)],capture_output=True,text=True,timeout=20)
            self.assertEqual(result.returncode,0,result.stderr)
            self.assertIn('FENCED_SESSION_PASS',result.stdout)

class RegistryFenceNamespaceTests(unittest.TestCase):
    def test_parent_exchange_while_waiting_rejected(self):
        code='''import importlib.util,os,subprocess,sys,time
from pathlib import Path
s=importlib.util.spec_from_file_location('fence',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
base=Path(sys.argv[2]);active=base/'active';active.mkdir(mode=0o700);path=active/'registry.lock'
child='''+repr('''import importlib.util,sys
from pathlib import Path
s=importlib.util.spec_from_file_location('fence',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
try:
 with m.fence(Path(sys.argv[2])):raise AssertionError('entered exchanged namespace')
except RuntimeError as exc:
 assert str(exc)=='REGISTRY_LOCK_PATH_REPLACED',str(exc)
 print('REPLACEMENT_REJECTED',flush=True)
''')+'''
with m.fence(path,exclusive=True):
 p=subprocess.Popen([sys.executable,'-I','-c',child,sys.argv[1],str(path)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
 time.sleep(.25)
 assert p.poll() is None
 os.rename(active,base/'old')
 active.mkdir(mode=0o700)
output,err=p.communicate(timeout=5)
assert p.returncode==0,err
assert 'REPLACEMENT_REJECTED' in output
print('PARENT_RACE_PASS')
'''
        with tempfile.TemporaryDirectory() as td:
            result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),td],capture_output=True,text=True,timeout=15)
            self.assertEqual(result.returncode,0,result.stderr)
            self.assertIn('PARENT_RACE_PASS',result.stdout)

class RegistryFenceMutualExclusionTests(unittest.TestCase):
    def test_shared_worker_waits_for_exclusive_swap(self):
        code='''import importlib.util,subprocess,sys,time
from pathlib import Path
s=importlib.util.spec_from_file_location('fence',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
path=Path(sys.argv[2])
child='''+repr('''import importlib.util,sys
from pathlib import Path
s=importlib.util.spec_from_file_location('fence',sys.argv[1]);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with m.fence(Path(sys.argv[2])):print('WORKER_ACQUIRED',flush=True)
''')+'''
with m.fence(path,exclusive=True):
 p=subprocess.Popen([sys.executable,'-I','-c',child,sys.argv[1],str(path)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
 time.sleep(.2)
 assert p.poll() is None,'worker entered during exclusive swap'
output,err=p.communicate(timeout=5)
assert p.returncode==0,err
assert output.strip()=='WORKER_ACQUIRED'
print('EXCLUSIVE_BLOCKS_WORKER_PASS')
'''
        with tempfile.TemporaryDirectory() as td:
            result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(Path(td)/'registry.lock')],capture_output=True,text=True,timeout=15)
            self.assertEqual(result.returncode,0,result.stderr)
            self.assertIn('EXCLUSIVE_BLOCKS_WORKER_PASS',result.stdout)
