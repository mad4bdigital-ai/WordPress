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
            for kwargs in ({},{'receipt':{}},{'apply':True}):
                with self.assertRaisesRegex(RuntimeError,'NOT_AUTHORIZED'):
                    m.exchange_qualified(Path(td),**kwargs)

    def test_rejects_noncanonical_enrolled_root(self):
        with tempfile.TemporaryDirectory() as td:
            with self.assertRaisesRegex(RuntimeError,'ROOT_MISMATCH'):
                m.exchange_qualified(Path(td),receipt={},apply=True,enrolled=Path(td))

    def test_rejects_candidate_outside_enrolled_parent(self):
        with tempfile.TemporaryDirectory() as td:
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_PATH_UNTRUSTED'):
                m.exchange_qualified(Path(td),receipt={},apply=True)

    def test_receipt_requires_exact_component_set(self):
        with tempfile.TemporaryDirectory() as td:
            candidate=Path(td)
            receipt={'contract':'mad4b.registry.candidate.v1',
                     'candidate_path':str(candidate),'candidate_sha256':{}}
            with self.assertRaisesRegex(RuntimeError,'SIGNATURE_REQUIRED'):
                m.verify_candidate_receipt(candidate,receipt)

    def test_unsigned_digest_table_never_authorizes_exchange(self):
        with tempfile.TemporaryDirectory() as td:
            candidate=Path(td)
            receipt={'contract':'mad4b.registry.candidate.v1',
                     'candidate_path':str(candidate),
                     'candidate_sha256':{'index.json':'0'*64,'registry.py':'0'*64,
                                         'admission.py':'0'*64,'worker_adapter.py':'0'*64},
                     'enrolled_index_sha256':'0'*64}
            with self.assertRaisesRegex(RuntimeError,'SIGNATURE_REQUIRED'):
                m.verify_candidate_receipt(candidate,receipt)
