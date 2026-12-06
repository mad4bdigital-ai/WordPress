import importlib.util
import os
from unittest.mock import patch
from pathlib import Path
import shutil
import tempfile
import unittest

BASE=Path(__file__).resolve().parents[1]/'integrations'
spec=importlib.util.spec_from_file_location('registry_worker_bundle_preflight_test',BASE/'registry_worker_bundle_preflight.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistryWorkerBundlePreflightTests(unittest.TestCase):
    def test_candidate_inventory_contains_worker_and_all_fenced_helpers(self):
        report=m.preflight()
        self.assertEqual(len(report['files']),11)
        self.assertTrue(report['ready_for_candidate_qualification'])

    def test_preflight_does_not_reopen_files_after_hashing(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (m.WORKER,*m.HELPERS,*m.DEPENDENCIES,m.GUARD):
                shutil.copy2(BASE/name,target/name)
            original=Path.read_text
            def denied(self,*args,**kwargs):
                if self.parent==target:
                    raise AssertionError('preflight reopened source after inventory')
                return original(self,*args,**kwargs)
            with patch.object(Path,'read_text',denied):
                self.assertTrue(m.preflight(target)['ready_for_candidate_qualification'])

    def test_preflight_rejects_symlink_swap_during_open(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (m.WORKER,*m.HELPERS,*m.DEPENDENCIES,m.GUARD):
                shutil.copy2(BASE/name,target/name)
            original=os.open
            swapped=[False]
            def swap(path,*args,**kwargs):
                if path==m.HELPERS[0] and kwargs.get('dir_fd') is not None and not swapped[0]:
                    swapped[0]=True
                    victim=target/m.HELPERS[0]
                    victim.rename(target/'original')
                    victim.symlink_to(target/'original')
                return original(path,*args,**kwargs)
            with patch.object(m.os,'open',side_effect=swap):
                with self.assertRaisesRegex(RuntimeError,'FILE_MISSING_OR_LINKED'):
                    m.preflight(target)

    def test_preflight_rejects_directory_namespace_replacement(self):
        with tempfile.TemporaryDirectory() as temp:
            parent=Path(temp);target=parent/'source';target.mkdir()
            for name in (m.WORKER,*m.HELPERS,*m.DEPENDENCIES,m.GUARD):
                shutil.copy2(BASE/name,target/name)
            real_open=os.open
            swapped=[False]
            def replace(path,*args,**kwargs):
                fd=real_open(path,*args,**kwargs)
                if Path(path)==target and not swapped[0]:
                    swapped[0]=True
                    target.rename(parent/'old-source')
                    target.mkdir()
                return fd
            with patch.object(m.os,'open',side_effect=replace):
                with self.assertRaisesRegex(RuntimeError,'DIRECTORY_CHANGED'):
                    m.preflight(target)

    def test_missing_helper_denied(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (m.WORKER,*m.HELPERS,*m.DEPENDENCIES,m.GUARD):
                shutil.copy2(BASE/name,target/name)
            (target/m.HELPERS[2]).unlink()
            with self.assertRaisesRegex(RuntimeError,'FILE_MISSING_OR_LINKED'):
                m.preflight(target)

    def test_modified_worker_denied_by_guard(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (m.WORKER,*m.HELPERS,*m.DEPENDENCIES,m.GUARD):
                shutil.copy2(BASE/name,target/name)
            with (target/m.WORKER).open('a') as f:f.write('\n# modified after qualification\n')
            with self.assertRaisesRegex(RuntimeError,'GUARD_DIGEST_MISMATCH'):
                m.preflight(target)

class RegistryInstalledBundleReadinessTests(unittest.TestCase):
    def test_installed_readiness_rejects_directory_swap(self):
        with tempfile.TemporaryDirectory() as temp:
            parent=Path(temp);target=parent/'installed';target.mkdir()
            for name in (*m.HELPERS,*m.DEPENDENCIES):shutil.copy2(BASE/name,target/name)
            real_open=os.open
            swapped=[False]
            def swap(path,*args,**kwargs):
                fd=real_open(path,*args,**kwargs)
                if Path(path)==target and not swapped[0]:
                    swapped[0]=True
                    target.rename(parent/'old-installed')
                    target.mkdir()
                return fd
            with patch.object(m.os,'open',side_effect=swap):
                report=m.installed_readiness(target)
            self.assertFalse(report['ready'])
            self.assertFalse(report['directory_trusted'])

    def test_missing_installed_helpers_fail_closed(self):
        with tempfile.TemporaryDirectory() as temp:
            result=m.installed_readiness(Path(temp))
            self.assertFalse(result['ready'])
            self.assertTrue(all(v=='MISSING_OR_SYMLINK' for v in result['files'].values()))

    def test_exact_helper_bundle_readiness(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (*m.HELPERS,*m.DEPENDENCIES):shutil.copy2(BASE/name,target/name)
            result=m.installed_readiness(target)
            self.assertTrue(result['ready'])

    def test_modified_installed_helper_denied(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (*m.HELPERS,*m.DEPENDENCIES):shutil.copy2(BASE/name,target/name)
            with (target/m.HELPERS[0]).open('a') as f:f.write('\n# unexpected modification\n')
            result=m.installed_readiness(target)
            self.assertFalse(result['ready'])
            self.assertEqual(result['files'][m.HELPERS[0]],'DIGEST_MISMATCH')

    def test_extra_installed_file_denies_readiness(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (*m.HELPERS,*m.DEPENDENCIES):shutil.copy2(BASE/name,target/name)
            (target/'unlisted.py').write_text('unexpected')
            report=m.installed_readiness(target)
            self.assertFalse(report['ready'])
            self.assertEqual(report['unexpected_files'],['unlisted.py'])

    def test_hardlinked_installed_helper_denies_readiness(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (*m.HELPERS,*m.DEPENDENCIES):shutil.copy2(BASE/name,target/name)
            (Path(temp).parent/(target.name+'-external-link')).hardlink_to(target/m.HELPERS[0])
            try:
                report=m.installed_readiness(target)
                self.assertFalse(report['ready'])
                self.assertEqual(report['files'][m.HELPERS[0]],'UNTRUSTED_PERMISSIONS')
            finally:
                (Path(temp).parent/(target.name+'-external-link')).unlink()

    def test_installed_readiness_rejects_symlink_swap_during_open(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (*m.HELPERS,*m.DEPENDENCIES):shutil.copy2(BASE/name,target/name)
            real_open=os.open
            def swap(path,*args,**kwargs):
                if path==m.HELPERS[0] and kwargs.get('dir_fd') is not None:
                    original=target/m.HELPERS[0]
                    original.rename(target/'saved')
                    original.symlink_to(target/'saved')
                return real_open(path,*args,**kwargs)
            with patch.object(m.os,'open',side_effect=swap):
                report=m.installed_readiness(target)
            self.assertFalse(report['ready'])
            self.assertEqual(report['files'][m.HELPERS[0]],'MISSING_OR_SYMLINK')

    def test_installed_readiness_handles_unreadable_helper_without_crashing(self):
        with tempfile.TemporaryDirectory() as temp:
            target=Path(temp)
            for name in (*m.HELPERS,*m.DEPENDENCIES):shutil.copy2(BASE/name,target/name)
            original=os.open
            def blocked(path,*args,**kwargs):
                if (path==m.HELPERS[0] and kwargs.get('dir_fd') is not None
                    and os.fstat(kwargs['dir_fd']).st_ino==target.stat().st_ino):
                    raise PermissionError('blocked')
                return original(path,*args,**kwargs)
            with patch.object(m.os,'open',side_effect=blocked):
                report=m.installed_readiness(target)
            self.assertFalse(report['ready'])
            self.assertEqual(report['files'][m.HELPERS[0]],'MISSING_OR_SYMLINK')
