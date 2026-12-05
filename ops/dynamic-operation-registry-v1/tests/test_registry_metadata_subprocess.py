import importlib.util
import json
from pathlib import Path
from types import SimpleNamespace
import unittest
from unittest.mock import patch

BASE=Path(__file__).resolve().parents[1]/'integrations'
spec=importlib.util.spec_from_file_location('registry_metadata_test',BASE/'registry_metadata_subprocess.py')
module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)

class RegistryMetadataTests(unittest.TestCase):
    def test_other_operation_denied_before_import(self):
        with self.assertRaisesRegex(RuntimeError,'OPERATION_NOT_ALLOWED'):
            module.inspect(Path('/absent'),Path('/absent'), 'plugin.license.activate')

    def test_pinned_metadata_and_verifier_returned(self):
        class Session:
            def run_checked(self,callback,*args):return callback(*args)
            def verify_active(self):return True
        class Fence:
            def __enter__(self):
                index=SimpleNamespace(resolve=lambda op:{'version':12,'evidence_schema':'code_release.v2','dependencies':[1,2,3]},independent_verifier_public_key=b'k'*32)
                return Session(),(index,None,None)
            def __exit__(self,*args):pass
        fake=SimpleNamespace(fenced_session=lambda root,lock:Fence(),assert_enrolled_lock=lambda lock:None)
        with patch.object(module.importlib.util,'module_from_spec',return_value=fake),patch.object(module.importlib.util,'spec_from_file_location',return_value=SimpleNamespace(loader=SimpleNamespace(exec_module=lambda obj:None))):
            result=module.inspect(Path('/root'),Path('/lock'),'company.code.release')
        self.assertEqual(result['version'],12)
        self.assertEqual(result['dependencies_count'],3)
        self.assertEqual(result['verifier_public_key_hex'],'6b'*32)
