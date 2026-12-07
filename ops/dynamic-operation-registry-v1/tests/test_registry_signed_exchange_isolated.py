"""End-to-end signed exchange and rollback using private directories only."""
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import hashlib
import json
import base64
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat

BASE=Path(__file__).resolve().parents[1]/'integrations'
spec=importlib.util.spec_from_file_location('signed_exchange_under_test',BASE/'registry_enrolled_exchange.py')
exchange=importlib.util.module_from_spec(spec);spec.loader.exec_module(exchange)

class SignedExchangeIsolatedTests(unittest.TestCase):
    def test_exchange_at_uses_pinned_parent_descriptor(self):
        import os
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);left=root/'left';right=root/'right'
            left.mkdir();right.mkdir();(left/'value').write_text('left');(right/'value').write_text('right')
            fd=os.open(root,os.O_RDONLY|os.O_DIRECTORY|os.O_CLOEXEC)
            moved=root.with_name(root.name+'-moved')
            try:
                root.rename(moved)
                exchange._load('rehearse_registry_directory_exchange.py','unused') if False else None
                primitive_spec=importlib.util.spec_from_file_location('renameat2_test',BASE/'rehearse_registry_directory_exchange.py')
                primitive=importlib.util.module_from_spec(primitive_spec);primitive_spec.loader.exec_module(primitive)
                primitive.exchange_at(fd,'left','right')
                self.assertEqual((moved/'left'/'value').read_text(),'right')
                self.assertEqual((moved/'right'/'value').read_text(),'left')
                self.assertFalse(root.exists())
            finally:
                os.close(fd)
                if moved.exists():moved.rename(root)

    def test_exchange_and_rollback_preserve_both_generations(self):
        with tempfile.TemporaryDirectory(prefix='mad4b-signed-exchange-') as td:
            root=Path(td)
            active=root/'enrolled';candidate=root/'candidate'
            active.mkdir(mode=0o700);candidate.mkdir(mode=0o700)
            names=('index.json','registry.py','admission.py','worker_adapter.py')
            for name in names:
                (active/name).write_bytes(b'old-'+name.encode())
                (candidate/name).write_bytes(b'new-'+name.encode())
            # Preserve the index: this test exercises a component-only update.
            (candidate/'index.json').write_bytes((active/'index.json').read_bytes())
            old={name:(active/name).read_bytes() for name in names}
            new={name:(candidate/name).read_bytes() for name in names}
            key=Ed25519PrivateKey.generate()
            pub=root/'pub';pub.write_bytes(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw))
            receipt={'contract':'mad4b.registry.candidate.v2','candidate_path':str(candidate),
                     'candidate_sha256':{name:hashlib.sha256(new[name]).hexdigest() for name in names},
                     'enrolled_sha256':{name:hashlib.sha256(old[name]).hexdigest() for name in names}}
            payload=json.dumps(receipt,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
            receipt['signature_ed25519']=base64.b64encode(key.sign(payload)).decode()
            original_load=exchange._load
            def load(filename,name):
                module=original_load(filename,name)
                if filename=='registry_fence_policy.py':module.ENROLLED_SWAP_LOCK=root/'swap.lock'
                return module
            with patch.object(exchange,'ENROLLED',active),patch.object(exchange,'QUALIFIER_PUBLIC_KEY',pub),patch.object(exchange,'_load',side_effect=load):
                result=exchange.exchange_qualified(candidate,receipt=receipt,apply=True,enrolled=active)
                self.assertEqual(result['state'],'ENROLLED_EXCHANGE_COMPLETED')
                self.assertEqual({name:(active/name).read_bytes() for name in names},new)
                self.assertEqual({name:(candidate/name).read_bytes() for name in names},old)
                # A receipt is tied to the pre-exchange baseline, so it must
                # not authorize another exchange after the first swap.
                with self.assertRaisesRegex(RuntimeError,'DIGEST_MISMATCH|BASELINE_CHANGED'):
                    exchange.exchange_qualified(candidate,receipt=receipt,apply=True,enrolled=active)
                self.assertEqual({name:(active/name).read_bytes() for name in names},new)
                # Even if a candidate is restored byte-for-byte, a changed
                # enrolled generation invalidates the signed baseline.
                for name in names:(candidate/name).write_bytes(new[name])
                with self.assertRaisesRegex(RuntimeError,'BASELINE_CHANGED'):
                    exchange.exchange_qualified(candidate,receipt=receipt,apply=True,enrolled=active)
                for name in names:(candidate/name).write_bytes(old[name])
                primitive=original_load('rehearse_registry_directory_exchange.py','rollback_primitive')
                fence=original_load('registry_swap_fence.py','rollback_fence')
                with fence.fence(root/'swap.lock',exclusive=True):
                    primitive.exchange(active,candidate)
                self.assertEqual({name:(active/name).read_bytes() for name in names},old)
                self.assertEqual({name:(candidate/name).read_bytes() for name in names},new)
