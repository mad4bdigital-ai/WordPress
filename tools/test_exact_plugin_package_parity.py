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
