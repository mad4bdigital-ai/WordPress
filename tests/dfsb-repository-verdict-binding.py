#!/usr/bin/env python3
"""Repository verdict binding regression; all data is synthetic."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools/dfsb-neutral'))
from bind_repository_verdict import bind, sha
from build_candidate import render_package


class BindingTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.slug = 'dynamic-filter-seo-bridge'
        src = self.root / 'wp-content/plugins' / self.slug
        src.mkdir(parents=True)
        main = b"<?php\n/**\n * Version: 0.4.20\n */\ndefine( 'DFSB_VERSION', '0.4.20' );\n"
        name = self.slug + '.php'
        (src/name).write_bytes(main)
        self.git('init','-q')
        self.git('add','.')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture')
        self.head = self.git('rev-parse','HEAD').decode().strip()
        self.tree = self.git('rev-parse','HEAD^{tree}').decode().strip()
        self.package = self.root / (self.slug+'-0.4.20.zip')
        data, _ = render_package({name:main},self.head,self.tree,release_review=True)
        self.package.write_bytes(data)
        self.verdict = self.root/'verdict.json'
        self.row = {'contract':'mad4b.repository-release-verdict.v1',
                    'source_commit_sha':self.head,
                    'owner_attestation_required_for_exact_head':False,
                    'repository_release_ready':True,
                    'repository_merge_gate_ready':True,
                    'repository_governance_ready':True,
                    'production_authorized':False,
                    'critical_check_count':1,
                    'critical_checks':{'DFSB neutral exact source contract':{'status':'completed','conclusion':'success'}}}

    def git(self,*args):
        return subprocess.check_output(['git','-C',str(self.root),*args])

    def invoke(self,version='0.4.20'):
        self.verdict.write_text(json.dumps(self.row))
        return bind(self.root,self.package,self.verdict,self.head,version,1)

    def test_exact(self):
        result=self.invoke()
        self.assertEqual(result['archive_sha256'],sha(self.package.read_bytes()))
        self.assertEqual(result['repository_verdict_sha256'],sha(self.verdict.read_bytes()))
        self.assertFalse(result['authorizing'])
        self.assertTrue(result['review_only'])

    def test_wrong_source(self):
        self.row['source_commit_sha']='0'*40
        with self.assertRaises(ValueError):self.invoke()

    def test_unready(self):
        self.row['repository_release_ready']=False
        with self.assertRaises(ValueError):self.invoke()

    def component(self):
        self.row['repository_release_ready'] = False
        self.row['component_release_evidence'] = {self.slug: {
            'source_commit_sha': self.head, 'version': '0.4.20',
            'archive_sha256': sha(self.package.read_bytes()), 'package_verified': True,
            'ready': True, 'review_only': True, 'deployment_authorized': False}}
        return self.row['component_release_evidence'][self.slug]

    def test_component_independent_of_control_plane(self):
        self.component()
        self.assertFalse(self.invoke()['authorizing'])

    def test_component_missing_or_mismatched(self):
        for field, bad in [('source_commit_sha', '0'*40), ('archive_sha256', '0'*64),
                           ('version', '0.4.21'), ('ready', False), ('package_verified', False),
                           ('deployment_authorized', True), ('review_only', False)]:
            with self.subTest(field=field):
                self.component()[field] = bad
                with self.assertRaises(ValueError):
                    self.invoke()
        self.component()
        self.row['component_release_evidence'] = {}
        self.row['repository_release_ready'] = True
        with self.assertRaises(ValueError):
            self.invoke()

    def test_component_still_requires_common_checks(self):
        self.component()
        self.row['repository_merge_gate_ready'] = False
        with self.assertRaises(ValueError):
            self.invoke()

    def test_pr_verdict(self):
        self.row['owner_attestation_required_for_exact_head']=True
        with self.assertRaises(ValueError):self.invoke()

    def test_failed_check(self):
        self.row['critical_checks']['DFSB neutral exact source contract']['conclusion']='failure'
        with self.assertRaises(ValueError):self.invoke()

    def test_missing_dfsb_check(self):
        self.row['critical_checks']={'unrelated':{'status':'completed','conclusion':'success'}}
        with self.assertRaisesRegex(ValueError, 'DFSB exact source check missing'):self.invoke()

    def test_version(self):
        with self.assertRaises(ValueError):self.invoke('0.4.21')


class ArtifactLayoutTests(unittest.TestCase):
    def test_flat_and_nested_artifacts(self):
        from resolve_artifact_root import resolve
        for prefix in ('', 'home/runner/work/WordPress/WordPress'):
            with tempfile.TemporaryDirectory() as tmp:
                root = Path(tmp)
                folder = root / prefix
                folder.mkdir(parents=True, exist_ok=True)
                names = ['MAD4B-RELEASE-VERDICT.json', 'first-party-verdict-binding.json']
                for name in names:
                    (folder / name).write_text('{}')
                self.assertEqual(resolve(root, names), folder)

    def test_missing_duplicate_split_and_symlink(self):
        from resolve_artifact_root import resolve
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            a = root / 'a'
            b = root / 'b'
            a.mkdir()
            b.mkdir()
            names = ['verdict.json', 'binding.json']
            (a / names[0]).write_text('{}')
            with self.assertRaisesRegex(ValueError, 'missing or ambiguous'):
                resolve(root, names)
            (b / names[1]).write_text('{}')
            with self.assertRaisesRegex(ValueError, 'not co-located'):
                resolve(root, names)
            (a / names[1]).write_text('{}')
            with self.assertRaisesRegex(ValueError, 'missing or ambiguous'):
                resolve(root, names)
            (b / names[1]).unlink()
            (b / 'link').symlink_to(a, target_is_directory=True)
            with self.assertRaisesRegex(ValueError, 'unsafe symlink'):
                resolve(root, names)


class WorkflowScopeTests(unittest.TestCase):
    def test_verdict_requires_dfsb_exact_source_check(self):
        root = Path(__file__).resolve().parents[1]
        verdict = (root / '.github/workflows/mad4b-release-verdict.yml').read_text()
        neutral = (root / '.github/workflows/dfsb-neutral-source-ci.yml').read_text()
        self.assertIn("required = list(required) + ['DFSB neutral exact source contract']", verdict)
        self.assertIn("'dfsb_check_required': dfsb_required", verdict)
        self.assertIn('name: DFSB neutral exact source contract', neutral)
        for section in (neutral.split('  push:\n', 1)[1].split('  pull_request:\n', 1)[0],
                        neutral.split('  pull_request:\n', 1)[1].split('  workflow_dispatch:', 1)[0]):
            for pattern in ('wp-content/plugins/dynamic-filter-seo-bridge/**', 'tools/dfsb-neutral/**',
                            'tests/dfsb-repository-verdict-binding.py'):
                self.assertIn("      - '" + pattern + "'", section.splitlines())

    def test_push_uses_immutable_before(self):
        workflow = (Path(__file__).resolve().parents[1] / '.github/workflows/mad4b-release-verdict.yml').read_text()
        job = workflow.split('  attest-first-party-dfsb:', 1)[1]
        self.assertIn('PUSH_BASE_SHA: ${{ github.event.before }}', job)
        self.assertIn('git merge-base --is-ancestor "$PUSH_BASE_SHA" "$SOURCE_SHA"', job)
        self.assertIn('git diff --name-only "$PUSH_BASE_SHA" "$SOURCE_SHA"', job)
        self.assertNotIn('git diff --name-only "$BASE_SHA" "$SOURCE_SHA"', job)
        self.assertIn('wp-content/plugins/dynamic-filter-seo-bridge/ tools/dfsb-neutral/', job)
        self.assertEqual(job.count('tools/dfsb-neutral/resolve_artifact_root.py'), 2)
        self.assertIn("github.event_name == 'push' && github.ref == 'refs/heads/master' && needs.verdict.result == 'success'", job)


class ConsumerTests(unittest.TestCase):
    """Synthetic signature-verifier fixtures; no real approval is created."""
    def setUp(self):
        BindingTests.setUp(self)
        self.record = self.invoke()
        self.binding = self.root / 'first-party-verdict-binding.json'
        self.binding.write_text(json.dumps(self.record))
        (self.root/'MAD4B-RELEASE-VERDICT.json').write_bytes(self.verdict.read_bytes())
        self.statement = {
            'subject': [{'name': p.name, 'digest': {'sha256': sha(p.read_bytes())}}
                        for p in (self.package, self.binding)],
            'predicate': {'runDetails': {'metadata': {'invocationId':
                'https://github.com/mad4bdigital-ai/WordPress/actions/runs/1/attempts/1'}}}}
        self.write_bundle()

    git = BindingTests.git
    invoke = BindingTests.invoke

    def write_bundle(self):
        import base64
        (self.root/'attestation-bundle.json').write_text(json.dumps({'dsseEnvelope':{
            'payload':base64.b64encode(json.dumps(self.statement).encode()).decode()}}))

    def consume(self, *, signature_failure=False, statement_mismatch=False, distribution_dir=None):
        from unittest.mock import patch
        from verify_repository_verdict_binding import verify
        report = json.dumps([{'verificationResult':{'statement':{} if statement_mismatch else self.statement}}])
        original_run = subprocess.run
        def invoke(args, **kwargs):
            if args[0] == 'gh':
                if signature_failure:
                    raise subprocess.CalledProcessError(1, args)
                return subprocess.CompletedProcess(args, 0, report, '')
            return original_run(args, **kwargs)
        with patch('verify_repository_verdict_binding.subprocess.run', side_effect=invoke):
            return verify(self.root, self.root, self.head, '0.4.20', 1, distribution_dir=distribution_dir)

    def test_consumer_exact_binding(self):
        result = self.consume()
        self.assertTrue(result['verified'])
        self.assertFalse(result['authorizing'])
        self.assertFalse(result['deployment_authorized'])

    def test_consumer_tampered_binding(self):
        self.record['authorizing'] = True
        self.binding.write_text(json.dumps(self.record))
        with self.assertRaisesRegex(ValueError, 'binding mismatch'):
            self.consume()

    def test_consumer_wrong_invocation(self):
        self.statement['predicate']['runDetails']['metadata']['invocationId'] = (
            'https://github.com/mad4bdigital-ai/WordPress/actions/runs/2/attempts/1')
        self.write_bundle()
        with self.assertRaisesRegex(ValueError, 'workflow invocation'):
            self.consume()

    def test_consumer_missing_binding_subject(self):
        self.statement['subject'].pop()
        self.write_bundle()
        with self.assertRaisesRegex(ValueError, 'missing exact attested subject'):
            self.consume()

    def test_consumer_modified_verdict(self):
        (self.root/'MAD4B-RELEASE-VERDICT.json').write_text(json.dumps(self.row,indent=2))
        with self.assertRaisesRegex(ValueError, 'binding mismatch'):
            self.consume()
    def test_consumer_signature_failure(self):
        with self.assertRaises(subprocess.CalledProcessError):
            self.consume(signature_failure=True)

    def test_consumer_verified_statement_mismatch(self):
        with self.assertRaisesRegex(ValueError, 'verified statement differs'):
            self.consume(statement_mismatch=True)

    def test_consumer_symlink_rejected(self):
        target = self.root / 'binding-original.json'
        self.binding.rename(target)
        self.binding.symlink_to(target)
        with self.assertRaisesRegex(ValueError, 'missing or unsafe evidence'):
            self.consume()


    def test_distribution_exact_and_idempotent(self):
        import zipfile
        out = self.root / 'distribution'
        report = self.consume(distribution_dir=out)
        asset = out / report['distribution_asset']
        self.assertIn(self.head, asset.name)
        self.assertEqual(sha(asset.read_bytes()), report['distribution_sha256'])
        self.assertEqual(self.consume(distribution_dir=out), report)
        package_asset = out / report['package_asset']
        self.assertEqual(package_asset.read_bytes(), self.package.read_bytes())
        self.assertEqual(sha(package_asset.read_bytes()), report['package_asset_sha256'])
        self.assertIn(self.head, package_asset.name)
        with zipfile.ZipFile(package_asset) as z:
            self.assertIn(self.slug + '/' + self.slug + '.php', z.namelist())
        package_asset.write_bytes(b'wrong')
        with self.assertRaisesRegex(ValueError, 'existing package asset differs'):
            self.consume(distribution_dir=out)
        package_asset.write_bytes(self.package.read_bytes())

        with zipfile.ZipFile(asset) as z:
            self.assertEqual(set(z.namelist()), {self.package.name,
                'first-party-verdict-binding.json', 'MAD4B-RELEASE-VERDICT.json',
                'attestation-bundle.json'})
            for name in z.namelist():
                self.assertEqual(z.read(name), (self.root / name).read_bytes())
        self.assertFalse(report['deployment_authorized'])
        asset.write_bytes(b'wrong')
        with self.assertRaisesRegex(ValueError, 'existing distribution asset differs'):
            self.consume(distribution_dir=out)

    def test_distribution_not_created_on_verification_failure(self):
        out = self.root / 'distribution'
        with self.assertRaises(subprocess.CalledProcessError):
            self.consume(distribution_dir=out, signature_failure=True)
        self.assertFalse(out.exists())

    def test_distribution_workflow_keeps_master_and_attestation_boundary(self):
        workflow = (Path(__file__).resolve().parents[1] / '.github/workflows/mad4b-release-verdict.yml').read_text()
        job = workflow.split('  publish-first-party-dfsb-evidence:', 1)[1]
        self.assertIn("github.event_name == 'push'", job)
        self.assertIn("github.ref == 'refs/heads/master'", job)
        self.assertIn("needs.attest-first-party-dfsb.result == 'success'", job)
        self.assertIn("needs.attest-first-party-dfsb.outputs.changed == 'true'", job)
        self.assertIn('verify_repository_verdict_binding.py', job)
        self.assertIn('cmp "$asset" "$readback/$(basename "$asset")"', job)
        self.assertNotIn('--clobber', job)

    def test_durable_asset_consumption_and_installed_parity(self):
        import zipfile
        from unittest.mock import patch
        from verify_repository_verdict_binding import verify_distribution
        out = self.root / 'distribution'
        report = self.consume(distribution_dir=out)
        asset = out / report['distribution_asset']
        with zipfile.ZipFile(self.package) as archive:
            archive.extractall(self.root / 'installed')
        installed = self.root / 'installed' / self.slug
        real_run = subprocess.run
        def run(args, **kwargs):
            if args[0] == 'gh':
                return subprocess.CompletedProcess(args, 0, json.dumps([
                    {'verificationResult': {'statement': self.statement}}]), '')
            return real_run(args, **kwargs)
        with patch('verify_repository_verdict_binding.subprocess.run', side_effect=run):
            result = verify_distribution(self.root, asset, self.head, '0.4.20', 1,
                                         installed_root=installed)
            self.assertEqual(result['installed_content']['files'], 3)
            self.assertFalse(result['deployment_authorized'])
            (installed / (self.slug + '.php')).write_bytes(b'tampered')
            with self.assertRaisesRegex(ValueError, 'installed plugin differs'):
                verify_distribution(self.root, asset, self.head, '0.4.20', 1,
                                    installed_root=installed)
            asset.write_bytes(b'changed')
            with self.assertRaisesRegex(ValueError, 'digest or source mismatch'):
                verify_distribution(self.root, asset, self.head, '0.4.20', 1)

    def test_boot_publication_requires_root_and_installed_parity(self):
        from unittest.mock import patch
        from verify_repository_verdict_binding import publish_boot_binding
        with patch('verify_repository_verdict_binding.os.geteuid', return_value=1000):
            with self.assertRaisesRegex(ValueError, 'requires root'):
                publish_boot_binding(self.root, self.package, self.head, '0.4.20', 1, self.root)
        with patch('verify_repository_verdict_binding.os.geteuid', return_value=0):
            with self.assertRaisesRegex(ValueError, 'exact installed parity'):
                publish_boot_binding(self.root, self.package, self.head, '0.4.20', 1, None)
            with patch('verify_repository_verdict_binding.verify_distribution', side_effect=ValueError('invalid signature')):
                with self.assertRaisesRegex(ValueError, 'invalid signature'):
                    publish_boot_binding(self.root, self.package, self.head, '0.4.20', 1, self.root)

    def test_container_layout_discovers_exact_host_mount(self):
        from unittest.mock import patch
        from verify_repository_verdict_binding import container_layout, BOOT_BINDING_DIR
        mounts = [{'Type':'bind','Destination':'/var/www/html','Source':'/srv/site','RW':True},
                  {'Type':'bind','Destination':str(BOOT_BINDING_DIR),'Source':str(BOOT_BINDING_DIR),'RW':False}]
        row = {'Id':'a'*64,'State':{'Running':True},'Mounts':mounts}
        def inspect(*args, **kwargs):
            return subprocess.CompletedProcess(args, 0, json.dumps([row]), '')
        with patch('verify_repository_verdict_binding.subprocess.run', side_effect=inspect):
            result = container_layout('php-test')
            self.assertEqual(result['installed_root'], '/srv/site/wp-content/plugins/dynamic-filter-seo-bridge')
            self.assertTrue(result['binding_mount_ready'])
            mounts[1]['RW'] = True
            self.assertFalse(container_layout('php-test')['binding_mount_ready'])
            mounts[1]['RW'] = False
            mounts[1]['Source'] = '/srv/untrusted'
            self.assertFalse(container_layout('php-test')['binding_mount_ready'])
            mounts.pop()
            self.assertFalse(container_layout('php-test')['binding_mount_ready'])
            mounts.append({'Type':'bind','Destination':'/var/www/html/wp-content/plugins/dynamic-filter-seo-bridge/assets',
                           'Source':'/srv/override','RW':False})
            with self.assertRaisesRegex(ValueError, 'nested mount'):
                container_layout('php-test')

    def test_container_publication_requires_safe_mount_and_runtime_readback(self):
        from unittest.mock import patch
        from verify_repository_verdict_binding import publish_container_binding
        layout = {'container_id':'a'*64,'installed_root':'/srv/site','binding_mount_ready':False}
        with patch('verify_repository_verdict_binding.container_layout', return_value=layout), \
             patch('verify_repository_verdict_binding.publish_boot_binding') as publish:
            with self.assertRaisesRegex(ValueError, 'read-only'):
                publish_container_binding(self.root, self.package, self.head, '0.4.20', 1, 'php-test')
            publish.assert_not_called()
            layout['binding_mount_ready']=True
            publish.return_value={'boot_binding_sha256':'a'*64,'deployment_authorized':False}
            with patch('verify_repository_verdict_binding.subprocess.run',
                       return_value=subprocess.CompletedProcess([],0,'b'*64,'')):
                with self.assertRaisesRegex(ValueError, 'readback mismatch'):
                    publish_container_binding(self.root, self.package, self.head, '0.4.20', 1, 'php-test')
            with patch('verify_repository_verdict_binding.subprocess.run',
                       return_value=subprocess.CompletedProcess([],0,'a'*64,'')):
                result=publish_container_binding(self.root, self.package, self.head, '0.4.20', 1, 'php-test')
                self.assertTrue(result['runtime_binding_readback_verified'])
                self.assertFalse(result['deployment_authorized'])

    def test_distribution_rejects_extra_members(self):
        import zipfile
        from verify_repository_verdict_binding import verify_distribution
        out = self.root / 'distribution'
        report = self.consume(distribution_dir=out)
        asset = out / report['distribution_asset']
        with zipfile.ZipFile(asset, 'a') as archive:
            archive.writestr('../unexpected', b'bad')
        changed = out / f'dfsb-verdict-evidence-{self.head}-{sha(asset.read_bytes())}.zip'
        asset.rename(changed)
        with self.assertRaisesRegex(ValueError, 'unexpected distribution members'):
            verify_distribution(self.root, changed, self.head, '0.4.20', 1)


if __name__ == '__main__':
    unittest.main()
