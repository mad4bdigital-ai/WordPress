import importlib.util
from pathlib import Path
import unittest

SOURCE=Path(__file__).resolve().parents[1]/'integrations/audit_worker_registry_import_ownership.py'
spec=importlib.util.spec_from_file_location('worker_import_ownership_audit',SOURCE)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class WorkerImportOwnershipTests(unittest.TestCase):
    def test_current_worker_remains_unqualified_for_atomic_switch(self):
        result=m.audit()
        self.assertTrue(result['uses_process_global_module_imports'])
        self.assertFalse(result['pinned_directory_fd_present'])
        self.assertTrue(result['mixed_version_risk_unresolved'])
        self.assertFalse(result['deployment_authorized'])

if __name__=='__main__':unittest.main()
