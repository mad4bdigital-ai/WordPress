import importlib.util
from pathlib import Path
import shutil
import tempfile
import unittest

BASE=Path(__file__).resolve().parents[1]/'integrations'
spec=importlib.util.spec_from_file_location('registry_worker_bundle_preflight_test',BASE/'registry_worker_bundle_preflight.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistryWorkerBundlePreflightTests(unittest.TestCase):
    def test_candidate_inventory_contains_worker_and_all_fenced_helpers(self):
        report=m.preflight()
        self.assertEqual(len(report['files']),9)
        self.assertTrue(report['ready_for_candidate_qualification'])

    def test_missing_helper_denied(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (m.WORKER,*m.HELPERS,*m.DEPENDENCIES,m.GUARD):
                shutil.copy2(BASE/name,target/name)
            (target/m.HELPERS[2]).unlink()
            with self.assertRaisesRegex(RuntimeError,'FILE_MISSING_OR_LINKED'):
                m.preflight(target)

    def test_modified_worker_denied_by_guard(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (m.WORKER,*m.HELPERS,*m.DEPENDENCIES,m.GUARD):
                shutil.copy2(BASE/name,target/name)
            with (target/m.WORKER).open('a') as f:f.write('\n# modified after qualification\n')
            with self.assertRaisesRegex(RuntimeError,'GUARD_DIGEST_MISMATCH'):
                m.preflight(target)
