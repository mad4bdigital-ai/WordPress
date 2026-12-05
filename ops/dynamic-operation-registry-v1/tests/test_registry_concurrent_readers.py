import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/rehearse_registry_concurrent_readers.py'
spec=importlib.util.spec_from_file_location('registry_concurrent_readers_test',SCRIPT)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class ConcurrentReaderTests(unittest.TestCase):
    def test_reader_has_no_missing_directory_during_exchange(self):
        result=m.rehearse()
        self.assertEqual(result['exchange_count'],20)
        self.assertGreater(result['reader_observations'],0)
        self.assertEqual(result['missing_directory_errors'],0)
        self.assertFalse(result['per_request_module_version_consistency_verified'])
        self.assertFalse(result['live_mutated'])

    def test_candidate_failure_stops_before_exchange(self):
        with patch.object(m.base.qualifier,'qualify',side_effect=ValueError('SOURCE_NOT_COMMITTED')):
            with self.assertRaisesRegex(ValueError,'SOURCE_NOT_COMMITTED'):
                m.rehearse()

if __name__=='__main__':unittest.main()
