import importlib.util
from pathlib import Path
import unittest

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/probe_registry_pinned_directory_import.py'
spec=importlib.util.spec_from_file_location('pinned_directory_import_test',SCRIPT)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class PinnedDirectoryImportTests(unittest.TestCase):
    def test_old_process_imports_only_old_modules_after_exchange(self):
        result=m.probe()
        self.assertEqual(result['registry_version'],'old')
        self.assertEqual(result['worker_adapter_version'],'old')
        self.assertFalse(result['production_worker_integrated'])
        self.assertFalse(result['live_mutated'])

if __name__=='__main__':unittest.main()
