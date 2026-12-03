import subprocess,tempfile,unittest
from pathlib import Path
from runtime_source_inventory import observe

class RuntimeInventoryTests(unittest.TestCase):
    def setUp(self):
        temp=tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        base=Path(temp.name)
        self.repo=base/'repo';self.repo.mkdir()
        self.runtime=base/'runtime';self.runtime.mkdir()
        for name,data in [('canonical.py','import local\n'),('different.py','x=1\n'),('local.py','x=2\n')]:
            (self.repo/name).write_text(data)
        self.git('init','-q');self.git('add','.')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture')
        self.head=self.git('rev-parse','HEAD').strip()
    def git(self,*args):
        return subprocess.check_output(['git','-C',str(self.repo),*args],text=True)
    def test_candidates_and_dependencies(self):
        for name,data in [('renamed.py','import local\n'),('different.py','x=3\n'),('local.py','x=2\n'),('test_only.py','import missing\n')]:
            (self.runtime/name).write_text(data)
        report=observe(self.runtime,self.repo,self.head)
        rows={r['file']:r for r in report['files']}
        self.assertEqual(rows['renamed.py']['byte_candidates'],['canonical.py'])
        self.assertEqual(rows['renamed.py']['local_static_imports'],['local.py'])
        self.assertEqual(rows['different.py']['state'],'same_name_different_bytes')
        self.assertEqual(rows['test_only.py']['state'],'no_named_or_byte_candidate')
        self.assertEqual(report['static_local_edges'],1)
        self.assertFalse(report['ownership_verified'])
        self.assertFalse(report['write_admitted'])
    def test_exact_commit_not_worktree(self):
        (self.runtime/'local.py').write_text('x=2\n')
        (self.repo/'local.py').write_text('x=3\n')
        self.assertEqual(observe(self.runtime,self.repo,self.head)['counts'],{'exact_bytes_candidate':1})
    def test_symlink_and_parse_failure(self):
        (self.runtime/'bad.py').write_text('def ???')
        (self.runtime/'link.py').symlink_to(self.repo/'local.py')
        rows={r['file']:r for r in observe(self.runtime,self.repo,self.head)['files']}
        self.assertEqual(rows['link.py']['state'],'symlink_unobserved')
        self.assertEqual(rows['bad.py']['dependency_state'],'parse_failed')
    def test_ref_not_exact_commit(self):
        with self.assertRaises(ValueError):
            observe(self.runtime,self.repo,'HEAD')
