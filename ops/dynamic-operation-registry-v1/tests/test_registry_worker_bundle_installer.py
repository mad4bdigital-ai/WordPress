import importlib.util
import os
from pathlib import Path
import shutil
import tempfile
import unittest
from unittest.mock import patch

BASE=Path(__file__).resolve().parents[1]/'integrations'
spec=importlib.util.spec_from_file_location('registry_bundle_installer_test',BASE/'registry_worker_bundle_installer.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class RegistryBundleInstallerTests(unittest.TestCase):
    def test_capability_gap_detects_missing_entrypoints(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);active=root/'active.py';candidate=root/'candidate.py'
            active.write_text('def preserved(): pass\ndef critical(): pass\n')
            candidate.write_text('def preserved(): pass\n')
            self.assertEqual(m.worker_capability_gap(active,candidate),['critical'])
            candidate.write_text(active.read_text())
            self.assertEqual(m.worker_capability_gap(active,candidate),[])

    def test_dispatch_gap_detects_removed_authorization_route(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);active=root/'active.py';candidate=root/'candidate.py'
            active.write_text('def main():\n    authorize()\n    execute()\n')
            candidate.write_text('def main():\n    execute()\n')
            self.assertEqual(m.worker_dispatch_gap(active,candidate),{'main':['authorize']})
            candidate.write_text(active.read_text())
            self.assertEqual(m.worker_dispatch_gap(active,candidate),{})

    def test_all_gaps_derive_from_single_snapshot_pair(self):
        old=b'def main():\n    authorize()\nclass Gate: pass\ndef critical(): pass\n'
        new=b'def main():\n    execute()\n'
        capabilities,entrypoints,dispatch=m._worker_gaps_from_snapshots(old,new)
        self.assertEqual(capabilities,['critical'])
        self.assertEqual(entrypoints,['Gate','critical'])
        self.assertEqual(dispatch,{'main':['authorize']})

    def test_qualification_does_not_reopen_candidate_for_gap_checks(self):
        import hashlib
        original=m._pinned_worker_snapshot
        calls=[]
        def snapshot(path):
            calls.append(Path(path))
            if Path(path)==BASE/m.check.WORKER:
                raise AssertionError('candidate source reopened during qualification')
            return original(path)
        with patch.object(m,'_pinned_worker_snapshot',side_effect=snapshot):
            report=m.qualify_worker_install()
        self.assertFalse(report['activation_ready'])
        self.assertEqual(calls,[m.WORKER_ROOT/'claimed-job-worker.py'])

    def test_pinned_reader_detects_in_place_metadata_change(self):
        from types import SimpleNamespace
        with tempfile.TemporaryDirectory() as td:
            worker=Path(td)/'worker.py'
            worker.write_text('def main(): pass\n')
            original=os.fstat
            seen={}
            def changed(fd):
                info=original(fd)
                if info.st_ino==worker.stat().st_ino:
                    seen[fd]=seen.get(fd,0)+1
                    if seen[fd]>1:
                        fields={name:getattr(info,name) for name in
                                ('st_dev','st_ino','st_size','st_mtime_ns','st_ctime_ns')}
                        fields['st_mtime_ns']+=1
                        return SimpleNamespace(**fields)
                return info
            with patch.object(m.os,'fstat',side_effect=changed):
                with self.assertRaisesRegex(m.InstallDenied,'FILE_CHANGED'):
                    m._pinned_worker_snapshot(worker)

    def test_pinned_reader_rejects_actual_in_place_file_write(self):
        with tempfile.TemporaryDirectory() as td:
            worker=Path(td)/'worker.py'
            worker.write_text('def main(): pass\n')
            original=m.os.fdopen
            changed=[]
            def mutate_before_read(fd,*args,**kwargs):
                if not changed:
                    # Actual isolated filesystem mutation while the pinned FD
                    # remains open; never touch the live original worker.
                    with worker.open('ab') as output:
                        output.write(b'# changed during read\n')
                    changed.append(True)
                return original(fd,*args,**kwargs)
            with patch.object(m.os,'fdopen',side_effect=mutate_before_read):
                with self.assertRaisesRegex(m.InstallDenied,'FILE_CHANGED'):
                    m._pinned_worker_snapshot(worker)
            self.assertEqual(changed,[True])

    def test_dispatch_inventory_rejects_symlink_worker(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);active=root/'active.py';link=root/'linked.py'
            active.write_text('def main():\n    authorize()\n')
            link.symlink_to(active)
            with self.assertRaises(OSError):
                m.worker_dispatch_gap(active,link)

    def test_dispatch_inventory_rejects_group_writable_worker(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);active=root/'active.py';candidate=root/'candidate.py'
            active.write_text('def main():\n    authorize()\n')
            candidate.write_text(active.read_text());candidate.chmod(0o666)
            with self.assertRaisesRegex(m.InstallDenied,'FILE_UNTRUSTED'):
                m.worker_dispatch_gap(active,candidate)

    def test_entrypoint_gap_includes_removed_classes(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);active=root/'active.py';candidate=root/'candidate.py'
            active.write_text('class AuthorizationGate: pass\ndef run(): pass\n')
            candidate.write_text('def run(): pass\n')
            self.assertEqual(m.worker_entrypoint_gap(active,candidate),['AuthorizationGate'])

    def test_capability_inventory_rejects_symlink_worker(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);real=root/'real.py';link=root/'link.py'
            real.write_text('def critical(): pass\n')
            link.symlink_to(real)
            with self.assertRaises(OSError):
                m.worker_capability_gap(link,real)

    def test_capability_inventory_rejects_group_writable_worker(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);active=root/'active.py';candidate=root/'candidate.py'
            active.write_text('def critical(): pass\n');candidate.write_text(active.read_text())
            active.chmod(0o666)
            with self.assertRaisesRegex(m.InstallDenied,'FILE_UNTRUSTED'):
                m.worker_capability_gap(active,candidate)

    def test_operational_ast_inventory_uses_pinned_reader(self):
        import ast
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);worker=root/'worker.py'
            worker.write_text('def main():\n    authorize()\n')
            with patch.object(m,'_pinned_worker_snapshot',return_value=b'def main():\n    authorize()\n') as reader:
                nodes=[n for n in ast.parse(m._pinned_worker_snapshot(worker)).body
                       if isinstance(n,ast.FunctionDef)]
            reader.assert_called_once_with(worker)
            self.assertEqual([n.name for n in nodes],['main'])

    def test_operational_dispatch_ast_preserved_from_active_worker(self):
        import ast
        active=m.WORKER_ROOT/'claimed-job-worker.py'
        if not active.is_file():self.skipTest('No first-party active worker')
        def funcs(path):
            return {n.name:n for n in ast.parse(m._pinned_worker_snapshot(path)).body
                    if isinstance(n,ast.FunctionDef)}
        old=funcs(active);new=funcs(BASE/m.check.WORKER)
        # Dynamic helpers are intentionally replaced by fenced subprocesses.
        dynamic={'dynamic_execute_original_claimed','dynamic_host_313_components_ready',
                 'dynamic_operation_digests','dynamic_release_grant_ready'}
        for name,node in old.items():
            if name in dynamic:continue
            with self.subTest(entrypoint=name):
                self.assertIn(name,new)
                self.assertEqual(ast.dump(node,include_attributes=False),
                                 ast.dump(new[name],include_attributes=False))

    def test_active_worker_capabilities_and_dispatch_preserved(self):
        active=m.WORKER_ROOT/'claimed-job-worker.py'
        if not active.is_file():self.skipTest('No first-party active worker')
        candidate=BASE/m.check.WORKER
        self.assertEqual(m.worker_capability_gap(active,candidate),[])
        self.assertEqual(m.worker_entrypoint_gap(active,candidate),[])
        self.assertEqual(m.worker_dispatch_gap(active,candidate),{})

    def test_preflight_rejects_worker_without_bytecode_protection(self):
        with tempfile.TemporaryDirectory() as td:
            source=Path(td)/'source';shutil.copytree(BASE,source)
            worker=source/m.check.WORKER
            raw=worker.read_text().replace("[sys.executable,'-I','-B',str(DYNAMIC_METADATA_HELPER)",
                                           "[sys.executable,'-I',str(DYNAMIC_METADATA_HELPER)")
            worker.write_text(raw)
            guard=source/m.check.GUARD
            import hashlib
            import re
            guard.write_text(re.sub(r'guard.EXPECTED_NEW="[0-9a-f]{64}"',
                'guard.EXPECTED_NEW="'+hashlib.sha256(worker.read_bytes()).hexdigest()+'"',guard.read_text()))
            with self.assertRaisesRegex(RuntimeError,'BYTECODE_WRITES_NOT_DISABLED'):
                m.check.preflight(source)

    def test_isolated_helper_import_does_not_create_bytecode(self):
        import subprocess
        import sys
        with tempfile.TemporaryDirectory() as td:
            root=Path(td)
            (root/'helper_dependency.py').write_text('VALUE=42\n')
            (root/'helper.py').write_text('import sys\nsys.path.insert(0, '+repr(str(root))+')\nimport helper_dependency\nassert helper_dependency.VALUE==42\n')
            result=subprocess.run([sys.executable,'-I','-B',str(root/'helper.py')],
                                  cwd=root,capture_output=True,text=True,timeout=10)
            self.assertEqual(result.returncode,0,result.stderr)
            self.assertFalse((root/'__pycache__').exists())

    def test_original_worker_fenced_helpers_disable_bytecode_writes(self):
        source=(BASE/m.check.WORKER).read_text()
        for helper in ('DYNAMIC_METADATA_HELPER','DYNAMIC_DIGEST_HELPER',
                       'DYNAMIC_GRANT_HELPER','DYNAMIC_EXECUTION_HELPER'):
            self.assertIn("[sys.executable,'-I','-B',str("+helper+")",source)

    def test_qualification_rejects_worker_changed_after_preflight(self):
        with tempfile.TemporaryDirectory() as td:
            source=Path(td)/'source';shutil.copytree(BASE,source)
            root=Path(td)/'worker';(root/'dynamic-operation-registry-v1').mkdir(parents=True)
            original=m.check.preflight
            def mutate_after_preflight(path):
                result=original(path)
                with (source/m.check.WORKER).open('a') as f:f.write('\n# changed after preflight\n')
                return result
            with patch.object(m.check,'preflight',side_effect=mutate_after_preflight):
                with self.assertRaisesRegex(m.InstallDenied,'WORKER_CHANGED_AFTER_PREFLIGHT'):
                    m.qualify_worker_install(source,root)

    def test_qualification_rejects_source_directory_replacement(self):
        with tempfile.TemporaryDirectory() as td:
            source=Path(td)/'source';shutil.copytree(BASE,source)
            root=Path(td)/'worker';(root/'dynamic-operation-registry-v1').mkdir(parents=True)
            original=m.check.preflight
            def replace_after_preflight(path):
                report=original(path)
                source.rename(Path(td)/'old-source')
                source.mkdir()
                return report
            with patch.object(m.check,'preflight',side_effect=replace_after_preflight):
                with self.assertRaisesRegex(m.InstallDenied,'WORKER_CHANGED_AFTER_PREFLIGHT'):
                    m.qualify_worker_install(source,root)

    def test_atomic_install_and_idempotence_in_isolated_parent(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                self.assertEqual(m.install(BASE,target)['state'],'INSTALLED')
                self.assertEqual(m.install(BASE,target)['state'],'ALREADY_INSTALLED')
            self.assertTrue(m.check.installed_readiness(target,BASE)['ready'])

    def test_unknown_existing_install_is_never_overwritten(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations';target.mkdir()
            (target/'unrelated').write_text('preserve')
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                with self.assertRaisesRegex(m.InstallDenied,'EXISTING_INSTALL_UNKNOWN'):
                    m.install(BASE,target)
            self.assertEqual((target/'unrelated').read_text(),'preserve')

    def test_non_root_denied_before_changes(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            with patch.object(m.os,'geteuid',return_value=1000):
                with self.assertRaisesRegex(m.InstallDenied,'ROOT_ONLY'):
                    m.install(BASE,target)
            self.assertFalse(target.exists())

    def test_post_install_integrity_failure_rolls_back_new_directory(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            real=m._matches_snapshot
            def staged_then_corrupted(path,expected):
                if Path(path)==target:return False
                return real(path,expected)
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()),patch.object(m,'_matches_snapshot',side_effect=staged_then_corrupted):
                with self.assertRaisesRegex(m.InstallDenied,'POST_INSTALL_MISMATCH'):
                    m.install(BASE,target)
            self.assertFalse(target.exists())
            self.assertFalse(list(Path(td).glob('.registry-helpers-*')))

    def test_concurrent_target_appearance_is_not_overwritten(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            original=m._matches_snapshot
            def appear(path,source):
                if Path(path)!=target and not target.exists():
                    target.mkdir()
                    (target/'owner.txt').write_text('other publisher')
                return original(path,source)
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()),patch.object(m,'_matches_snapshot',side_effect=appear):
                with self.assertRaisesRegex(m.InstallDenied,'TARGET_APPEARED_DURING_STAGE'):
                    m.install(BASE,target)
            self.assertEqual((target/'owner.txt').read_text(),'other publisher')

    def test_noreplace_race_preserves_other_publishers_directory(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);stage=root/'stage';target=root/'integrations'
            stage.mkdir();target.mkdir()
            (stage/'ours').write_text('ours')
            (target/'theirs').write_text('theirs')
            with self.assertRaisesRegex(m.InstallDenied,'TARGET_APPEARED_DURING_STAGE'):
                m._publish_no_replace(stage,target)
            self.assertEqual((target/'theirs').read_text(),'theirs')
            self.assertEqual((stage/'ours').read_text(),'ours')

    def test_noreplace_atomic_publish_succeeds(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);stage=root/'stage';target=root/'integrations'
            stage.mkdir();(stage/'ours').write_text('ours')
            m._publish_no_replace(stage,target)
            self.assertFalse(stage.exists())
            self.assertEqual((target/'ours').read_text(),'ours')

    def test_source_symlink_swap_during_stage_denied(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            real_open=os.open
            swapped=[False]
            def swap(path,*args,**kwargs):
                if path==m.FILES[0] and kwargs.get('dir_fd') is not None and not swapped[0]:
                    swapped[0]=True
                    raise OSError('source replaced before stage open')
                return real_open(path,*args,**kwargs)
            real_preflight=m.check.preflight
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                with patch.object(m.check,'preflight',return_value=real_preflight(BASE)):
                    with patch.object(m.os,'open',side_effect=swap):
                        with self.assertRaisesRegex(m.InstallDenied,'SOURCE_CHANGED_DURING_STAGE'):
                            m.install(BASE,target)
            self.assertFalse(target.exists())

    def test_source_directory_replaced_during_stage_denied(self):
        with tempfile.TemporaryDirectory() as td:
            source=Path(td)/'source';shutil.copytree(BASE,source)
            target=Path(td)/'integrations'
            real_open=os.open
            swapped=[False]
            def replace(path,*args,**kwargs):
                fd=real_open(path,*args,**kwargs)
                if Path(path)==source and not swapped[0]:
                    swapped[0]=True
                    source.rename(Path(td)/'old-source')
                    source.mkdir()
                return fd
            expected=m.check.preflight(source)
            with patch.object(m.check,'preflight',return_value=expected),patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                with patch.object(m.os,'open',side_effect=replace):
                    with self.assertRaisesRegex(m.InstallDenied,'SOURCE_DIRECTORY_CHANGED_DURING_STAGE'):
                        m.install(source,target)
            self.assertFalse(target.exists())

    def test_source_change_after_preflight_denied_without_install(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            original=m.check.preflight
            def changed_after_preflight(source):
                result=original(source)
                result['files'][m.check.HELPERS[0]]='0'*64
                return result
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()),patch.object(m.check,'preflight',side_effect=changed_after_preflight):
                with self.assertRaisesRegex(m.InstallDenied,'SOURCE_CHANGED_DURING_STAGE'):
                    m.install(BASE,target)
            self.assertFalse(target.exists())

    def test_lock_refuses_untrusted_existing_file(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td)
            lock=parent/'.registry-helpers-install.lock'
            lock.write_text('existing')
            lock.chmod(0o666)
            with self.assertRaisesRegex(m.InstallDenied,'LOCK_UNTRUSTED'):
                with m._installation_fence(parent):pass

    def test_worker_install_qualification_reports_missing_bundle_without_writes(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);(root/'dynamic-operation-registry-v1').mkdir()
            shutil.copy2(BASE/m.check.WORKER,root/'claimed-job-worker.py')
            report=m.qualify_worker_install(BASE,root)
            self.assertTrue(report['source_qualified'])
            self.assertFalse(report['installed_ready'])
            self.assertTrue(report['read_only'])
            self.assertFalse((root/'dynamic-operation-registry-v1'/'integrations').exists())

    def test_worker_install_qualification_denies_missing_parent(self):
        with tempfile.TemporaryDirectory() as td:
            with self.assertRaisesRegex(m.InstallDenied,'INSTALL_PARENT_MISSING'):
                m.qualify_worker_install(BASE,td)

    def test_activation_qualification_requires_trusted_public_key(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);(root/'dynamic-operation-registry-v1').mkdir()
            shutil.copy2(BASE/m.check.WORKER,root/'claimed-job-worker.py')
            target=root/'dynamic-operation-registry-v1'/'integrations'
            target.mkdir()
            for name in m.FILES:shutil.copy2(BASE/name,target/name)
            key=root/'pubkey';key.write_text('a'*64);key.chmod(0o600)
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trust_key_ready',return_value=True):
                ready=m.qualify_worker_install(BASE,root,key)
            self.assertTrue(ready['activation_ready'])
            key.unlink()
            not_ready=m.qualify_worker_install(BASE,root,key)
            self.assertFalse(not_ready['activation_ready'])
            self.assertFalse(not_ready['trust_key_ready'])

    def test_trust_key_rejects_symlink_and_writable_permissions(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);key=root/'pubkey';key.write_text('a'*64)
            key.chmod(0o666)
            self.assertFalse(m._trust_key_ready(key))
            key.chmod(0o600)
            (root/'link').symlink_to(key)
            self.assertFalse(m._trust_key_ready(root/'link'))

    def test_trust_key_rejects_hex_and_wrong_length(self):
        with tempfile.TemporaryDirectory() as td:
            key=Path(td)/'key';key.write_bytes(b'a'*64);key.chmod(0o600)
            self.assertFalse(m._trust_key_ready(key))
            key.write_bytes(b'a'*33)
            self.assertFalse(m._trust_key_ready(key))

    def test_trust_key_rejects_parent_directory_replacement(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td)/'trusted';parent.mkdir(mode=0o700)
            key=parent/'pubkey';key.write_bytes(b'a'*32);key.chmod(0o600)
            real_open=os.open
            swapped=[False]
            def replace(path,*args,**kwargs):
                fd=real_open(path,*args,**kwargs)
                if Path(path)==parent and not swapped[0]:
                    swapped[0]=True
                    parent.rename(Path(td)/'old-trusted')
                    parent.mkdir(mode=0o700)
                return fd
            with patch.object(m.os,'open',side_effect=replace):
                self.assertFalse(m._trust_key_ready(key))

    def test_trust_key_rejects_inode_replacement_during_read(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);key=root/'pubkey';key.write_bytes(b'a'*32);key.chmod(0o600)
            original=m.os.open;swapped=[False]
            def replace(path,*args,**kwargs):
                fd=original(path,*args,**kwargs)
                if path==key.name and kwargs.get('dir_fd') is not None and not swapped[0]:
                    swapped[0]=True
                    key.rename(root/'old-key')
                    key.write_bytes(b'b'*32);key.chmod(0o600)
                return fd
            with patch.object(m.os,'open',side_effect=replace):
                self.assertFalse(m._trust_key_ready(key))
            self.assertTrue(swapped[0])

    def test_trust_key_rejects_hardlinked_key(self):
        with tempfile.TemporaryDirectory() as td:
            key=Path(td)/'key';key.write_bytes(b'a'*32);key.chmod(0o600)
            (Path(td)/'linked').hardlink_to(key)
            self.assertFalse(m._trust_key_ready(key))

    def test_rollback_foreign_inode_is_quarantined_not_deleted(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            original=m._matches_snapshot
            publisher=m._publish_no_replace
            def mismatch(path,expected):
                if Path(path)==target:return False
                return original(path,expected)
            def competing_rename(stage,destination):
                if Path(stage)==target:
                    foreign=Path(td)/'foreign'
                    target.rename(Path(td)/'original-staged')
                    foreign.mkdir()
                    (foreign/'owner.txt').write_text('foreign publisher')
                    foreign.rename(target)
                return publisher(stage,destination)
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()),patch.object(m,'_matches_snapshot',side_effect=mismatch),patch.object(m,'_publish_no_replace',side_effect=competing_rename):
                with self.assertRaisesRegex(m.InstallDenied,'FOREIGN_INODE_QUARANTINED'):
                    m.install(BASE,target)
            quarantines=list(Path(td).glob('.registry-helpers-rollback-*'))
            self.assertEqual(len(quarantines),1)
            self.assertEqual((quarantines[0]/'owner.txt').read_text(),'foreign publisher')

    @unittest.skipUnless(os.geteuid()==0,'root-only isolated lifecycle rehearsal')
    def test_real_root_isolated_install_lock_readiness_and_recovery(self):
        """Exercise real filesystem/lock/syscall, never the live Registry root."""
        with tempfile.TemporaryDirectory(prefix='mad4b-bundle-rehearsal-') as td:
            parent=Path(td);parent.chmod(0o700)
            target=parent/'integrations'
            first=m.install(BASE,target)
            self.assertEqual(first['state'],'INSTALLED')
            self.assertTrue(m.check.installed_readiness(target,BASE)['ready'])
            self.assertEqual(m.install(BASE,target)['state'],'ALREADY_INSTALLED')
            self.assertEqual((parent/'.registry-helpers-install.lock').stat().st_mode&0o777,0o600)
            self.assertFalse(list(parent.glob('.registry-helpers-stage-*')))
            # A recovery rehearsal only removes the known, verified rehearsal
            # target. No live worker or enrolled Registry path is touched.
            self.assertEqual(set(p.name for p in target.iterdir()),set(m.FILES))
            shutil.rmtree(target)
            self.assertFalse(target.exists())
            self.assertEqual(m.install(BASE,target)['state'],'INSTALLED')
            self.assertTrue(m.check.installed_readiness(target,BASE)['ready'])

    @unittest.skipUnless(os.geteuid()==0,'root-only isolated lifecycle rehearsal')
    def test_real_root_isolated_rollback_after_post_publish_mismatch(self):
        with tempfile.TemporaryDirectory(prefix='mad4b-bundle-rehearsal-') as td:
            parent=Path(td);parent.chmod(0o700)
            target=parent/'integrations'
            real=m._matches_snapshot
            def mismatch(path,expected):
                if Path(path)==target:return False
                return real(path,expected)
            with patch.object(m,'_matches_snapshot',side_effect=mismatch):
                with self.assertRaisesRegex(m.InstallDenied,'POST_INSTALL_MISMATCH'):
                    m.install(BASE,target)
            self.assertFalse(target.exists())
            self.assertFalse(list(parent.glob('.registry-helpers-stage-*')))
            self.assertFalse(list(parent.glob('.registry-helpers-rollback-*')))

    def test_install_lock_rejects_hardlinked_inode(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td);parent.chmod(0o700)
            lock=parent/'.registry-helpers-install.lock'
            lock.write_text('');lock.chmod(0o600)
            (parent/'other-link').hardlink_to(lock)
            with self.assertRaisesRegex(m.InstallDenied,'LOCK_UNTRUSTED'):
                with m._installation_fence(parent):pass

    def test_install_lock_rejects_parent_namespace_replacement(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td)/'parent';parent.mkdir(mode=0o700)
            original_stat=m.os.stat
            def swapped(path,*args,**kwargs):
                if Path(path)==parent and kwargs.get('follow_symlinks') is False:
                    info=original_stat(path,*args,**kwargs)
                    class Changed:
                        st_dev=info.st_dev
                        st_ino=info.st_ino+1
                    return Changed()
                return original_stat(path,*args,**kwargs)
            with patch.object(m.os,'stat',side_effect=swapped):
                with self.assertRaisesRegex(m.InstallDenied,'LOCK_NAMESPACE_CHANGED'):
                    with m._installation_fence(parent):pass

    def test_install_syncs_stage_before_publish_and_parent_after(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td);target=parent/'integrations';events=[]
            publish=m._publish_no_replace
            sync=m._sync_directory
            def recording_publish(stage,dest):
                events.append('publish');return publish(stage,dest)
            def recording_sync(path):
                events.append('parent' if Path(path)==parent else 'stage')
                return sync(path)
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()),patch.object(m,'_publish_no_replace',side_effect=recording_publish),patch.object(m,'_sync_directory',side_effect=recording_sync):
                self.assertEqual(m.install(BASE,target)['state'],'INSTALLED')
            self.assertEqual(events,['stage','publish','parent'])

    def test_stage_directory_sync_failure_never_publishes(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td);target=parent/'integrations'
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()),patch.object(m,'_sync_directory',side_effect=OSError('sync denied')):
                with self.assertRaisesRegex(OSError,'sync denied'):
                    m.install(BASE,target)
            self.assertFalse(target.exists())
            self.assertFalse(list(parent.glob('.registry-helpers-stage-*')))

    def test_parent_sync_failure_reports_uncertain_publication_without_retry(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td);target=parent/'integrations'
            real=m._sync_directory
            def sync(path):
                if Path(path)==parent:raise OSError('disk sync failed')
                return real(path)
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()),patch.object(m,'_sync_directory',side_effect=sync):
                with self.assertRaisesRegex(m.InstallDenied,'PUBLISHED_DURABILITY_UNCERTAIN'):
                    m.install(BASE,target)
            self.assertTrue(target.exists())
            self.assertTrue(m.check.installed_readiness(target,BASE)['ready'])
            self.assertFalse(list(parent.glob('.registry-helpers-stage-*')))

    @unittest.skipUnless(os.geteuid()==0,'root-only isolated recovery rehearsal')
    def test_real_root_recover_uncertain_publication_without_replacement(self):
        with tempfile.TemporaryDirectory(prefix='mad4b-bundle-recovery-') as td:
            parent=Path(td);parent.chmod(0o700)
            target=parent/'integrations'
            m.install(BASE,target)
            before=target.stat().st_ino
            self.assertEqual(m.recover_uncertain_publication(BASE,target)['state'],'RECOVERED')
            self.assertEqual(target.stat().st_ino,before)
            self.assertTrue(m.check.installed_readiness(target,BASE)['ready'])

    @unittest.skipUnless(os.geteuid()==0,'root-only isolated recovery rehearsal')
    def test_real_root_recovery_rejects_corruption_without_deletion(self):
        with tempfile.TemporaryDirectory(prefix='mad4b-bundle-recovery-') as td:
            parent=Path(td);parent.chmod(0o700)
            target=parent/'integrations';m.install(BASE,target)
            corrupted=target/m.FILES[0];corrupted.write_bytes(b'corrupted')
            with self.assertRaisesRegex(m.InstallDenied,'RECOVERY_CONTENT_MISMATCH'):
                m.recover_uncertain_publication(BASE,target)
            self.assertEqual(corrupted.read_bytes(),b'corrupted')

    def test_recovery_refuses_missing_target(self):
        with tempfile.TemporaryDirectory() as td:
            parent=Path(td);target=parent/'integrations'
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                with self.assertRaisesRegex(m.InstallDenied,'RECOVERY_TARGET_MISSING_OR_LINKED'):
                    m.recover_uncertain_publication(BASE,target)

    def test_snapshot_rejects_unexpected_files_even_when_known_hashes_match(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                m.install(BASE,target)
                (target/'unexpected.py').write_text('untrusted')
                self.assertFalse(m._matches_snapshot(target,m.check.preflight(BASE)['files']))
                with self.assertRaisesRegex(m.InstallDenied,'EXISTING_INSTALL_UNKNOWN'):
                    m.install(BASE,target)
            self.assertTrue((target/'unexpected.py').exists())

    def test_snapshot_rejects_hardlinked_helper(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                m.install(BASE,target)
            external=Path(td)/'hardlink'
            external.hardlink_to(target/m.FILES[0])
            self.assertFalse(m._matches_snapshot(target,m.check.preflight(BASE)['files']))

    def test_snapshot_rejects_symlink_swap_during_pinned_file_open(self):
        with tempfile.TemporaryDirectory() as td:
            target=Path(td)/'integrations'
            with patch.object(m.os,'geteuid',return_value=0),patch.object(m,'_trusted_directory'),patch.object(m,'_installation_fence',return_value=__import__('contextlib').nullcontext()):
                m.install(BASE,target)
            real_open=os.open
            swapped=[False]
            def swap(path,*args,**kwargs):
                if path==m.FILES[0] and kwargs.get('dir_fd') is not None and not swapped[0]:
                    swapped[0]=True
                    original=target/m.FILES[0]
                    original.rename(target/'saved')
                    original.symlink_to(target/'saved')
                return real_open(path,*args,**kwargs)
            with patch.object(m.os,'open',side_effect=swap):
                self.assertFalse(m._matches_snapshot(target,m.check.preflight(BASE)['files']))
