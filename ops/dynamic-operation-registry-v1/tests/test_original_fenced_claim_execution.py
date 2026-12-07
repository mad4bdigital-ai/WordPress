import importlib.util
import json
from pathlib import Path
from types import SimpleNamespace
import unittest
from unittest.mock import patch

SOURCE=Path(__file__).resolve().parents[1]/'integrations/claimed-job-worker-private-v5-hostreadiness.py'
HELPER=SOURCE.with_name('registry_claimed_execution_subprocess.py')

class OriginalFencedClaimTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        spec=importlib.util.spec_from_file_location('original_claim_candidate',SOURCE)
        cls.worker=importlib.util.module_from_spec(spec)
        spec.loader.exec_module(cls.worker)

    def test_missing_helper_blocks_before_original_read(self):
        with patch.object(self.worker,'DYNAMIC_EXECUTION_HELPER',Path('/missing/claimed-helper')):
            with patch.object(self.worker,'cli_json',side_effect=AssertionError('ORIGINAL_READ_CALLED')):
                with self.assertRaisesRegex(RuntimeError,'DYNAMIC_FENCED_EXECUTION_HELPER_MISSING'):
                    self.worker.dynamic_execute_original_claimed('a'*32,1)

    def test_original_claim_passed_to_fenced_helper(self):
        job='a'*32
        original={'job':{'job_id':job,'canonical_origin':'central'},'claim':{'job_id':job}}
        output={'state':'HOST_EXECUTED_PENDING_INDEPENDENT_ORIGINAL_313','original_313_certified':False}
        with patch.object(self.worker,'DYNAMIC_EXECUTION_HELPER',HELPER),patch.object(self.worker,'cli_json',return_value=original):
            with patch.object(self.worker.subprocess,'run',return_value=SimpleNamespace(returncode=0,stdout=json.dumps(output))) as run:
                self.assertEqual(self.worker.dynamic_execute_original_claimed(job,1),output)
                self.assertEqual(json.loads(run.call_args.kwargs['input'])['job']['origin'],'central')

    def test_execution_failure_never_retries(self):
        job='b'*32
        original={'job':{'job_id':job},'claim':{'job_id':job}}
        with patch.object(self.worker,'DYNAMIC_EXECUTION_HELPER',HELPER),patch.object(self.worker,'cli_json',return_value=original):
            with patch.object(self.worker.subprocess,'run',return_value=SimpleNamespace(returncode=1,stdout='')) as run:
                with self.assertRaisesRegex(RuntimeError,'UNCERTAIN_RECONCILE_RECEIPT'):
                    self.worker.dynamic_execute_original_claimed(job,1)
                self.assertEqual(run.call_count,1)

    def test_claim_helper_redirects_provider_stdout_to_stderr(self):
        import contextlib
        import io
        from types import SimpleNamespace
        spec=importlib.util.spec_from_file_location('claim_stdout_isolation',HELPER)
        helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
        class Session:
            def verify_active(self):pass
        class Fence:
            def __enter__(self):
                def provider(job,claim):
                    print('provider diagnostic')
                    return {'state':'complete'}
                return Session(),(None,None,provider)
            def __exit__(self,*args):pass
        fake=SimpleNamespace(fenced_session=lambda root,lock:Fence())
        stdout,stderr=io.StringIO(),io.StringIO()
        with patch.object(helper,'enforce_lock_namespace'),patch.object(helper.importlib.util,'module_from_spec',return_value=fake),patch.object(helper.importlib.util,'spec_from_file_location',return_value=SimpleNamespace(loader=SimpleNamespace(exec_module=lambda module:None))):
            with contextlib.redirect_stdout(stdout),contextlib.redirect_stderr(stderr):
                self.assertEqual(helper.execute(Path('/fake'),Path('/fake.lock'),{},{}),{'state':'complete'})
        self.assertEqual(stdout.getvalue(),'')
        self.assertIn('provider diagnostic',stderr.getvalue())

    def test_digest_helper_redirects_provider_stdout_to_stderr(self):
        import contextlib
        import io
        digest_helper=SOURCE.with_name('registry_digest_subprocess.py')
        spec=importlib.util.spec_from_file_location('digest_stdout_isolation',digest_helper)
        helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
        class Session:
            def run_checked(self,fn,*args):return fn(*args)
        class Fence:
            def __enter__(self):
                def provider(index,store):
                    print('digest provider diagnostic')
                    return {'a'*64:'company.code.release'}
                return Session(),(object(),provider,None)
            def __exit__(self,*args):pass
        fake=SimpleNamespace(fenced_session=lambda root,lock:Fence())
        stdout,stderr=io.StringIO(),io.StringIO()
        with patch.object(helper,'enforce_lock_namespace'),patch.object(helper.importlib.util,'module_from_spec',return_value=fake),patch.object(helper.importlib.util,'spec_from_file_location',return_value=SimpleNamespace(loader=SimpleNamespace(exec_module=lambda module:None))):
            with contextlib.redirect_stdout(stdout),contextlib.redirect_stderr(stderr):
                self.assertEqual(helper.discover(Path('/fake'),Path('/plans'),Path('/lock')),{'a'*64:'company.code.release'})
        self.assertEqual(stdout.getvalue(),'')
        self.assertIn('digest provider diagnostic',stderr.getvalue())
