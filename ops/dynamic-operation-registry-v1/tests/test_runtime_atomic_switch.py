import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/audit_runtime_atomic_switch.py'
spec=importlib.util.spec_from_file_location('atomic_switch_guard_test',SCRIPT)
module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)

class AtomicSwitchGuardTests(unittest.TestCase):
    def test_current_enrolled_directory_is_not_misreported_as_atomic(self):
        result=module.audit()
        self.assertEqual(result['state'],'ATOMIC_SWITCH_ADMISSION_BLOCKED')
        self.assertTrue(result['candidate_qualified'])
        self.assertFalse(result['deployment_authorized'])
        self.assertFalse(result['live_mutated'])

    def test_symlink_cannot_be_treated_as_real_enrollment(self):
        with tempfile.TemporaryDirectory() as temp:
            root=Path(temp);actual=root/'actual';actual.mkdir()
            link=root/'enrolled';link.symlink_to(actual,target_is_directory=True)
            with self.assertRaisesRegex(ValueError,'ENROLLED_DIRECTORY_TYPE_UNEXPECTED'):
                module.audit(link,qualify_first=False)

    def test_candidate_failure_prevents_switch_admission(self):
        with patch.object(module.qualifier,'qualify',side_effect=ValueError('SOURCE_NOT_COMMITTED')):
            with self.assertRaisesRegex(ValueError,'SOURCE_NOT_COMMITTED'):
                module.audit()

if __name__=='__main__':unittest.main()
