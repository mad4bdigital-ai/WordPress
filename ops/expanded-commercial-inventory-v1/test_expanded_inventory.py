import pathlib,tempfile,unittest,subprocess
import expanded_inventory as m
class Tests(unittest.TestCase):
 def test_alias(self):self.assertEqual(m.classification('mad4b-commerce','legacy-mu-tree/shared-product-core/x.php'),'original_mu_alias')
 def test_nonalias(self):self.assertEqual(m.classification('mad4b-commerce','legacy-mu-tree/shared-product-core-other/x.php'),'runtime_source')
 def test_xml(self):self.assertEqual(m.classification('mad4b-pricing-registry','wpml-config.xml'),'runtime_source')
 def test_development(self):self.assertEqual(m.classification('mad4b-pricing-registry','tests/x.php'),'development')
 def test_backup(self):self.assertEqual(m.classification('mad4b-commerce','x.before-20261124.php'),'backup_candidate')
 def test_path_traversal(self):
  with self.assertRaises(ValueError):m.classification('mad4b-commerce','../x.php')
 def test_diff(self):
  p='wp-content/plugins/mad4b-pricing-registry/';r=m.compare({p+'a.php':'a',p+'b.php':'b',p+'c.php':'c'},{p+'a.php':'a',p+'b.php':'x',p+'d.php':'d'});self.assertEqual(r['counts'],{'exact':1,'changed':1,'source_only':1,'live_only':1});self.assertTrue(all(not x['automatically_reconciled'] for x in r['differences']))
 def test_unreviewed_symlink(self):
  with tempfile.TemporaryDirectory() as d:
   base=pathlib.Path(d)/'wp-content/plugins/mad4b-commerce';base.mkdir(parents=True);(base/'bad.php').symlink_to('/etc/passwd')
   with self.assertRaises(ValueError):m.live(pathlib.Path(d))
 def test_known_runtime_alias(self):
  with tempfile.TemporaryDirectory() as d:
   root=pathlib.Path(d);base=root/'wp-content/plugins/mad4b-commerce/legacy-mu-tree';base.mkdir(parents=True);currency=root/'wp-content/mu-plugins/currency-data';currency.mkdir(parents=True);(currency/'private.json').write_text('{}');(base/'currency-data').symlink_to(currency);a,e,p,x=m.live(root);self.assertEqual(a,{});self.assertEqual(e['runtime_currency_data_alias'],1)
 def test_source_and_live(self):
  with tempfile.TemporaryDirectory() as d:
   root=pathlib.Path(d);p=root/'wp-content/plugins/mad4b-pricing-registry';p.mkdir(parents=True);(p/'main.php').write_text('<?php\n');(p/'wpml-config.xml').write_text('<wpml-config/>');subprocess.run(['git','init','-q',d],check=True);subprocess.run(['git','-C',d,'add','.'],check=True);subprocess.run(['git','-C',d,'-c','user.name=QA','-c','user.email=qa@example.test','commit','-qm','fixture'],check=True);c=m.git(root,'rev-parse','HEAD').decode().strip();a,_,_,_=m.source(root,c);b,_,_,_=m.live(root);self.assertEqual(a,b);self.assertEqual(len(a),2)
if __name__=='__main__':unittest.main(verbosity=2)
