"""The runtime parity audit must never authorize deployment."""
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SCRIPT=Path(__file__).resolve().parents[1]/'integrations/audit_runtime_component_parity.py'
spec=importlib.util.spec_from_file_location('runtime_component_parity_audit',SCRIPT)
audit=importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)

class RuntimeComponentParityAuditTests(unittest.TestCase):
    def test_exact_parity_and_drift_remain_read_only(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            source=root/'source';installed=root/'installed'
            source.mkdir();installed.mkdir()
            for name in audit.COMPONENTS:
                (source/name).write_bytes(b'first-party-component')
                (installed/name).write_bytes(b'first-party-component')
            (installed/'index.json').write_text(json.dumps({
                'installed_by_first_party':True,'providers':[{}]}))
            with patch.object(audit.subprocess,'check_output',side_effect=lambda args,**kw:
                'test-head' if 'rev-parse' in args else b'first-party-component'):
                first=audit.audit(source,installed,root)
                self.assertTrue(first['all_identical'])
                self.assertFalse(first['deployment_authorized'])
                (installed/'worker_adapter.py').write_bytes(b'older-worker')
                second=audit.audit(source,installed,root)
                self.assertFalse(second['all_identical'])
                self.assertFalse(second['production_mutated'])
                self.assertEqual((installed/'worker_adapter.py').read_bytes(),b'older-worker')

    def test_uncommitted_source_is_rejected(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            source=root/'source';installed=root/'installed'
            source.mkdir();installed.mkdir()
            for name in audit.COMPONENTS:
                (source/name).write_bytes(b'new')
                (installed/name).write_bytes(b'old')
            with patch.object(audit.subprocess,'check_output',return_value=b'committed'):
                with self.assertRaisesRegex(ValueError,'SOURCE_NOT_COMMITTED'):
                    audit.audit(source,installed,root)

if __name__=='__main__':unittest.main()
