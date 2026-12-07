import os
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_enrolled_exchange.py'
spec=importlib.util.spec_from_file_location('registry_enrolled_exchange_test',SOURCE)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistryEnrolledExchangeTests(unittest.TestCase):
    def test_component_digest_rejects_in_place_write_during_read(self):
        with tempfile.TemporaryDirectory() as td:
            path=Path(td)/'admission.py';path.write_bytes(b'original')
            original=m.os.read
            changed=[]
            def mutate(fd,size):
                data=original(fd,size)
                if data and not changed:
                    path.write_bytes(b'mutated!')
                    os.utime(path,ns=(1000000000,1000000000))
                    changed.append(True)
                return data
            with patch.object(m.os,'read',side_effect=mutate):
                with self.assertRaisesRegex(RuntimeError,'COMPONENT_UNTRUSTED'):
                    m._verified_component_digest(path,'REGISTRY_QUALIFICATION_COMPONENT_UNTRUSTED')
            self.assertEqual(changed,[True])

    def test_component_digest_rejects_parent_permission_change_during_read(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td)/'parent';parent.mkdir(mode=0o700)
            path=parent/'admission.py';path.write_bytes(b'original')
            original=m.os.read
            changed=[]
            def mutate(fd,size):
                data=original(fd,size)
                if data and not changed:
                    parent.chmod(0o777)
                    changed.append(True)
                return data
            try:
                with patch.object(m.os,'read',side_effect=mutate):
                    with self.assertRaisesRegex(RuntimeError,'COMPONENT_UNTRUSTED'):
                        m._verified_component_digest(path,'REGISTRY_QUALIFICATION_COMPONENT_UNTRUSTED')
                self.assertEqual(changed,[True])
            finally:
                parent.chmod(0o700)

    def test_component_digest_rejects_same_content_inode_swap(self):
        with tempfile.TemporaryDirectory() as td:
            path=Path(td)/'admission.py';path.write_bytes(b'original')
            original=m.os.read
            changed=[]
            def replace(fd,size):
                data=original(fd,size)
                if data and not changed:
                    moved=path.with_name('old-admission.py')
                    path.rename(moved)
                    path.write_bytes(b'original')
                    changed.append(True)
                return data
            with patch.object(m.os,'read',side_effect=replace):
                with self.assertRaisesRegex(RuntimeError,'BASELINE_UNTRUSTED'):
                    m._verified_component_digest(path,'REGISTRY_QUALIFICATION_BASELINE_UNTRUSTED')
            self.assertEqual(changed,[True])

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
            receipt={'contract':'mad4b.registry.candidate.v2',
                     'candidate_path':str(candidate),'candidate_sha256':{}}
            with self.assertRaisesRegex(RuntimeError,'SIGNATURE_REQUIRED'):
                m.verify_candidate_receipt(candidate,receipt)

    def test_unsigned_digest_table_never_authorizes_exchange(self):
        with tempfile.TemporaryDirectory() as td:
            candidate=Path(td)
            receipt={'contract':'mad4b.registry.candidate.v2',
                     'candidate_path':str(candidate),
                     'candidate_sha256':{'index.json':'0'*64,'registry.py':'0'*64,
                                         'admission.py':'0'*64,'worker_adapter.py':'0'*64},
                     'enrolled_sha256':{name:'0'*64 for name in ('index.json','registry.py','admission.py','worker_adapter.py')}}
            with self.assertRaisesRegex(RuntimeError,'SIGNATURE_REQUIRED'):
                m.verify_candidate_receipt(candidate,receipt)

    def test_signed_receipt_verifies_and_detects_tampering(self):
        import base64
        import hashlib
        import json
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
        from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate=root/'candidate'
            candidate.mkdir()
            names=('index.json','registry.py','admission.py','worker_adapter.py')
            for name in names:(candidate/name).write_bytes(name.encode())
            baseline=root/'enrolled'
            baseline.mkdir()
            for name in names:(baseline/name).write_bytes(('baseline-'+name).encode())
            private=Ed25519PrivateKey.generate()
            pub=root/'qualifier.pub'
            pub.write_bytes(private.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw))
            receipt={'contract':'mad4b.registry.candidate.v2',
                     'candidate_path':str(candidate),
                     'candidate_sha256':{name:hashlib.sha256((candidate/name).read_bytes()).hexdigest() for name in names},
                     'enrolled_sha256':{name:hashlib.sha256((baseline/name).read_bytes()).hexdigest() for name in names}}
            canonical=json.dumps(receipt,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
            receipt['signature_ed25519']=base64.b64encode(private.sign(canonical)).decode()
            with patch.object(m,'QUALIFIER_PUBLIC_KEY',pub),patch.object(m,'ENROLLED',baseline):
                self.assertTrue(m.verify_candidate_receipt(candidate,receipt))
                (baseline/'admission.py').write_text('baseline changed')
                with self.assertRaisesRegex(RuntimeError,'BASELINE_CHANGED'):
                    m.verify_candidate_receipt(candidate,receipt)
                (baseline/'admission.py').write_bytes(b'baseline-admission.py')
                (candidate/'registry.py').write_text('tampered')
                with self.assertRaisesRegex(RuntimeError,'DIGEST_MISMATCH'):
                    m.verify_candidate_receipt(candidate,receipt)
                (candidate/'registry.py').write_bytes(b'registry.py')
                receipt['candidate_path']=str(root/'other')
                with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED'):
                    m.verify_candidate_receipt(candidate,receipt)

    def test_receipt_verification_rejects_candidate_directory_swap_during_digest(self):
        import base64,hashlib,json,shutil
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
        from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);candidate=root/'candidate';candidate.mkdir();baseline=root/'enrolled';baseline.mkdir()
            names=('index.json','registry.py','admission.py','worker_adapter.py')
            for name in names:
                (candidate/name).write_bytes(name.encode());(baseline/name).write_bytes(('base-'+name).encode())
            key=Ed25519PrivateKey.generate();pub=root/'qualifier.pub'
            pub.write_bytes(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw))
            receipt={'contract':'mad4b.registry.candidate.v2','candidate_path':str(candidate),
                'candidate_sha256':{n:hashlib.sha256((candidate/n).read_bytes()).hexdigest() for n in names},
                'enrolled_sha256':{n:hashlib.sha256((baseline/n).read_bytes()).hexdigest() for n in names}}
            receipt['signature_ed25519']=base64.b64encode(key.sign(json.dumps(receipt,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode())).decode()
            original=m._verified_component_digest;moved=root/'old-candidate';swapped=[]
            def swap(path,error,dir_fd=None):
                result=original(path,error,dir_fd)
                if dir_fd is not None and path.parent==candidate and not swapped:
                    candidate.rename(moved);candidate.mkdir()
                    for n in names:(candidate/n).write_bytes((moved/n).read_bytes())
                    swapped.append(True)
                return result
            try:
                with patch.object(m,'QUALIFIER_PUBLIC_KEY',pub),patch.object(m,'ENROLLED',baseline),patch.object(m,'_verified_component_digest',swap):
                    with self.assertRaisesRegex(RuntimeError,'DIRECTORY_CHANGED'):
                        m.verify_candidate_receipt(candidate,receipt)
                self.assertEqual(swapped,[True])
            finally:
                if candidate.exists():shutil.rmtree(candidate)
                if moved.exists():moved.rename(candidate)

    def test_signed_receipt_rejects_unrelated_authority_key(self):
        import base64
        import hashlib
        import json
        from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
        from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'enrolled';baseline.mkdir(mode=0o700)
            names=('index.json','registry.py','admission.py','worker_adapter.py')
            for name in names:
                (candidate/name).write_bytes(('candidate-'+name).encode())
                (baseline/name).write_bytes(('baseline-'+name).encode())
            issuer=Ed25519PrivateKey.generate()
            unrelated=Ed25519PrivateKey.generate()
            public=root/'unrelated.pub'
            public.write_bytes(unrelated.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw))
            receipt={'contract':'mad4b.registry.candidate.v2',
                     'candidate_path':str(candidate),
                     'candidate_sha256':{name:hashlib.sha256((candidate/name).read_bytes()).hexdigest() for name in names},
                     'enrolled_sha256':{name:hashlib.sha256((baseline/name).read_bytes()).hexdigest() for name in names}}
            canonical=json.dumps(receipt,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
            receipt['signature_ed25519']=base64.b64encode(issuer.sign(canonical)).decode()
            from cryptography.exceptions import InvalidSignature
            with patch.object(m,'QUALIFIER_PUBLIC_KEY',public),patch.object(m,'ENROLLED',baseline):
                with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED') as failure:
                    m.verify_candidate_receipt(candidate,receipt)
                self.assertIsInstance(failure.exception.__cause__,InvalidSignature)

    def test_rejects_writable_candidate_directory(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            active=root/'enrolled';active.mkdir()
            candidate=root/'candidate';candidate.mkdir()
            (candidate/'index.json').write_text('{}')
            candidate.chmod(0o777)
            try:
                with patch.object(m,'ENROLLED',active):
                    with self.assertRaisesRegex(RuntimeError,'DIRECTORY_UNTRUSTED'):
                        m.exchange_qualified(candidate,receipt={},apply=True,enrolled=active)
            finally:
                candidate.chmod(0o700)

    def test_rejects_writable_candidate_parent(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            active=root/'enrolled';active.mkdir()
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            (candidate/'index.json').write_text('{}')
            root.chmod(0o777)
            try:
                with patch.object(m,'ENROLLED',active):
                    with self.assertRaisesRegex(RuntimeError,'DIRECTORY_UNTRUSTED'):
                        m.exchange_qualified(candidate,receipt={},apply=True,enrolled=active)
            finally:
                root.chmod(0o700)

    def test_rejects_symlink_active_generation(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            actual=root/'actual';actual.mkdir(mode=0o700)
            active=root/'enrolled';active.symlink_to(actual,target_is_directory=True)
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            (candidate/'index.json').write_text('{}')
            with patch.object(m,'ENROLLED',active):
                with self.assertRaisesRegex(RuntimeError,'ACTIVE_DIRECTORY_UNTRUSTED'):
                    m.exchange_qualified(candidate,receipt={},apply=True,enrolled=active)

    def test_rejects_world_writable_active_generation(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            active=root/'enrolled';active.mkdir(mode=0o700)
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            (candidate/'index.json').write_text('{}')
            active.chmod(0o777)
            try:
                with patch.object(m,'ENROLLED',active):
                    with self.assertRaisesRegex(RuntimeError,'ACTIVE_DIRECTORY_UNTRUSTED'):
                        m.exchange_qualified(candidate,receipt={},apply=True,enrolled=active)
            finally:active.chmod(0o700)

    def test_rejects_symlink_qualification_key(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            real=root/'real.pub';real.write_bytes(b'x'*32)
            link=root/'link.pub';link.symlink_to(real)
            receipt={'contract':'mad4b.registry.candidate.v2','signature_ed25519':'AA=='}
            with patch.object(m,'QUALIFIER_PUBLIC_KEY',link):
                with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED'):
                    m.verify_candidate_receipt(root,receipt)

    def test_rejects_qualification_key_inode_replacement(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);key=root/'qualifier.pub';key.write_bytes(b'x'*32)
            receipt={'contract':'mad4b.registry.candidate.v2','signature_ed25519':'AA=='}
            real_open=os.open;swapped=[False]
            def replace(path,*args,**kwargs):
                fd=real_open(path,*args,**kwargs)
                if path==key.name and kwargs.get('dir_fd') is not None and not swapped[0]:
                    swapped[0]=True
                    key.rename(root/'old-qualifier.pub')
                    key.write_bytes(b'y'*32)
                return fd
            with patch.object(m,'QUALIFIER_PUBLIC_KEY',key),patch.object(m.os,'open',side_effect=replace):
                with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED') as failure:
                    m.verify_candidate_receipt(root,receipt)
                self.assertIn('REGISTRY_QUALIFICATION_KEY_CHANGED',str(failure.exception.__cause__),repr(failure.exception.__cause__))
            self.assertTrue(swapped[0])

    def test_rejects_in_place_qualification_key_write_during_read(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);key=root/'qualifier.pub';key.write_bytes(b'x'*32)
            receipt={'contract':'mad4b.registry.candidate.v2','signature_ed25519':'AA=='}
            original=os.read;changed=[]
            def mutate(fd,count):
                data=original(fd,count)
                if count==33 and not changed:
                    key.write_bytes(b'y'*32)
                    os.utime(key,ns=(1_700_000_000_000_000_000,1_700_000_000_000_000_000))
                    changed.append(True)
                return data
            with patch.object(m,'QUALIFIER_PUBLIC_KEY',key),patch.object(m.os,'read',side_effect=mutate):
                with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED') as failure:
                    m.verify_candidate_receipt(root,receipt)
                self.assertIn('REGISTRY_QUALIFICATION_KEY_CHANGED',str(failure.exception.__cause__),repr(failure.exception.__cause__))
            self.assertEqual(changed,[True])

    def test_rejects_qualification_key_permission_change_during_read(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);key=root/'qualifier.pub';key.write_bytes(b'x'*32)
            receipt={'contract':'mad4b.registry.candidate.v2','signature_ed25519':'AA=='}
            original=os.read;changed=[]
            def mutate(fd,count):
                data=original(fd,count)
                if count==33 and not changed:
                    key.chmod(0o666)
                    changed.append(True)
                return data
            try:
                with patch.object(m,'QUALIFIER_PUBLIC_KEY',key),patch.object(m.os,'read',side_effect=mutate):
                    with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED') as failure:
                        m.verify_candidate_receipt(root,receipt)
                    self.assertIn('REGISTRY_QUALIFICATION_KEY_CHANGED',str(failure.exception.__cause__))
                self.assertEqual(changed,[True])
            finally:
                key.chmod(0o600)

    def test_rejects_qualification_key_parent_swap(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);parent=root/'trusted';parent.mkdir(mode=0o700)
            key=parent/'qualifier.pub';key.write_bytes(b'x'*32)
            receipt={'contract':'mad4b.registry.candidate.v2','signature_ed25519':'AA=='}
            real_open=os.open;swapped=[False]
            def replace(path,*args,**kwargs):
                fd=real_open(path,*args,**kwargs)
                if Path(path)==parent and not swapped[0]:
                    swapped[0]=True
                    parent.rename(root/'old-trusted')
                    parent.mkdir(mode=0o700)
                return fd
            with patch.object(m,'QUALIFIER_PUBLIC_KEY',key),patch.object(m.os,'open',side_effect=replace):
                with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED') as failure:
                    m.verify_candidate_receipt(root,receipt)
                self.assertIn(str(failure.exception.__cause__),('REGISTRY_QUALIFICATION_KEY_PARENT_CHANGED','REGISTRY_QUALIFICATION_KEY_PARENT_UNTRUSTED'))
            self.assertTrue(swapped[0])

    def test_rejects_qualification_key_parent_permission_change_during_read(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);parent=root/'trusted';parent.mkdir(mode=0o700)
            key=parent/'qualifier.pub';key.write_bytes(b'x'*32)
            receipt={'contract':'mad4b.registry.candidate.v2','signature_ed25519':'AA=='}
            original=os.read;changed=[]
            def mutate(fd,count):
                data=original(fd,count)
                if count==33 and not changed:
                    parent.chmod(0o777)
                    changed.append(True)
                return data
            try:
                with patch.object(m,'QUALIFIER_PUBLIC_KEY',key),patch.object(m.os,'read',side_effect=mutate):
                    with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED') as failure:
                        m.verify_candidate_receipt(root,receipt)
                    self.assertIn('REGISTRY_QUALIFICATION_KEY_PARENT_CHANGED',str(failure.exception.__cause__))
                self.assertEqual(changed,[True])
            finally:
                parent.chmod(0o700)

    def test_rejects_writable_qualification_key_parent(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            key=root/'qualifier.pub';key.write_bytes(b'x'*32)
            root.chmod(0o777)
            try:
                receipt={'contract':'mad4b.registry.candidate.v2','signature_ed25519':'AA=='}
                with patch.object(m,'QUALIFIER_PUBLIC_KEY',key):
                    with self.assertRaisesRegex(RuntimeError,'SIGNATURE_UNVERIFIED'):
                        m.verify_candidate_receipt(root,receipt)
            finally:root.chmod(0o700)
