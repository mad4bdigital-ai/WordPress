import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SOURCE=Path(__file__).resolve().parents[1]/'integrations/registry_qualification_receipt.py'
spec=importlib.util.spec_from_file_location('registry_qualification_receipt_test',SOURCE)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class ReceiptIssuerTests(unittest.TestCase):
    def test_rejects_nonprivate_candidate_before_import(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate=root/'candidate'
            candidate.mkdir(mode=0o755)
            candidate.chmod(0o777)
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_UNTRUSTED'):
                m.issue(candidate,root/'enrolled',object(),root/'plans')

    def test_rejects_symlink_candidate_before_import(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            (root/'real').mkdir()
            (root/'candidate').symlink_to(root/'real',target_is_directory=True)
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_UNTRUSTED'):
                m.issue(root/'candidate',root/'enrolled',object(),root/'plans')

    def test_rejects_group_readable_candidate(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            candidate.chmod(0o750)
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_UNTRUSTED'):
                m.issue(candidate,root/'enrolled',object(),root/'plans')

    def test_rejects_writable_candidate_parent(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            root.chmod(0o777)
            try:
                with self.assertRaisesRegex(RuntimeError,'CANDIDATE_UNTRUSTED'):
                    m.issue(candidate,root/'enrolled',object(),root/'plans')
            finally:root.chmod(0o700)

    def test_rejects_symlink_baseline_before_import(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            real=root/'real';real.mkdir(mode=0o700)
            baseline=root/'enrolled';baseline.symlink_to(real,target_is_directory=True)
            with self.assertRaisesRegex(RuntimeError,'BASELINE_UNTRUSTED'):
                m.issue(candidate,baseline,object(),root/'plans')

    def test_issuer_rechecks_both_parents_before_signing(self):
        from unittest.mock import Mock
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate_parent=root/'candidate-parent';candidate_parent.mkdir(mode=0o700)
            baseline_parent=root/'baseline-parent';baseline_parent.mkdir(mode=0o700)
            candidate=candidate_parent/'candidate';candidate.mkdir(mode=0o700)
            baseline=baseline_parent/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            from types import ModuleType
            for changed_parent,expected in ((candidate_parent,'CANDIDATE_CHANGED'),
                                            (baseline_parent,'BASELINE_CHANGED')):
                class Session:
                    def __init__(self,*args): pass
                    def __enter__(self):
                        changed_parent.chmod(0o777)
                        return ({},lambda index,plans:{},None)
                    def __exit__(self,*args): return False
                signer=Mock()
                try:
                    with patch.object(m.importlib.util,'module_from_spec') as loader_module,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory:
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        loader_module.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    signer.sign.assert_not_called()
                finally:
                    changed_parent.chmod(0o700)

    def test_issuer_rejects_parent_replacement_after_discovery(self):
        from types import ModuleType
        from unittest.mock import Mock
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate_parent=root/'candidate-parent';candidate_parent.mkdir(mode=0o700)
            baseline_parent=root/'baseline-parent';baseline_parent.mkdir(mode=0o700)
            candidate=candidate_parent/'candidate';candidate.mkdir(mode=0o700)
            baseline=baseline_parent/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            for target,expected in ((candidate_parent,'CANDIDATE_CHANGED'),
                                    (baseline_parent,'BASELINE_CHANGED')):
                moved=root/('old-'+target.name)
                class Session:
                    def __init__(self,*args): pass
                    def __enter__(self):
                        target.rename(moved)
                        target.mkdir(mode=0o700)
                        for name in m.NAMES:
                            destination=target/('candidate' if target==candidate_parent else 'baseline')
                            destination.mkdir(mode=0o700,exist_ok=True)
                            (destination/name).write_bytes((moved/destination.name/name).read_bytes())
                        return ({},lambda index,plans:{},None)
                    def __exit__(self,*args): return False
                signer=Mock()
                try:
                    with patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory:
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        module_factory.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    signer.sign.assert_not_called()
                finally:
                    if target.exists():
                        import shutil
                        shutil.rmtree(target)
                    moved.rename(target)

    def test_issuer_rejects_same_content_component_inode_swap(self):
        from types import ModuleType
        from unittest.mock import Mock
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            class Session:
                def __init__(self,*args): pass
                def __enter__(self): return ({},lambda index,plans:{},None)
                def __exit__(self,*args): return False
            original_read=m._read_verified_component
            for directory,expected in ((candidate,'COMPONENT_CHANGED'),(baseline,'BASELINE_CHANGED')):
                replaced=[];target=directory/'admission.py'
                def swap_after_read(path,expected,error,dir_fd=None):
                    data=original_read(path,expected,error,dir_fd)
                    if path==target and not replaced:
                        target.rename(directory/'old-admission.py')
                        target.write_bytes(data)
                        replaced.append(True)
                    return data
                signer=Mock()
                try:
                    with patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory,patch.object(m,'_read_verified_component',swap_after_read):
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        module_factory.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    self.assertEqual(replaced,[True]);signer.sign.assert_not_called()
                finally:
                    target.unlink(missing_ok=True)
                    (directory/'old-admission.py').rename(target)

    def test_issuer_rejects_in_place_component_write_even_if_bytes_restored(self):
        from types import ModuleType
        from unittest.mock import Mock
        import os
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            for directory,expected in ((candidate,'COMPONENT_CHANGED'),(baseline,'BASELINE_CHANGED')):
                target=directory/'admission.py'
                class Session:
                    def __init__(self,*args): pass
                    def __enter__(self): return ({},lambda index,plans:{},None)
                    def __exit__(self,*args): return False
                original_read=m._read_verified_component
                changed=[]
                def mutate_after_hash_read(path,expected,error,dir_fd=None):
                    data=original_read(path,expected,error,dir_fd)
                    if path==target and not changed:
                        target.write_bytes(b'changed')
                        target.write_bytes(data)
                        os.utime(target,ns=(1_700_000_000_000_000_000,1_700_000_000_000_000_000))
                        changed.append(True)
                    return data
                signer=Mock()
                with patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory,patch.object(m,'_read_verified_component',mutate_after_hash_read):
                    fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                    module_factory.return_value=fake
                    spec_factory.return_value.loader.exec_module.return_value=None
                    with self.assertRaisesRegex(RuntimeError,expected):
                        m.issue(candidate,baseline,signer,root)
                self.assertEqual(changed,[True])
                signer.sign.assert_not_called()

    def test_pinned_component_reader_rejects_in_place_write_during_read(self):
        import os
        with tempfile.TemporaryDirectory() as td:
            path=Path(td)/'component.py';path.write_bytes(b'original')
            expected=path.lstat()
            original=os.fdopen
            changed=[]
            def mutate(fd,*args,**kwargs):
                stream=original(fd,*args,**kwargs)
                if not changed:
                    path.write_bytes(b'mutated!')
                    os.utime(path,ns=(1_700_000_000_000_000_000,1_700_000_000_000_000_000))
                    changed.append(True)
                return stream
            with patch.object(m.os,'fdopen',side_effect=mutate):
                with self.assertRaisesRegex(RuntimeError,'COMPONENT_CHANGED'):
                    m._read_verified_component(path,expected,'REGISTRY_QUALIFIER_COMPONENT_CHANGED')
            self.assertEqual(changed,[True])

    def test_issuer_rejects_index_inode_swap_during_snapshot(self):
        from types import ModuleType
        from unittest.mock import Mock
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            class Session:
                def __init__(self,*args): pass
                def __enter__(self): return ({},lambda index,plans:{},None)
                def __exit__(self,*args): return False
            original=m._read_verified_component
            for directory,expected in ((candidate,'COMPONENT_CHANGED'),(baseline,'BASELINE_CHANGED')):
                target=directory/'index.json';changed=[]
                def swap_index(path,identity,error,dir_fd=None):
                    data=original(path,identity,error,dir_fd)
                    if path==target and not changed:
                        target.rename(directory/'old-index.json')
                        target.write_bytes(data)
                        changed.append(True)
                    return data
                signer=Mock()
                try:
                    with patch.object(m,'_read_verified_component',swap_index),patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory:
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        module_factory.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    self.assertEqual(changed,[True]);signer.sign.assert_not_called()
                finally:
                    target.unlink(missing_ok=True)
                    (directory/'old-index.json').rename(target)

    def test_issuer_rejects_directory_swap_after_final_component_read(self):
        from types import ModuleType
        from unittest.mock import Mock
        import shutil
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            class Session:
                def __init__(self,*args): pass
                def __enter__(self): return ({},lambda index,plans:{},None)
                def __exit__(self,*args): return False
            original=m._read_verified_component
            for directory,expected in ((candidate,'CANDIDATE_CHANGED'),(baseline,'BASELINE_CHANGED')):
                moved=root/('old-'+directory.name);changed=[]
                def swap_on_last_read(path,identity,error,dir_fd=None):
                    data=original(path,identity,error,dir_fd)
                    if path==directory/m.NAMES[-1] and not changed:
                        directory.rename(moved)
                        directory.mkdir(mode=0o700)
                        for name in m.NAMES:
                            (directory/name).write_bytes((moved/name).read_bytes())
                        changed.append(True)
                    return data
                signer=Mock()
                try:
                    with patch.object(m,'_read_verified_component',swap_on_last_read),patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory:
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        module_factory.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    self.assertEqual(changed,[True]);signer.sign.assert_not_called()
                finally:
                    if directory.exists(): shutil.rmtree(directory)
                    moved.rename(directory)

    def test_pinned_directory_rejects_same_content_directory_exchange(self):
        import shutil
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);directory=root/'candidate';directory.mkdir(mode=0o700)
            component=directory/'index.json';component.write_bytes(b'{}')
            original=directory.lstat()
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_CHANGED'):
                with m._pinned_directory(directory,original,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED') as fd:
                    before=component.lstat()
                    moved=root/'old-candidate';directory.rename(moved)
                    directory.mkdir(mode=0o700)
                    component.write_bytes(b'{}')
                    self.assertEqual(m._read_verified_component(component,before,'REGISTRY_QUALIFIER_COMPONENT_CHANGED',fd),b'{}')
            shutil.rmtree(directory)
            moved.rename(directory)

    def test_pinned_component_identity_survives_path_exchange(self):
        import os
        import shutil
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);directory=root/'candidate';directory.mkdir(mode=0o700)
            (directory/'index.json').write_bytes(b'old')
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_CHANGED'):
                with m._pinned_directory(directory,directory.lstat(),'REGISTRY_QUALIFIER_CANDIDATE_CHANGED') as fd:
                    original=os.stat('index.json',dir_fd=fd,follow_symlinks=False)
                    moved=root/'old-candidate';directory.rename(moved)
                    directory.mkdir(mode=0o700)
                    (directory/'index.json').write_bytes(b'new')
                    self.assertEqual(m._read_verified_component(directory/'index.json',original,'REGISTRY_QUALIFIER_COMPONENT_CHANGED',fd),b'old')
                    self.assertNotEqual(os.stat('index.json',dir_fd=fd,follow_symlinks=False).st_ino,(directory/'index.json').lstat().st_ino)
            shutil.rmtree(directory)
            moved.rename(directory)

    def test_pinned_parent_rejects_inode_exchange_on_exit(self):
        import shutil
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);parent=root/'parent';parent.mkdir(mode=0o700)
            old=parent.lstat();moved=root/'old-parent'
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_CHANGED'):
                with m._pinned_parent(parent,old,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED'):
                    parent.rename(moved)
                    parent.mkdir(mode=0o700)
            shutil.rmtree(parent)
            moved.rename(parent)

    def test_pinned_parent_rejects_permission_change_on_exit(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td)/'parent';parent.mkdir(mode=0o700)
            old=parent.lstat()
            with self.assertRaisesRegex(RuntimeError,'BASELINE_CHANGED'):
                with m._pinned_parent(parent,old,'REGISTRY_QUALIFIER_BASELINE_CHANGED'):
                    parent.chmod(0o777)

    def test_child_directory_is_opened_relative_to_pinned_parent(self):
        import os
        import shutil
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);parent=root/'parent';parent.mkdir(mode=0o700)
            child=parent/'candidate';child.mkdir(mode=0o700)
            original=child.lstat();moved=root/'old-parent'
            with self.assertRaisesRegex(RuntimeError,'CANDIDATE_CHANGED'):
                with m._pinned_parent(parent,parent.lstat(),'REGISTRY_QUALIFIER_CANDIDATE_CHANGED') as parent_fd:
                    parent.rename(moved)
                    parent.mkdir(mode=0o700)
                    (parent/'candidate').mkdir(mode=0o700)
                    with m._pinned_directory(child,original,'REGISTRY_QUALIFIER_CANDIDATE_CHANGED',parent_fd) as child_fd:
                        self.assertEqual(os.fstat(child_fd).st_ino,(moved/'candidate').lstat().st_ino)
                        self.assertNotEqual(os.fstat(child_fd).st_ino,(parent/'candidate').lstat().st_ino)
            shutil.rmtree(parent)
            moved.rename(parent)

    def test_issuer_rejects_child_swap_after_directory_open(self):
        from types import ModuleType
        from unittest.mock import Mock
        import shutil
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            class Session:
                def __init__(self,*args): pass
                def __enter__(self): return ({},lambda index,plans:{},None)
                def __exit__(self,*args): return False
            original=m._pinned_directory
            for directory,expected in ((candidate,'CANDIDATE_CHANGED'),(baseline,'BASELINE_CHANGED')):
                moved=root/('old-'+directory.name);changed=[]
                from contextlib import contextmanager
                @contextmanager
                def swap_after_open(path,identity,error,parent_fd=None):
                    with original(path,identity,error,parent_fd) as fd:
                        if path==directory and not changed:
                            directory.rename(moved)
                            directory.mkdir(mode=0o700)
                            for name in m.NAMES:
                                (directory/name).write_bytes((moved/name).read_bytes())
                            changed.append(True)
                        yield fd
                signer=Mock()
                try:
                    with patch.object(m,'_pinned_directory',swap_after_open),patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory:
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        module_factory.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    self.assertEqual(changed,[True]);signer.sign.assert_not_called()
                finally:
                    if directory.exists(): shutil.rmtree(directory)
                    moved.rename(directory)

    def test_issuer_rejects_component_mutation_during_signing(self):
        from types import ModuleType
        from unittest.mock import Mock
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            class Session:
                def __init__(self,*args): pass
                def __enter__(self): return ({},lambda index,plans:{},None)
                def __exit__(self,*args): return False
            for directory,expected in ((candidate,'COMPONENT_CHANGED'),(baseline,'BASELINE_CHANGED')):
                signer=Mock()
                def mutate(_):
                    (directory/'admission.py').write_bytes(b'changed\n')
                    return b'signature'
                signer.sign.side_effect=mutate
                try:
                    with patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory:
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        module_factory.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    signer.sign.assert_called_once()
                finally:
                    (directory/'admission.py').write_bytes(b'pass\n')

    def test_issuer_rejects_parent_permission_change_during_signing(self):
        from types import ModuleType
        from unittest.mock import Mock
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate_parent=root/'candidate-parent';candidate_parent.mkdir(mode=0o700)
            baseline_parent=root/'baseline-parent';baseline_parent.mkdir(mode=0o700)
            candidate=candidate_parent/'candidate';candidate.mkdir(mode=0o700)
            baseline=baseline_parent/'baseline';baseline.mkdir(mode=0o700)
            for name in m.NAMES:
                (candidate/name).write_bytes(b'{}' if name=='index.json' else b'pass\n')
                (baseline/name).write_bytes((candidate/name).read_bytes())
            class Session:
                def __init__(self,*args): pass
                def __enter__(self): return ({},lambda index,plans:{},None)
                def __exit__(self,*args): return False
            for directory,expected in ((candidate_parent,'CANDIDATE_CHANGED'),(baseline_parent,'BASELINE_CHANGED')):
                signer=Mock()
                def mutate(_):
                    directory.chmod(0o777)
                    return b'signature'
                signer.sign.side_effect=mutate
                try:
                    with patch.object(m.importlib.util,'module_from_spec') as module_factory,patch.object(m.importlib.util,'spec_from_file_location') as spec_factory:
                        fake=ModuleType('isolated_registry_loader');fake.RegistrySession=Session
                        module_factory.return_value=fake
                        spec_factory.return_value.loader.exec_module.return_value=None
                        with self.assertRaisesRegex(RuntimeError,expected):
                            m.issue(candidate,baseline,signer,root)
                    signer.sign.assert_called_once()
                finally:
                    directory.chmod(0o700)

    def test_rejects_group_readable_baseline_before_import(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            candidate=root/'candidate';candidate.mkdir(mode=0o700)
            baseline=root/'enrolled';baseline.mkdir(mode=0o700)
            baseline.chmod(0o750)
            with self.assertRaisesRegex(RuntimeError,'BASELINE_UNTRUSTED'):
                m.issue(candidate,baseline,object(),root/'plans')
