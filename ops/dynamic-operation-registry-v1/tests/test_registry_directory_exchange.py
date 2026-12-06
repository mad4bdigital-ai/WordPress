import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/rehearse_registry_directory_exchange.py'
spec=importlib.util.spec_from_file_location('registry_exchange_test',SCRIPT)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistryDirectoryExchangeTests(unittest.TestCase):
    def test_atomic_exchange_and_rollback_in_isolation(self):
        result=m.rehearse()
        self.assertTrue(result['exchange_and_rollback_verified'])
        self.assertFalse(result['reader_lifecycle_compatibility_verified'])
        self.assertFalse(result['live_mutated'])

    def test_exchange_failure_is_not_silenced(self):
        with tempfile.TemporaryDirectory() as td:
            with self.assertRaises(OSError):
                m.exchange(Path(td)/'missing-a',Path(td)/'missing-b')

    def test_unqualified_candidate_denied(self):
        with patch.object(m.qualifier,'qualify',side_effect=ValueError('SOURCE_NOT_COMMITTED')):
            with self.assertRaisesRegex(ValueError,'SOURCE_NOT_COMMITTED'):
                m.rehearse()

if __name__=='__main__':unittest.main()

class RegistryExchangeFenceIntegrationTests(unittest.TestCase):
    def test_shared_worker_fence_blocks_exclusive_publisher_until_worker_exits(self):
        import threading
        import time
        with tempfile.TemporaryDirectory() as td:
            lock=Path(td)/'registry-swap.lock'
            worker_entered=threading.Event();release_worker=threading.Event()
            publisher_attempted=threading.Event();publisher_entered=threading.Event()
            errors=[]
            def worker():
                try:
                    with m.fence_module.fence(lock,exclusive=False):
                        worker_entered.set()
                        if not release_worker.wait(5):raise AssertionError('worker_release_timeout')
                except BaseException as exc:errors.append(exc)
            def publisher():
                try:
                    publisher_attempted.set()
                    with m.fence_module.fence(lock,exclusive=True):publisher_entered.set()
                except BaseException as exc:errors.append(exc)
            wt=threading.Thread(target=worker);wt.start()
            self.assertTrue(worker_entered.wait(2))
            pt=threading.Thread(target=publisher);pt.start()
            self.assertTrue(publisher_attempted.wait(2))
            time.sleep(0.15)
            self.assertFalse(publisher_entered.is_set(),'publisher passed active worker fence')
            release_worker.set();wt.join(3);pt.join(3)
            self.assertFalse(wt.is_alive());self.assertFalse(pt.is_alive())
            self.assertTrue(publisher_entered.is_set())
            self.assertEqual(errors,[])

    def test_sigkill_worker_releases_shared_fence_for_publisher(self):
        import subprocess,sys,time
        with tempfile.TemporaryDirectory() as td:
            lock=Path(td)/'registry-swap.lock'
            code="""import importlib.util,os,signal,sys,time
from pathlib import Path
p=Path(sys.argv[1]);s=importlib.util.spec_from_file_location('worker_fence_crash',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with m.fence(Path(sys.argv[2]),exclusive=False):
 print('WORKER_LOCKED',flush=True)
 os.kill(os.getpid(),signal.SIGKILL)
"""
            script=Path(m.__file__).with_name('registry_swap_fence.py')
            worker=subprocess.Popen([sys.executable,'-I','-c',code,str(script),str(lock)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
            self.assertEqual(worker.stdout.readline().strip(),'WORKER_LOCKED')
            self.assertEqual(worker.wait(timeout=3),-9)
            worker.communicate(timeout=2)
            with m.fence_module.fence(lock,exclusive=True):
                self.assertTrue(lock.exists())

    def test_sigkill_publisher_after_exchange_allows_fenced_recovery(self):
        import subprocess,sys
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);active=root/'active';candidate=root/'candidate'
            active.mkdir();candidate.mkdir()
            (active/'generation').write_text('old');(candidate/'generation').write_text('new')
            lock=root/'registry-swap.lock';script=Path(m.__file__).with_name('rehearse_registry_directory_exchange.py')
            code="""import importlib.util,os,signal,sys
from pathlib import Path
base=Path(sys.argv[1]);spec=importlib.util.spec_from_file_location('publisher_crash',base)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
with m.fence_module.fence(Path(sys.argv[2]),exclusive=True):
 m.exchange(Path(sys.argv[3]),Path(sys.argv[4]))
 print('EXCHANGED',flush=True)
 os.kill(os.getpid(),signal.SIGKILL)
"""
            proc=subprocess.Popen([sys.executable,'-I','-c',code,str(script),str(lock),str(active),str(candidate)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
            self.assertEqual(proc.stdout.readline().strip(),'EXCHANGED')
            self.assertEqual(proc.wait(timeout=3),-9);proc.communicate(timeout=2)
            self.assertEqual((active/'generation').read_text(),'new')
            self.assertEqual((candidate/'generation').read_text(),'old')
            # Recovery is serialized with workers/publishers by the same fence.
            with m.fence_module.fence(lock,exclusive=True):
                m.exchange(active,candidate)
                self.assertEqual((active/'generation').read_text(),'old')
                self.assertEqual((candidate/'generation').read_text(),'new')

    def test_rehearsal_uses_exclusive_fence_for_swap_and_rollback(self):
        from contextlib import contextmanager
        observed=[]
        original=m.exchange
        @contextmanager
        def tracked(path,exclusive=False):
            self.assertTrue(exclusive)
            observed.append(('enter',Path(path).name))
            yield
            observed.append(('exit',Path(path).name))
        def guarded_exchange(first,second):
            self.assertTrue(observed and observed[-1][0]=='enter',observed)
            return original(first,second)
        with patch.object(m.fence_module,'fence',tracked),patch.object(m,'exchange',guarded_exchange):
            result=m.rehearse()
        self.assertEqual(result['state'],'ISOLATED_DIRECTORY_EXCHANGE_REHEARSAL_PASSED')
        self.assertEqual(observed,[('enter','registry-swap.lock'),('exit','registry-swap.lock')])

    def test_failed_candidate_verification_rolls_back_inside_same_fence(self):
        from contextlib import contextmanager
        events=[]
        original=m.exchange
        @contextmanager
        def tracked(path,exclusive=False):
            events.append('locked')
            try:yield
            finally:events.append('unlocked')
        def corrupting_exchange(first,second):
            events.append('exchange')
            original(first,second)
            if events.count('exchange')==1:
                (first/'registry.py').write_bytes(b'bad candidate')
        with patch.object(m.fence_module,'fence',tracked),patch.object(m,'exchange',corrupting_exchange):
            with self.assertRaisesRegex(ValueError,'EXCHANGED_COMPONENT_MISMATCH'):
                m.rehearse()
        self.assertEqual(events,['locked','exchange','exchange','unlocked'])
