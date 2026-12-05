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
