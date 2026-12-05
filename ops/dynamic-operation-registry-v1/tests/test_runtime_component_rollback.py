"""Validate interrupted-upgrade rollback without changing live enrollment."""
import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/rehearse_runtime_component_rollback.py'
spec=importlib.util.spec_from_file_location('runtime_rollback_rehearsal',SCRIPT)
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class RuntimeRollbackTests(unittest.TestCase):
    def test_all_component_failure_points_restore(self):
        result=module.rehearse()
        self.assertEqual(result['failure_points_tested'],3)
        self.assertEqual(result['restored_components'],3)
        self.assertFalse(result['live_mutated'])
        self.assertFalse(result['deployment_authorized'])

    def test_unqualified_source_cannot_rehearse(self):
        with patch.object(module.qualification,'qualify',side_effect=ValueError('SOURCE_NOT_COMMITTED')):
            with self.assertRaisesRegex(ValueError,'SOURCE_NOT_COMMITTED'):
                module.rehearse()

if __name__=='__main__':unittest.main()
