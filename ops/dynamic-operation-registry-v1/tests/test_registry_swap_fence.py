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
