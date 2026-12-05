import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_enrolled_exchange.py'
spec=importlib.util.spec_from_file_location('registry_enrolled_exchange_test',SOURCE)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistryEnrolledExchangeTests(unittest.TestCase):
    def test_requires_explicit_qualification_and_apply(self):
        with tempfile.TemporaryDirectory() as td:
            for kwargs in ({},{'qualified':True},{'apply':True}):
                with self.assertRaisesRegex(RuntimeError,'NOT_AUTHORIZED'):
                    m.exchange_qualified(Path(td),**kwargs)

    def test_rejects_noncanonical_enrolled_root(self):
        with tempfile.TemporaryDirectory() as td:
            with self.assertRaisesRegex(RuntimeError,'ROOT_MISMATCH'):
                m.exchange_qualified(Path(td),qualified=True,apply=True,enrolled=Path(td))

    def test_rejects_candidate_outside_enrolled_parent(self):
        with tempfile.TemporaryDirectory() as td:
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_PATH_UNTRUSTED'):
                m.exchange_qualified(Path(td),qualified=True,apply=True)
