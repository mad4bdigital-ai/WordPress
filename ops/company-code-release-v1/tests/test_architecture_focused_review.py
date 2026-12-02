import pathlib,subprocess,sys,tempfile,unittest
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))
from architecture_review import focused_review
from architecture_inventory import inventory
from plugin_portability_review import CATALOG
class FocusedReviewTest(unittest.TestCase):
 def test_focus_cache_and_no_global_claim(self):
  with tempfile.TemporaryDirectory() as directory:
   root=pathlib.Path(directory);cache=root/'cache'
   def git(*args):return subprocess.check_output(['git','-C',directory,*args],text=True).strip()
   git('init','-q');git('config','user.name','Fixture');git('config','user.email','fixture@example.invalid')
   for name,content in [('provider','<?php class WantedProvider {} add_action("init","boot");'),('other','<?php get_option("unrelated");')]:
    p=root/'wp-content/plugins'/name/'main.php';p.parent.mkdir(parents=True);p.write_text(content)
   p=root/CATALOG;p.parent.mkdir(parents=True);p.write_text('{"components":[]}')
   git('add','.');git('commit','-qm','fixture');sha=git('rev-parse','HEAD')
   first=focused_review(root,sha,['WantedProvider'],cache)
   second=focused_review(root,sha,['WantedProvider'],cache)
   self.assertEqual(first['state'],'FOCUSED_EVIDENCE')
   self.assertEqual(len(first['inventory']['files']),1)
   self.assertEqual(second['inventory']['persistent_cache_hits'],1)
   self.assertFalse(second['repository_coverage_complete'])
   self.assertFalse(second['transfer_authorized'])
   self.assertEqual(focused_review(root,sha,['NoSuchProvider'],cache)['state'],'NO_SOURCE_CANDIDATES')
   with self.assertRaises(ValueError):focused_review(root,'HEAD',['WantedProvider'],cache)
   scoped=inventory(root,sha,paths=['wp-content/plugins/missing/main.php'])
   self.assertEqual(scoped['gaps'][0]['reason'],'FOCUSED_SOURCE_NOT_FOUND')
   with self.assertRaises(ValueError):inventory(root,sha,paths=[])
