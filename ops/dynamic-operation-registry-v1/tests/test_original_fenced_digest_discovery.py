import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch
import json

SOURCE=Path(__file__).resolve().parents[1]/'integrations/claimed-job-worker-private-v5-hostreadiness.py'

class OriginalFencedDigestTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        spec=importlib.util.spec_from_file_location('original_fenced_digest_test',SOURCE)
        cls.worker=importlib.util.module_from_spec(spec)
        spec.loader.exec_module(cls.worker)

    def test_no_unfenced_fallback_when_helper_missing(self):
        with patch.object(self.worker,'DYNAMIC_DIGEST_HELPER',Path('/nonexistent/registry-helper')):
            with self.assertRaisesRegex(RuntimeError,'DYNAMIC_FENCED_DIGEST_HELPER_MISSING'):
                self.worker.dynamic_operation_digests()

    def test_isolated_discovery_maps_digests(self):
        from types import SimpleNamespace
        sha='a'*64
        with patch.object(self.worker,'DYNAMIC_DIGEST_HELPER',Path(__file__)):
            with patch.object(self.worker.subprocess,'run',return_value=SimpleNamespace(returncode=0,stdout=json.dumps({sha:'company.code.release'}))):
                self.assertEqual(self.worker.dynamic_operation_digests(),{sha:'dynamic:company.code.release'})

    def test_invalid_helper_response_fails_closed(self):
        from types import SimpleNamespace
        with patch.object(self.worker,'DYNAMIC_DIGEST_HELPER',Path(__file__)):
            with patch.object(self.worker.subprocess,'run',return_value=SimpleNamespace(returncode=0,stdout='{} garbage')):
                with self.assertRaises(json.JSONDecodeError):
                    self.worker.dynamic_operation_digests()
