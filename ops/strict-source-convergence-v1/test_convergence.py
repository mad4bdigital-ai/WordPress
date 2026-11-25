import copy,json,pathlib,unittest
from convergence import plan,canonical,sha
P=pathlib.Path(__file__).parent
class Tests(unittest.TestCase):
 def fixture(self):
  policy=json.loads((P/'policy.json').read_text());s='a'*40;d='a'*64;e='b'*64
  row={'path':'wp-content/plugins/mad4b-platform/core.php','source_sha256':d,'live_sha256':None};o={'path':'mu/example.php','selected_sha256':d,'target_sha256':e,'category':'site_role_overlay'}
  base={'source':{'immutable_git_sha':s,'package_manifest':{'present':True,'self_digest_valid':True,'source_commit_matches_pin':True,'missing_or_mismatched':0}},'targets':{k:{'reconciliation':{'reconciliation_actions':[o],'reconciliation_plan_sha256':d}} for k in policy['scope_targets']}}
  raw=canonical(base);r={'contract':'mad4b.expanded-commercial-inventory.v1','source_commit':s,'release_authorized':False,'authorization_gate_modified':False,'baseline_receipt_sha256':sha(raw),'source_excluded_paths':[],'targets':{k:{'differences':[copy.deepcopy(row)],'original_differences':[copy.deepcopy(o)],'original_plan_sha256':d,'difference_count':1,'original_difference_count':1,'combined_difference_count':2,'inventory_sha256':e,'live_excluded_paths':[]} for k in policy['scope_targets']}};return r,base,raw,policy
 def test_batch(self):
  x=plan(*self.fixture());self.assertEqual(x['open_site_differences'],4);self.assertEqual(x['unique_open_paths'],2);self.assertFalse(x['release_authorized']);self.assertFalse(x['strict_parity_certified']);self.assertTrue(all(not a['closed'] for a in x['worklist']))
 def test_missing_package(self):
  x=plan(*self.fixture());self.assertEqual(x['worklist'][0]['action'],'PLAN_CANONICAL_PACKAGE_INSTALL')
 def test_original_contract(self):
  x=plan(*self.fixture());self.assertEqual(x['worklist'][1]['action'],'RECONCILE_ORIGINAL_CONTRACT_REVIEW')
 def test_manifest(self):
  r,b,_,p=self.fixture();b['source']['package_manifest']['present']=False;raw=canonical(b);r['baseline_receipt_sha256']=sha(raw);self.assertFalse(plan(r,b,raw,p)['source_manifest_matches_commit'])
 def test_baseline_tamper(self):
  r,b,raw,p=self.fixture();self.assertRaises(ValueError,plan,r,b,raw+b' ',p)
 def test_target_missing(self):
  r,b,raw,p=self.fixture();del r['targets']['wayfa'];self.assertRaises(ValueError,plan,r,b,raw,p)
 def test_counts(self):
  r,b,raw,p=self.fixture();r['targets']['wayfa']['difference_count']=2;self.assertRaises(ValueError,plan,r,b,raw,p)
 def test_duplicate(self):
  r,b,raw,p=self.fixture();t=r['targets']['wayfa'];t['differences']*=2;t['difference_count']=2;t['combined_difference_count']=3;self.assertRaises(ValueError,plan,r,b,raw,p)
 def test_unsafe_path(self):
  r,b,raw,p=self.fixture();r['targets']['wayfa']['differences'][0]['path']='wp-content/plugins/../bad';self.assertRaises(ValueError,plan,r,b,raw,p)
 def test_no_semantic_waiver(self):
  r,b,raw,p=self.fixture();p['semantic_equivalence_closes_physical_drift']=True;self.assertRaises(ValueError,plan,r,b,raw,p)
 def test_no_autodeploy(self):
  r,b,raw,p=self.fixture();p['auto_deploy']=True;self.assertRaises(ValueError,plan,r,b,raw,p)
 def test_live_only_shared(self):
  r,b,raw,p=self.fixture()
  for t in r['targets'].values():t['differences'][0].update(source_sha256=None,live_sha256='b'*64)
  self.assertEqual(plan(r,b,raw,p)['worklist'][0]['action'],'RECOVER_SHARED_LIVE_SOURCE_WITH_PROVENANCE')
 def test_no_cert_on_zero_observed_drift(self):
  r,b,_,p=self.fixture()
  for k,t in r['targets'].items():
   t.update(differences=[],original_differences=[],difference_count=0,original_difference_count=0,combined_difference_count=0);b['targets'][k]['reconciliation']['reconciliation_actions']=[]
  raw=canonical(b);r['baseline_receipt_sha256']=sha(raw);x=plan(r,b,raw,p);self.assertEqual(x['open_site_differences'],0);self.assertFalse(x['strict_parity_certified']);self.assertFalse(x['release_authorized'])
if __name__=='__main__':unittest.main(verbosity=2)
