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

    def test_sticky_owner_cohort(self):
        with tempfile.TemporaryDirectory() as tmp:
            content=Path(tmp)
            platform=content/'plugins/mad4b-platform'
            guard=platform/'modules/presentation/elementor-sticky-lifecycle.php'
            guard.parent.mkdir(parents=True);guard.write_bytes(b'native guard '*20)
            data=b'sticky source '*20
            name='mad4b-elementor-sticky-lifecycle-'+hashlib.sha256(data).hexdigest()[:16]+'.js'
            asset=platform/'legacy-mu-tree/assets'/name
            asset.parent.mkdir(parents=True);asset.write_bytes(data)
            self.assertEqual(m.discover_sticky_source(content),(guard,asset,data))
            legacy=content/'mu-plugins'/m.STICKY_GUARD
            legacy.parent.mkdir(parents=True);legacy.write_bytes(b'legacy guard '*20)
            with self.assertRaisesRegex(RuntimeError,'STICKY_ASSET_NOT_UNIQUE'):
                m.discover_sticky_source(content)
            old=legacy.parent/'assets'/name
            old.parent.mkdir();old.write_bytes(data)
            self.assertEqual(m.discover_sticky_source(content),(legacy,old,data))
            legacy.write_bytes(b'require_once $mad4b_sticky_owner; '+b'compatibility '*20)
            self.assertEqual(m.discover_sticky_source(content),(guard,asset,data))
            guard.unlink()
            self.assertEqual(m.discover_sticky_source(content),(legacy,old,data))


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
