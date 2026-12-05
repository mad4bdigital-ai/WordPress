import importlib.util
import os
from pathlib import Path
import subprocess
import sys
import unittest

SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_pinned_import.py'
ROOT=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')

class PinnedImportTests(unittest.TestCase):
    def test_load_real_enrolled_graph_in_fresh_interpreter(self):
        code='''import importlib.util,json,os,sys
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
index,digest,execute,fd=m.load(Path(sys.argv[2]))
print(json.dumps({'providers':len(index.manifests),'fd_open':os.fstat(fd).st_ino>0,'digest':callable(digest),'execute':callable(execute)}))
os.close(fd)
'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('"providers": 6',result.stdout)

    def test_preloaded_registry_namespace_denied_without_mutation(self):
        code='''import importlib.util,sys,types
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
prior=types.ModuleType('registry');sys.modules['registry']=prior
try:m.load(Path(sys.argv[2]))
except ValueError as exc:
 assert str(exc)=='REGISTRY_MODULE_NAMESPACE_OCCUPIED'
 assert sys.modules['registry'] is prior
 print('PASS')
else:raise AssertionError('namespace not denied')
'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('PASS',result.stdout)

if __name__=='__main__':unittest.main()
