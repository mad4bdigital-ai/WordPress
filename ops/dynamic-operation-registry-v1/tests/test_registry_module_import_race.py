import importlib.util
from pathlib import Path
import unittest

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/probe_registry_module_import_race.py'
spec=importlib.util.spec_from_file_location('registry_import_race_test',SCRIPT)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistryImportRaceTests(unittest.TestCase):
    def test_mixed_module_imports_are_reproduced_before_live_switch(self):
        result=m.probe()
        self.assertEqual(result['registry_version'],'old')
        self.assertEqual(result['worker_adapter_version'],'new')
        self.assertTrue(result['requires_worker_snapshot_or_restart_barrier'])
        self.assertFalse(result['deployment_authorized'])
        self.assertFalse(result['live_mutated'])

if __name__=='__main__':unittest.main()
