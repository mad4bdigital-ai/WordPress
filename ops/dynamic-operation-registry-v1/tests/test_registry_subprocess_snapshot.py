import importlib.util
from pathlib import Path
import unittest

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/probe_registry_subprocess_snapshot.py'
spec=importlib.util.spec_from_file_location('registry_snapshot_test',SCRIPT)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistrySubprocessSnapshotTests(unittest.TestCase):
    def test_real_module_graph_remains_on_old_inode_during_exchange(self):
        result=m.probe()
        self.assertTrue(result['module_graph_consistent'])
        self.assertTrue(result['pinned_inode_unchanged'])
        self.assertFalse(result['live_worker_integrated'])
        self.assertFalse(result['live_mutated'])

if __name__=='__main__':unittest.main()
