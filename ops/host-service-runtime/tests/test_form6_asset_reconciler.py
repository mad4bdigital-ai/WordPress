"""Native Form6 publication contract, no live service or cache operations."""
import hashlib
import importlib.util
from pathlib import Path
import tempfile
import unittest

spec=importlib.util.spec_from_file_location('form6_reconciler',Path(__file__).resolve().parents[1]/'bin/company-form6-asset-cache-reconciler-v1.py')
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class Form6AssetTest(unittest.TestCase):
    def test_native_only_publication_and_collision(self):
        with tempfile.TemporaryDirectory() as tmp:
            content=Path(tmp)
            legacy=content/'mu-plugins/shared-product-core/assets'/m.BASENAME
            legacy.parent.mkdir(parents=True)
            legacy.write_bytes(b'legacy'*30)
            with self.assertRaisesRegex(RuntimeError,'NATIVE_FORM6_SOURCE_INCOMPLETE'):
                m.discover_form6_source(content)
            native=content/'plugins/mad4b-commerce/legacy-mu-tree/shared-product-core'
            source=native/'assets'/m.BASENAME
            policy=native/'adapters'/m.POLICY
            source.parent.mkdir(parents=True)
            source.write_bytes(b'canonical'*30)
            with self.assertRaisesRegex(RuntimeError,'NATIVE_FORM6_SOURCE_INCOMPLETE'):
                m.discover_form6_source(content)
            policy.parent.mkdir()
            policy.write_bytes(b'policy'*30)
            chosen,chosen_policy,loader,resolver=m.discover_form6_source(content)
            self.assertEqual((chosen,chosen_policy),(source,policy))
            self.assertIn('plugins/mad4b-commerce/',str(loader))
            self.assertIn('plugins/mad4b-commerce/',str(resolver))
            data=source.read_bytes();digest=hashlib.sha256(data).hexdigest()
            with self.assertRaisesRegex(RuntimeError,'SOURCE_DIGEST_MISMATCH'):
                m.publish_asset(source,data,'0'*64)
            target=m.publish_asset(source,data,digest)
            self.assertEqual(target.parent,source.parent)
            self.assertEqual(target.read_bytes(),data)
            self.assertEqual(m.publish_asset(source,data,digest),target)
            self.assertEqual(list(legacy.parent.iterdir()),[legacy])
            target.write_bytes(b'collision'*30)
            with self.assertRaisesRegex(RuntimeError,'EXISTING_CONTENT_ADDRESS_COLLISION'):
                m.publish_asset(source,data,digest)
            self.assertEqual(target.read_bytes(),b'collision'*30)
            target.unlink()
            target.symlink_to(legacy)
            with self.assertRaises(RuntimeError):
                m.publish_asset(source,data,digest)
            self.assertTrue(target.is_symlink())

if __name__=='__main__':unittest.main()
