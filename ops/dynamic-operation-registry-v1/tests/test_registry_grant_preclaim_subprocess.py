import importlib.util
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
