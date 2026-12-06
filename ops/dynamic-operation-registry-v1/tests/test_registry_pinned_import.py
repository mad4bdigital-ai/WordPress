import importlib.util
import os
from pathlib import Path
import subprocess
import sys
import unittest
import tempfile


SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_pinned_import.py'
ROOT=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
_spec=importlib.util.spec_from_file_location("registry_pinned_import_test_module",SOURCE)
m=importlib.util.module_from_spec(_spec);_spec.loader.exec_module(m)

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

class PinnedImportRaceTests(unittest.TestCase):
    def test_exchange_before_validation_fails_closed_and_releases_fd(self):
        code='''import importlib.util,os,shutil,sys,tempfile
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned_race',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with tempfile.TemporaryDirectory() as tmp:
 root=Path(tmp);active=root/'enrolled';staged=root/'candidate'
 shutil.copytree(sys.argv[2],active);shutil.copytree(sys.argv[2],staged)
 before=len(os.listdir('/proc/self/fd'))
 original=m.os.stat;switched=[False]
 def racing_stat(path,*args,**kwargs):
  if str(path)==str(active) and not switched[0]:
   switched[0]=True
   os.rename(active,root/'previous');os.rename(staged,active)
  return original(path,*args,**kwargs)
 m.os.stat=racing_stat
 try:
  m.load(active)
 except ValueError as exc:
  assert str(exc)=='REGISTRY_DIRECTORY_EXCHANGED_DURING_LOAD',str(exc)
 else:raise AssertionError('race not rejected')
 finally:m.os.stat=original
 assert switched[0]
 assert len(os.listdir('/proc/self/fd'))==before
 assert not any(x in sys.modules for x in ('registry','admission','worker_adapter'))
 print('RACE_DENIED_AND_CLEANED')
'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('RACE_DENIED_AND_CLEANED',result.stdout)

    def test_exchange_after_validation_fails_closed_and_releases_fd(self):
        code='''import importlib.util,os,shutil,sys,tempfile
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned_race_after',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with tempfile.TemporaryDirectory() as tmp:
 root=Path(tmp);active=root/'enrolled';staged=root/'candidate'
 shutil.copytree(sys.argv[2],active);shutil.copytree(sys.argv[2],staged)
 before=len(os.listdir('/proc/self/fd'))
 original_stat=m.os.stat;seen=[0]
 def racing_stat(path,*args,**kwargs):
  if str(path)==str(active):
   seen[0]+=1
   if seen[0]==2:
    os.rename(active,root/'previous');os.rename(staged,active)
  return original_stat(path,*args,**kwargs)
 m.os.stat=racing_stat
 try:m.load(active)
 except ValueError as exc:
  assert str(exc)=='REGISTRY_DIRECTORY_EXCHANGED_DURING_VALIDATION',str(exc)
 else:raise AssertionError('race not rejected')
 finally:m.os.stat=original_stat
 assert seen[0]>=2
 assert len(os.listdir('/proc/self/fd'))==before
 assert not any(x in sys.modules for x in ('registry','admission','worker_adapter'))
 print('POST_VALIDATION_RACE_DENIED')'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('POST_VALIDATION_RACE_DENIED',result.stdout)

class PinnedImportLifecycleTests(unittest.TestCase):
    def test_successful_load_keeps_fd_until_explicit_close(self):
        code='''import importlib.util,os,sys
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned_lifecycle',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
old=list(sys.path)
index,digest,execute,fd=m.load(Path(sys.argv[2]))
assert sys.path==old
assert os.fstat(fd).st_ino>0
assert callable(digest) and callable(execute)
assert sys.modules['worker_adapter'].registry is sys.modules['registry']
assert sys.modules['worker_adapter'].admission is sys.modules['admission']
os.close(fd)
try:os.fstat(fd)
except OSError:pass
else:raise AssertionError('fd_not_closed')
print('LIFECYCLE_PASS')
'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('LIFECYCLE_PASS',result.stdout)

class RegistrySessionTests(unittest.TestCase):
    def test_session_closes_fd_on_success_and_failure(self):
        code='''import importlib.util,os,sys
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned_session',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
session=m.RegistrySession(Path(sys.argv[2]))
with session as provider:
 fd=session.fd
 assert os.fstat(fd).st_ino>0
 assert len(provider)==3
assert session.fd is None
try:os.fstat(fd)
except OSError:pass
else:raise AssertionError('fd_leak')
try:
 with m.RegistrySession(Path(sys.argv[2])) as provider:pass
except ValueError as exc:
 assert str(exc)=='REGISTRY_MODULE_NAMESPACE_OCCUPIED'
else:raise AssertionError('reentry_not_denied')
print('SESSION_CLEANUP_PASS')
'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('SESSION_CLEANUP_PASS',result.stdout)

class RegistrySessionExceptionTests(unittest.TestCase):
    def test_exception_closes_fd_and_session_cannot_reenter(self):
        code='''import importlib.util,os,sys
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned_exception',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
session=m.RegistrySession(Path(sys.argv[2]));fd=None
try:
 with session:
  fd=session.fd
  raise RuntimeError('WORKER_FAILED')
except RuntimeError as exc:assert str(exc)=='WORKER_FAILED'
else:raise AssertionError('worker error swallowed')
assert session.fd is None and session.provider is None
try:os.fstat(fd)
except OSError:pass
else:raise AssertionError('fd leaked')
try:
 with session:pass
except RuntimeError as exc:assert str(exc)=='REGISTRY_SESSION_ALREADY_USED'
else:raise AssertionError('session reused')
print('EXCEPTION_CLEANUP_PASS')
'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('EXCEPTION_CLEANUP_PASS',result.stdout)

class RegistrySessionActiveRootTests(unittest.TestCase):
    def test_session_detects_exchange_before_worker_action(self):
        code='''import importlib.util,os,shutil,sys,tempfile
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned_active',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with tempfile.TemporaryDirectory() as tmp:
 root=Path(tmp);active=root/'enrolled';candidate=root/'candidate'
 shutil.copytree(sys.argv[2],active);shutil.copytree(sys.argv[2],candidate)
 with m.RegistrySession(active) as provider:
  session=sys.modules['pinned_active'] if 'pinned_active' in sys.modules else None
'''
        code=code.replace(" with m.RegistrySession(active) as provider:\n  session=sys.modules['pinned_active'] if 'pinned_active' in sys.modules else None",''' session=m.RegistrySession(active)
 with session as provider:
  assert session.verify_active()
  os.rename(active,root/'old');os.rename(candidate,active)
  try:session.verify_active()
  except RuntimeError as exc:assert str(exc)=='REGISTRY_ACTIVE_ROOT_EXCHANGED'
  else:raise AssertionError('exchange not denied')
 assert session.fd is None
 print('ACTIVE_ROOT_EXCHANGE_DENIED')''')
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('ACTIVE_ROOT_EXCHANGE_DENIED',result.stdout)

class RegistrySessionCheckedReadTests(unittest.TestCase):
    def test_read_callback_denied_if_registry_exchanges_during_call(self):
        code='''import importlib.util,os,shutil,sys,tempfile
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('pinned_checked',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with tempfile.TemporaryDirectory() as tmp:
 root=Path(tmp);active=root/'enrolled';candidate=root/'candidate'
 shutil.copytree(sys.argv[2],active);shutil.copytree(sys.argv[2],candidate)
 session=m.RegistrySession(active)
 with session:
  assert session.run_checked(lambda:42)==42
  def racing_read():
   os.rename(active,root/'old');os.rename(candidate,active)
   return 99
  try:session.run_checked(racing_read)
  except RuntimeError as exc:assert str(exc)=='REGISTRY_ACTIVE_ROOT_EXCHANGED'
  else:raise AssertionError('race not rejected')
 assert session.fd is None
 print('CHECKED_READ_DENIED')
'''
        result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=20)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('CHECKED_READ_DENIED',result.stdout)


class RegistryRecoveryStartupGateTests(unittest.TestCase):
 def test_worker_startup_rejects_pending_recovery_journal(self):
  with tempfile.TemporaryDirectory() as td:
   root=Path(td)/'enrolled';root.mkdir();(root.parent/'registry-recovery.json').write_text('{}')
   with self.assertRaisesRegex(RuntimeError,'RECOVERY_PENDING_WORKERS_BLOCKED'):
    m.assert_recovery_clear(root)
 def test_fenced_worker_entrypoint_recovers_interrupted_exchange_before_import(self):
  code='''import importlib.util,shutil,sys,tempfile
from pathlib import Path
source=Path(sys.argv[1]);real=Path(sys.argv[2])
def load(name,path):
 spec=importlib.util.spec_from_file_location(name,path);module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module);return module
with tempfile.TemporaryDirectory() as td:
 root=Path(td);active=root/'enrolled';candidate=root/'candidate'
 shutil.copytree(real,active);shutil.copytree(real,candidate)
 journal=load('startup_journal',source.parent/'registry_recovery_journal.py')
 exchange=load('startup_exchange',source.parent/'rehearse_registry_directory_exchange.py')
 record=root/'registry-recovery.json';journal.write_journal(record,active,candidate);exchange.exchange(active,candidate)
 pinned=load('startup_pinned',source)
 with pinned.fenced_session(active,root/'swap.lock'):
  assert (active/'registry.py').is_file()
 assert not record.exists()
 print('STARTUP_RECOVERED')
'''
  result=subprocess.run([sys.executable,'-I','-c',code,str(SOURCE),str(ROOT)],capture_output=True,text=True,timeout=30)
  self.assertEqual(result.returncode,0,result.stderr);self.assertIn('STARTUP_RECOVERED',result.stdout)
 def test_worker_startup_allows_clean_generation_without_journal(self):
  with tempfile.TemporaryDirectory() as td:
   root=Path(td)/'enrolled';root.mkdir()
   self.assertTrue(m.assert_recovery_clear(root))
