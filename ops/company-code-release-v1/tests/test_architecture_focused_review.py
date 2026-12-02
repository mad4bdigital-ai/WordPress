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

 def test_ajax_focus_expands_transitive_dependency_and_hook(self):
  with tempfile.TemporaryDirectory() as directory:
   root=pathlib.Path(directory)
   def git(*args):return subprocess.check_output(['git','-C',directory,*args],text=True).strip()
   git('init','-q');git('config','user.name','Fixture');git('config','user.email','fixture@example.invalid')
   sources={
    'first/main.php':"<?php function render(){ helper(); } add_action('wp_ajax_nopriv_fixture','render');",
    'second/main.php':"<?php function helper(){ do_action('fixture_render'); }",
    'third/main.php':"<?php function subscriber(){ persist(); } add_action('fixture_render','subscriber');",
    'fourth/main.php':"<?php function persist(){ wp_insert_post([]); }",
    'unrelated/main.php':"<?php function unrelated(){ update_option('private',1); }"}
   for name,body in sources.items():
    p=root/'wp-content/plugins'/name;p.parent.mkdir(parents=True);p.write_text(body)
   p=root/CATALOG;p.parent.mkdir(parents=True);p.write_text('{"components":[]}')
   git('add','.');git('commit','-qm','fixture');sha=git('rev-parse','HEAD')
   r=focused_review(root,sha,['wp_ajax_nopriv_fixture'],max_rounds=4,max_files=20)
   self.assertEqual(r['dependency_expansion']['initial_files'],1)
   self.assertEqual(len(r['inventory']['files']),4)
   call=r['ajax_effect_review']['callable_review'][0]
   self.assertEqual({x['symbol'] for x in call['visited']},{'render','helper','subscriber','persist'})
   self.assertEqual([x['effect'] for x in call['effects']],['WRITE'])
   self.assertFalse(r['repository_coverage_complete'])
   self.assertFalse(call['read_only_certified'])
   limited=focused_review(root,sha,['wp_ajax_nopriv_fixture'],max_rounds=4,max_files=2)
   self.assertEqual(len(limited['inventory']['files']),2)
   self.assertTrue(limited['dependency_expansion']['truncated'])

 def test_runtime_seed_outside_lexical_scope(self):
  with tempfile.TemporaryDirectory() as directory:
   root=pathlib.Path(directory)
   def git(*args):return subprocess.check_output(['git','-C',directory,*args],text=True).strip()
   git('init','-q');git('config','user.name','Fixture');git('config','user.email','fixture@example.invalid')
   path='wp-content/plugins/target/selected.php'
   p=root/path;p.parent.mkdir(parents=True);p.write_text("<?php function selected(){ persist(); }")
   p=root/'wp-content/plugins/dependency/main.php';p.parent.mkdir(parents=True);p.write_text("<?php function persist(){ wp_update_post([]); }")
   p=root/CATALOG;p.parent.mkdir(parents=True);p.write_text('{"components":[]}')
   git('add','.');git('commit','-qm','fixture');sha=git('rev-parse','HEAD')
   hook='wp_ajax_nopriv_fixture'
   receipt={'contract':'mad4b.native-selected-callable-observation.v1','hook':hook,'symbol':'selected','path':path,
    'blob':git('rev-parse',sha+':'+path),'authorizing':False,'read_only_certified':False}
   r=focused_review(root,sha,[hook],observed_targets=[receipt])
   self.assertEqual(len(r['inventory']['files']),2)
   self.assertEqual({x['symbol'] for x in r['ajax_effect_review']['callable_review'][0]['visited']},{'selected','persist'})
   self.assertFalse(r['transfer_authorized'])
   with self.assertRaises(ValueError):focused_review(root,sha,[hook],observed_targets=[{**receipt,'blob':'a'*40}])


 def test_type_and_trait_dependencies_discovered_across_files(self):
  with tempfile.TemporaryDirectory() as directory:
   root=pathlib.Path(directory)
   def git(*args):return subprocess.check_output(['git','-C',directory,*args],text=True).strip()
   git('init','-q');git('config','user.name','Fixture');git('config','user.email','fixture@example.invalid')
   sources={
    'entry/main.php':"<?php function render(WriterContract $writer){ $writer->write(); } add_action('wp_ajax_nopriv_fixture','render');",
    'contracts/main.php':"<?php interface WriterContract { function write(); }",
    'writer/main.php':"<?php class Writer implements WriterContract { use SharedWriter; function write(){ $this->persist(); } }",
    'shared/main.php':"<?php trait SharedWriter { function persist(){ wp_insert_post([]); } }",
    'unrelated/main.php':"<?php function unrelated(){ wp_mail('a','b','c'); }"}
   for name,body in sources.items():
    p=root/'wp-content/plugins'/name;p.parent.mkdir(parents=True);p.write_text(body)
   p=root/CATALOG;p.parent.mkdir(parents=True);p.write_text('{"components":[]}')
   git('add','.');git('commit','-qm','fixture');sha=git('rev-parse','HEAD')
   r=focused_review(root,sha,['wp_ajax_nopriv_fixture'],max_rounds=4,max_files=20)
   self.assertEqual(len(r['inventory']['files']),4)
   row=r['ajax_effect_review']['callable_review'][0]
   self.assertTrue({'writer::write','sharedwriter::persist'}<={v['symbol'] for v in row['visited']})
   self.assertEqual({e['effect'] for e in row['effects']},{'WRITE'})
   self.assertTrue(any(g['reason']=='RECEIVER_TYPE_CANDIDATE_UNVERIFIED' for g in row['gaps']))
   self.assertFalse(row['read_only_certified'])
