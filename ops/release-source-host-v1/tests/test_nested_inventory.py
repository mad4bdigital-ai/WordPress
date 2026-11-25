import unittest,tempfile,subprocess,json
from pathlib import Path
import source_preflight as p
POLICY=json.loads((Path(__file__).resolve().parents[1] / 'policy.json').read_text())
class Tests(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.root=Path(self.t.name);self.mu=self.root/'wp-content/mu-plugins';self.mu.mkdir(parents=True);self.plugin=self.root/'wp-content/plugins/mad4b-site-control-plane';self.plugin.mkdir(parents=True);(self.plugin/'main.php').write_text('<?php');self.dir=self.mu/'mad4b-navigation-lazy-listings';self.dir.mkdir();(self.dir/'navigation.a.js').write_text('a');(self.dir/'old.js.bak').write_text('x');(self.dir/'nested').mkdir();(self.dir/'nested/main.css').write_text('css');(self.mu/'mad4b-source-preflight').mkdir();(self.mu/'mad4b-source-preflight/status.json').write_text('generated')
 def tearDown(self):self.t.cleanup()
 def test_nested(self):
  i=p.inventory_live(self.root,POLICY);self.assertEqual(i['mu/mad4b-navigation-lazy-listings/navigation.a.js'],p.digest(b'a'));self.assertIn('mu/mad4b-navigation-lazy-listings/nested/main.css',i);self.assertEqual(len(i),3)
 def test_changed(self):
  a=p.inventory_live(self.root,POLICY);(self.dir/'navigation.a.js').write_text('b');b=p.inventory_live(self.root,POLICY);r=p.reconcile(a,b,POLICY);self.assertEqual(r['changed'],1);self.assertFalse(r['preflight_conflict_free']);self.assertEqual(r['protected_conflicts'],1)
 def test_symlink_denied(self):
  (self.dir/'bad.js').symlink_to(self.plugin/'main.php');self.assertRaises(p.Blocked,p.inventory_live,self.root,POLICY)
 def test_wrong_alias(self):
  (self.mu/'assets').symlink_to(self.plugin,target_is_directory=True);self.assertRaises(p.Blocked,p.inventory_live,self.root,POLICY)
 def test_allowed_alias(self):
  a=self.root/'wp-content/plugins/mad4b-platform/legacy-mu-tree/assets';a.mkdir(parents=True);(a/'good.js').write_text('good');(self.mu/'assets').symlink_to(a,target_is_directory=True);self.assertIn('mu/assets/good.js',p.inventory_live(self.root,POLICY))
 def test_limits(self):self.assertRaises(p.Blocked,p.inventory_live,self.root,{**POLICY,'max_files':2})
 def test_git_live_parity(self):
  def git(*a):return subprocess.check_output(['git','-C',str(self.root),*a],stderr=subprocess.DEVNULL).decode().strip()
  git('init');git('add','.');git('-c','user.email=test@example.test','-c','user.name=Fixture','commit','-m','fixture');sha=git('rev-parse','HEAD');a,_=p.archive_git(self.root,sha,POLICY);self.assertEqual(a,p.inventory_live(self.root,POLICY))
 def test_unsafe(self):
  self.assertRaises(p.Blocked,p.safe_path,'wp-content/mu-plugins/assets/../x.js');self.assertIsNone(p.safe_path('wp-content/mu-plugins/includes/.secret.json'));self.assertIsNone(p.safe_path('wp-content/mu-plugins/currency-data/current.json'))
if __name__=='__main__':unittest.main(verbosity=2)
