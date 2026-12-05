import importlib.util
import json
import subprocess
import sys
from pathlib import Path
import unittest
from unittest.mock import patch

SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_grant_preclaim_subprocess.py'
spec=importlib.util.spec_from_file_location('registry_grant_preclaim_test',SOURCE)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class GrantPreclaimSubprocessTests(unittest.TestCase):
    def test_invalid_job_rejected_before_registry_import(self):
        with patch.object(m.importlib.util,'spec_from_file_location',side_effect=AssertionError('REGISTRY_IMPORTED')):
            self.assertFalse(m.verify(Path('/root'),Path('/lock'),Path('/plans'),Path('/release-plans'),Path('/grants'),'invalid','b'*64))

    def test_invalid_command_digest_rejected_before_registry_import(self):
        with patch.object(m.importlib.util,'spec_from_file_location',side_effect=AssertionError('REGISTRY_IMPORTED')):
            self.assertFalse(m.verify(Path('/root'),Path('/lock'),Path('/plans'),Path('/release-plans'),Path('/grants'),'a'*32,'not-a-sha'))

class WorkerGrantBridgeTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        worker=SOURCE.with_name('claimed-job-worker-private-v5-hostreadiness.py')
        spec=importlib.util.spec_from_file_location('grant_worker_bridge_test',worker)
        cls.worker=importlib.util.module_from_spec(spec);spec.loader.exec_module(cls.worker)

    def test_signed_grant_approved_only_on_exact_true_response(self):
        from types import SimpleNamespace
        import json
        worker=self.worker
        job='a'*32;digest='b'*64
        with patch.object(worker,'DYNAMIC_GRANT_HELPER',SOURCE),patch.object(worker,'DYNAMIC_RELEASE_GRANTS',Path('/tmp')):
            with patch.object(Path,'is_file',return_value=True):
                for payload,expected in [({'approved':True},True),({'approved':False},False),({'approved':1},False),({'approved':True,'extra':True},False)]:
                    with self.subTest(payload=payload),patch.object(worker.subprocess,'run',return_value=SimpleNamespace(returncode=0,stdout=json.dumps(payload))) as run:
                        self.assertEqual(worker.dynamic_release_grant_ready(job,digest),expected)
                        args=run.call_args.args[0]
                        self.assertEqual(args[-2:],[job,digest])
                        self.assertIn('-I',args)

    def test_missing_grant_helper_never_starts_subprocess(self):
        worker=self.worker
        with patch.object(worker,'DYNAMIC_GRANT_HELPER',Path('/absent/grant-helper')):
            with patch.object(Path,'is_file',return_value=True),patch.object(worker.subprocess,'run',side_effect=AssertionError('SUBPROCESS_STARTED')):
                self.assertFalse(worker.dynamic_release_grant_ready('a'*32,'b'*64))

class LiveRegistryGrantNegativeIntegrationTests(unittest.TestCase):
    """Read-only subprocess check; no Broker Job, Grant or reservation is created."""
    ENROLLED=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
    PLANS=Path('/var/lib/mad4b/dynamic-operation-registry/plans')
    LOCK=Path('/var/lib/mad4b/dynamic-operation-registry/swap.lock')
    RELEASE_PLANS=Path('/var/lib/mad4b/company-code-release/plans')
    GRANTS=Path('/var/lib/mad4b/company-code-release/grants')

    @unittest.skipUnless(ENROLLED.is_dir() and PLANS.is_dir(), 'VPS enrolled Registry not mounted')
    def test_missing_exact_signed_grant_denied_in_real_fenced_interpreter(self):
        job='f'*32
        self.assertFalse((self.GRANTS/(job+'.json')).exists())
        proc=subprocess.run([sys.executable,'-I',str(SOURCE),str(self.ENROLLED),
            str(self.LOCK),str(self.PLANS),str(self.RELEASE_PLANS),str(self.GRANTS),
            job,'a'*64],capture_output=True,text=True,timeout=30)
        self.assertEqual(proc.returncode,0,proc.stderr)
        self.assertEqual(json.loads(proc.stdout),{'approved':False})
