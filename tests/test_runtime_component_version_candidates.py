import pathlib,tempfile,subprocess,unittest
from runtime_component_version_candidates import candidate_edits
from generic_plugin_source_review import SourceReviewError
from runtime_component_candidate_set import build_set
import io,zipfile
class Test(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.addCleanup(self.t.cleanup);self.r=pathlib.Path(self.t.name)
  self.git('init','-q');self.git('config','user.name','Fixture');self.git('config','user.email','fixture@example.invalid')
 def git(self,*a):return subprocess.check_output(['git','-C',str(self.r),*a],stderr=subprocess.PIPE).decode().strip()
 def put(self,n,v='1.2.3',extra=''):
  p=self.r/'wp-content/plugins'/n;p.mkdir(parents=True,exist_ok=True)
  (p/(n+'.php')).write_text("<?php\n/**\n * Plugin Name: "+n+"\n * Version: "+v+"\n */\nclass C {const VERSION='"+v+"';}\n"+extra)
 def commit(self):self.git('add','.');self.git('commit','-qm','fixture');return self.git('rev-parse','HEAD')
 def test_exact_edits(self):
  self.put('mad4b-a');a=self.commit();self.put('mad4b-a',extra="// 1.2.3 stays\nclass D {const VERSION='contract.v1';}");b=self.commit()
  x=candidate_edits(self.r,a,b,['mad4b-a']);e=next(iter(x['edits'].values()))
  self.assertIn(b'Version: 1.2.4',e['content']);self.assertIn(b"VERSION='1.2.4'",e['content']);self.assertIn(b'// 1.2.3 stays',e['content']);self.assertIn(b'contract.v1',e['content']);self.assertFalse(x['release_certified'])
 def test_asset_revision_is_not_rewritten(self):
  self.put('mad4b-a',extra="define('FIXTURE_ASSET_VERSION','1.2.3');")
  a=self.commit();self.put('mad4b-a',extra="define('FIXTURE_ASSET_VERSION','1.2.3'); // changed")
  b=self.commit();e=next(iter(candidate_edits(self.r,a,b,['mad4b-a'])['edits'].values()))
  self.assertIn(b"FIXTURE_ASSET_VERSION','1.2.3'",e['content'])
  self.assertIn(b"VERSION='1.2.4'",e['content'])
 def test_nonstandard_entry_end_to_end(self):
  self.put('commerce-composition')
  p=self.r/'wp-content/plugins/commerce-composition'
  (p/'commerce-composition.php').rename(p/'composition.php')
  a=self.commit()
  (p/'part.css').write_text('a{}')
  b=self.commit()
  edits=candidate_edits(self.r,a,b,['commerce-composition'])
  path='wp-content/plugins/commerce-composition/composition.php'
  self.assertEqual(list(edits['edits']),[path])
  (self.r/path).write_bytes(edits['edits'][path]['content'])
  c=self.commit()
  receipt,archives=build_set(self.r,c,edits)
  self.assertFalse(receipt['installation_authorized'])
  self.assertEqual(receipt['component_artifacts'][0]['source_entry_path'],path)
  with zipfile.ZipFile(io.BytesIO(archives['commerce-composition'])) as z:
   self.assertIn('commerce-composition/composition.php',z.namelist())
  altered=dict(edits,edits={path:dict(edits['edits'][path],from_version='9.9.9')})
  with self.assertRaisesRegex(SourceReviewError,'CANDIDATE_PREIMAGE_ENTRY_MISMATCH'):build_set(self.r,c,altered)
 def test_unchanged(self):
  self.put('mad4b-a');a=self.commit()
  with self.assertRaisesRegex(SourceReviewError,'VERSION_REVIEW_REQUIRED'):candidate_edits(self.r,a,a,['mad4b-a'])
 def test_protected(self):
  self.put('mad4b-site-control-plane');a=self.commit()
  with self.assertRaisesRegex(SourceReviewError,'PROTECTED_OR_UNKNOWN_COMPONENT'):candidate_edits(self.r,a,a,['mad4b-site-control-plane'])
 def test_duplicate(self):
  self.put('mad4b-a');a=self.commit()
  with self.assertRaisesRegex(SourceReviewError,'COMPONENT_SELECTION_INVALID'):candidate_edits(self.r,a,a,['mad4b-a','mad4b-a'])
if __name__=='__main__':unittest.main(verbosity=2)
