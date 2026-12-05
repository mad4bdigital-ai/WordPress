"""The candidate must preserve the original index and never touch the enrolled runtime."""
import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/qualify_runtime_component_candidate.py'
spec=importlib.util.spec_from_file_location('runtime_candidate_test',SCRIPT)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RuntimeCandidateTests(unittest.TestCase):
    def test_live_candidate_is_read_only(self):
        result=m.qualify()
        self.assertEqual(result['state'],'ISOLATED_RUNTIME_CANDIDATE_VALIDATED')
        self.assertEqual(result['candidate_provider_count'],result['provider_count'])
        self.assertTrue(result['index_unchanged'])
        self.assertEqual(result['plan_discovery_count'],19)
        self.assertEqual(result['discovered_operations'],[
            'company.code.release',
            'company.code.release.receipt.reconcile'])
        self.assertFalse(result['deployment_authorized'])
        self.assertFalse(result['production_mutated'])

    def test_parity_failure_prevents_candidate(self):
        with patch.object(m.parity,'audit',side_effect=ValueError('SOURCE_NOT_COMMITTED')):
            with self.assertRaisesRegex(ValueError,'SOURCE_NOT_COMMITTED'):
                m.qualify()

if __name__=='__main__':unittest.main()
