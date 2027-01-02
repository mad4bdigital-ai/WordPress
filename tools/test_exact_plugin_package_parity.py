import hashlib,json,subprocess,tempfile,unittest,zipfile
from pathlib import Path
from verify_reconcile_package_parity import verify_exact_git_package

class ExactPackageParity(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name)
        self.slug='mad4b-fixture'
        self.src=self.root/'wp-content/plugins'/self.slug
        (self.src/'tests').mkdir(parents=True)
        (self.src/'main.php').write_bytes(b'<?php // fixture')
        (self.src/'tests/unit.php').write_bytes(b'<?php // test')
        self.git('init','-q')
        self.git('add','.')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture')
        self.head=self.git('rev-parse','HEAD').decode().strip()
        self.archive=self.root/'candidate.zip'
    def git(self,*args):
        return subprocess.check_output(['git','-C',str(self.root),*args])
    def package(self,rows):
        with zipfile.ZipFile(self.archive,'w') as z:
            for key,value in rows:z.writestr(self.slug+'/'+key,value)
    def verify(self,candidate=True):
        return verify_exact_git_package(self.root,self.archive,self.slug,self.head,candidate=candidate)
    def test_candidate_exact_git_not_worktree(self):
        self.package([('main.php',b'<?php // fixture')])
        (self.src/'main.php').write_text('changed worktree')
        self.assertEqual(self.verify()['verified_files'],1)
    def test_full_versioned_package(self):
        self.package([('main.php',b'<?php // fixture'),('tests/unit.php',b'<?php // test')])
        self.assertEqual(self.verify(False)['verified_files'],2)
        with self.assertRaisesRegex(ValueError,'EXACT_PACKAGE_DRIFT'):self.verify()
    def test_missing_extra_changed(self):
        for rows in [[],[('main.php',b'wrong')],[('main.php',b'<?php // fixture'),('extra.php',b'extra')]]:
            with self.subTest(rows=rows):
                self.package(rows)
                with self.assertRaisesRegex(ValueError,'EXACT_PACKAGE_DRIFT'):self.verify()
    def test_unsafe_member(self):
        self.package([('../outside.php',b'wrong')])
        with self.assertRaisesRegex(ValueError,'UNSAFE_OR_DUPLICATE'):self.verify()


class DfsbPackageParity(unittest.TestCase):
    git = ExactPackageParity.git
    package = ExactPackageParity.package

    def setUp(self):
        ExactPackageParity.setUp(self)
        old = self.src
        self.slug = 'dynamic-filter-seo-bridge'
        self.src = old.parent / self.slug
        old.rename(self.src)
        self.main = b'<?php\n/**\n * Version: 0.4.20\n */\n'
        (self.src/'main.php').unlink()
        (self.src/'dynamic-filter-seo-bridge.php').write_bytes(self.main)
        self.git('add','-A')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','dfsb fixture')
        self.head = self.git('rev-parse','HEAD').decode().strip()

    def dfsb_rows(self):
        payload = [('dynamic-filter-seo-bridge.php',self.main),('tests/unit.php',b'<?php // test')]
        identity = {'contract':'etg.dfsb.embedded-build-identity.v1','git_sha':self.head,
                    'tree_sha':self.git('rev-parse','HEAD^{tree}').decode().strip(),'plugin_version':'0.4.20'}
        manifest = {'contract':'etg.dfsb.installed-content-manifest.v1','algorithm':'sha256',
                    'files':{name:hashlib.sha256(data).hexdigest() for name,data in payload}}
        return payload, identity, manifest

    def dfsb_package(self, payload, identity, manifest):
        self.package(payload+[('build-identity.json',json.dumps(identity)),
                              ('installed-content-manifest.json',json.dumps(manifest))])

    def test_dfsb_exact(self):
        self.dfsb_package(*self.dfsb_rows())
        result=verify_exact_git_package(self.root,self.archive,self.slug,self.head,dfsb_identity=True)
        self.assertTrue(result['generated_provenance_verified'])
        self.assertEqual(result['verified_files'],2)

    def test_dfsb_wrong_identity(self):
        payload, identity, manifest = self.dfsb_rows()
        identity['git_sha']='0'*40
        self.dfsb_package(payload,identity,manifest)
        with self.assertRaisesRegex(ValueError,'DFSB_BUILD_IDENTITY_MISMATCH'):
            verify_exact_git_package(self.root,self.archive,self.slug,self.head,dfsb_identity=True)

    def test_dfsb_wrong_manifest(self):
        payload, identity, manifest = self.dfsb_rows()
        manifest['files']['tests/unit.php']='0'*64
        self.dfsb_package(payload,identity,manifest)
        with self.assertRaisesRegex(ValueError,'DFSB_CONTENT_MANIFEST_MISMATCH'):
            verify_exact_git_package(self.root,self.archive,self.slug,self.head,dfsb_identity=True)

    def test_dfsb_missing_identity(self):
        self.package(self.dfsb_rows()[0])
        with self.assertRaisesRegex(ValueError,'DFSB_BUILD_IDENTITY_MISMATCH'):
            verify_exact_git_package(self.root,self.archive,self.slug,self.head,dfsb_identity=True)


class ControlPlanePackageParity(unittest.TestCase):
    git = ExactPackageParity.git
    package = ExactPackageParity.package
    verify = ExactPackageParity.verify

    def setUp(self):
        ExactPackageParity.setUp(self)
        self.slug = 'mad4b-site-control-plane'
        self.src = self.src.parent / self.slug
        self.rows = [(self.slug+'.php', b'<?php\n * Version: 0.4.250\n'),
                     ('MAD4B-RUNTIME-BUILD.txt', b'release=0.4.250\n'),
                     ('includes/a/b.php', b'<?php'), ('includes/a-unit.php', b'<?php')]
        for name, data in self.rows:
            path = self.src / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
        self.git('add', '.')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid',
                 'commit','-qm','control plane')
        self.head = self.git('rev-parse','HEAD').decode().strip()
        self.package(self.rows)

    def test_runtime_manifest_required_and_streamable(self):
        from build_control_plane_provenance import append_package_provenance, FILENAME
        with self.assertRaisesRegex(ValueError, 'PROVENANCE_SOURCE'):
            self.verify(False)
        append_package_provenance(self.archive, self.head)
        for candidate in (True, False):
            self.assertTrue(self.verify(candidate)['generated_provenance_verified'])
        with zipfile.ZipFile(self.archive) as z:
            manifest = json.loads(z.read(self.slug+'/'+FILENAME))
        for key, value in [('manifest_file_count', 0), ('package_manifest_digest', '0'*64),
                           ('package_files', list(reversed(manifest['package_files'])))]:
            self.package(self.rows + [(FILENAME, json.dumps({**manifest, key:value}))])
            with self.assertRaisesRegex(ValueError, 'PROVENANCE'):
                self.verify(False)
