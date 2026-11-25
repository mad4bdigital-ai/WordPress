import unittest,tempfile,subprocess,json
from pathlib import Path
import source_preflight as p
P=json.loads((Path(__file__).resolve().parents[1] / 'policy.json').read_text())
class Test(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.r=Path(self.t.name);self.git('init');self.f=self.r/'wp-content/plugins/mad4b-site-control-plane/main.php';self.f.parent.mkdir(parents=True);self.f.write_text('x');self.mu=self.r/'wp-content/mu-plugins';self.mu.mkdir();(self.mu/'mad4b-main.php').write_text('x');self.real=self.r/'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets';self.real.mkdir(parents=True);(self.real/'x.js').write_text('x')
 def tearDown(self):self.t.cleanup()
 def git(self,*a):return subprocess.check_output(['git','-C',str(self.r),*a],stderr=subprocess.DEVNULL).decode().strip()
 def commit(self):self.git('add','.');self.git('-c','user.email=test@example.test','-c','user.name=Fixture','commit','-m','fixture');return self.git('rev-parse','HEAD')
 def mirror(self,s):a=self.mu/'assets';a.mkdir();(a/'x.js').write_text(s)
 def test_canonical(self):i,_=p.archive_git(self.r,self.commit(),P);self.assertEqual(i['mu/assets/x.js'],p.digest(b'x'))
 def test_same_mirror(self):self.mirror('x');i,_=p.archive_git(self.r,self.commit(),P);self.assertEqual(len(i),3)
 def test_conflicting_mirror(self):self.mirror('y');self.assertRaisesRegex(p.Blocked,'git_source_alias_content_conflict',p.archive_git,self.r,self.commit(),P)
 def test_physical_budget(self):self.mirror('x');self.assertRaises(p.Blocked,p.archive_git,self.r,self.commit(),{**P,'max_files':3})
 def test_live_alias_parity(self):sha=self.commit();(self.mu/'assets').symlink_to(self.real,target_is_directory=True);i,_=p.archive_git(self.r,sha,P);self.assertEqual(i,p.inventory_live(self.r,P))
 def test_no_unknown_roots(self):self.assertIsNone(p.git_source_path('wp-content/plugins/other/legacy-mu-tree/assets/x.js'))
 def test_path_escape(self):self.assertRaises(p.Blocked,p.git_source_path,'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/../x.js')
if __name__=='__main__':unittest.main(verbosity=2)
