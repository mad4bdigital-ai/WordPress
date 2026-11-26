import unittest,copy
from plan import build,build_fleet,canonical_digest
class TestPlanner(unittest.TestCase):
 def setUp(self):
  self.rows=[{'path':'mu/shared.php','difference':'live_only_preserve','category':'site_role_overlay','target_sha256':'a','selected_sha256':None},{'path':'mu/variant.php','difference':'live_only_preserve','category':'site_role_overlay','target_sha256':'b','selected_sha256':None},{'path':'mu/untracked.php','difference':'live_only_preserve','category':'site_role_overlay','target_sha256':'c','selected_sha256':None},{'path':'plugin/new.php','difference':'not_installed_on_target','category':'shared_component','target_sha256':None,'selected_sha256':'d'},{'path':'plugin/current.php','difference':'different_contents','category':'security_or_governance','target_sha256':'e','selected_sha256':'f'}]
  self.receipt={'source':{'immutable_git_sha':'fixture'},'targets':{'toursdev':{'site_inventory_sha256':'i','reconciliation':{'reconciliation_delta_count':5,'reconciliation_plan_sha256':'p','reconciliation_actions':self.rows}}}}
  self.history={'rows':[{'path':r['path'],'target_sha256':r['target_sha256'],'matches':[{'sha':'fixture-ref'}]} for r in (self.rows[0],self.rows[1],self.rows[4])]};self.peer={'mu/shared.php':'a','mu/variant.php':'other'}
 def test_all_lanes(self):
  r=build(self.receipt,self.history,self.peer);self.assertEqual(len(r['lane_counts']),5);self.assertEqual(r['open_conflicts'],5)
 def test_no_authorization(self):
  r=build(self.receipt,self.history,self.peer);self.assertFalse(r['authorizing']);self.assertFalse(r['certification_performed']);self.assertFalse(r['release_admission_changed']);self.assertTrue(all(x['disposition']=='OPEN' for x in r['rows']))
 def test_stale_history_not_reused(self):
  self.history['rows'][0]['target_sha256']='old';r=build(self.receipt,self.history,self.peer);self.assertEqual(r['rows'][0]['historical_ref_matches'],0);self.assertEqual(r['rows'][0]['lane'],'recover_untracked_source_provenance')
 def test_duplicate(self):
  self.rows[1]['path']=self.rows[0]['path'];self.assertRaises(ValueError,build,self.receipt,self.history,self.peer)
 def test_incomplete(self):
  self.rows.pop();self.assertRaises(ValueError,build,self.receipt,self.history,self.peer)
 def test_stable_peer_digest(self):
  self.assertEqual(build(self.receipt,self.history,self.peer)['peer_inventory_sha256'],build(self.receipt,self.history,dict(reversed(list(self.peer.items()))))['peer_inventory_sha256'])
class TestFleet(unittest.TestCase):
 def setUp(self):
  self.row={'path':'plugin/a.php','difference':'different_contents','category':'shared_component','target_sha256':'a'*64,'selected_sha256':'b'*64,'automatically_reconciled':False,'default_action':'PRESERVE_TARGET_AND_REVIEW'}
  self.receipt={'contract':'mad4b.release-source-reconciliation-preflight.v1','source':{'immutable_git_sha':'c'*40},'preflight':dict.fromkeys(('automatic_deployment','automatic_merge','mutations_performed','grants_modified','eligible_for_release_approval'),False),'targets':{}}
  self.add('one',[self.row]);self.add('two',[self.row])
 def add(self,key,rows):
  self.receipt['targets'][key]={'site_inventory_sha256':'d'*64,'reconciliation':{'reconciliation_delta_count':len(rows),'reconciliation_plan_sha256':canonical_digest(rows),'reconciliation_actions':rows}}
 def test_group_exact_delta(self):
  r=build_fleet(self.receipt);self.assertEqual(r['review_groups'],1);self.assertEqual(r['shared_groups'],1);self.assertEqual(r['open_conflicts'],2);self.assertEqual(r['rows'][0]['targets'],['one','two']);self.assertFalse(r['authorizing'])
 def test_target_variant_not_shared(self):
  self.add('two',[dict(self.row,target_sha256='e'*64)]);r=build_fleet(self.receipt);self.assertEqual(r['review_groups'],2);self.assertEqual(r['shared_groups'],0)
 def test_tampered_plan_rejected(self):
  self.receipt['targets']['one']['reconciliation']['reconciliation_plan_sha256']='f'*64
  with self.assertRaises(ValueError):build_fleet(self.receipt)
 def test_preserve_disposition(self):
  self.add('two',[dict(self.row,automatically_reconciled=True)])
  with self.assertRaises(ValueError):build_fleet(self.receipt)
 def test_authorizing_receipt_rejected(self):
  self.receipt['preflight']['eligible_for_release_approval']=True
  with self.assertRaises(ValueError):build_fleet(self.receipt)
if __name__=='__main__':unittest.main(verbosity=2)
