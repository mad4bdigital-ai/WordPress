import subprocess
import tempfile
import unittest
from pathlib import Path
from repository_guard import inspect

class GuardTests(unittest.TestCase):
    def test_repository_identity_and_worktree(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td); a=root/'a'; b=root/'b'; w=root/'w'
            def git(p,*args):
                return subprocess.check_output(['git','-C',str(p),*args],stderr=subprocess.DEVNULL,text=True).strip()
            for p in (a,b):
                p.mkdir();git(p,'init');git(p,'-c','user.name=Test','-c','user.email=test@example.invalid','commit','--allow-empty','-m','base')
            git(a,'branch','integration');git(a,'update-ref','refs/remotes/origin/master','HEAD');git(a,'worktree','add','--detach',str(w),'HEAD')
            policy={'canonical_git_common_dir':str(a/'.git'),'integration_ref':'refs/heads/integration','upstream_ref':'refs/remotes/origin/master','migration_state':'TEST'}
            self.assertEqual(inspect(a,policy)['state'],'CANONICAL_REPOSITORY')
            self.assertEqual(inspect(w,policy)['state'],'CANONICAL_REPOSITORY')
            self.assertEqual(inspect(b,policy)['state'],'BLOCKED_NONCANONICAL_REPOSITORY')
            self.assertTrue(inspect(w,policy)['upstream_ancestry_complete'])
            self.assertFalse(inspect(w,policy)['authorizing'])
