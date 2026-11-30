import importlib.util,json,unittest
from pathlib import Path
p=Path(__file__).with_name('company-original-authority-auto-recovery.py');s=importlib.util.spec_from_file_location('candidate',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class Tests(unittest.TestCase):
 def setUp(self):
  self.scopes=m.protected(m.HOST)['scopes'];self.routes=m.protected(m.ROUTER)['targets'];self.calls=[]
  m.cmd=lambda *a,**kw: self.calls.append(a) or (_ for _ in ()).throw(AssertionError('remote legacy dispatch'))
 def row(self,c,e):return {'company':c,'environment':e,'site_identity_registered':True,'original_persistent_full_wpcli_grants':1,'original_matched_pending_transport_grant_pairs':0,'original_matched_active_transport_grant_pairs':1}
 def test_remote_live_policy(self):
  for k in ('all-royal-egypt:staging','egypt-tour-gates:staging','all-royal-egypt:production','egypt-tour-gates:production','tourism-almallahgroup:production'):
   c,e=k.split(':');r=m.recover(self.row(c,e),self.scopes,{},self.routes);self.assertEqual(r['principal_model'],'signed_host_principal_v2');self.assertFalse(r['authorization_conferred']);self.assertFalse(r['legacy_issuer_fallback']);self.assertFalse(r['existing_grants_modified'])
  self.assertEqual(self.calls,[])
 def test_staging_missing_route(self):
  for c in ('all-royal-egypt','egypt-tour-gates'):self.assertEqual(m.recover(self.row(c,'staging'),self.scopes,{},self.routes)['state'],'REMOTE_HOST_V2_ROUTER_OR_READ_AUTHORITY_REQUIRED')
 def test_production_stays_unapproved(self):
  r=m.recover(self.row('all-royal-egypt','production'),self.scopes,{},self.routes);self.assertEqual(r['state'],'REMOTE_HOST_V2_SIGNED_ISSUER_ADMISSION_REQUIRED');self.assertFalse(r['grant_created'])
 def test_hold(self):
  r=m.recover(self.row('all-royal-egypt','staging'),self.scopes,{'all-royal-egypt:staging':{}},self.routes);self.assertEqual(r['state'],'AMBIGUOUS_PREVIOUS_ISSUER_ATTEMPT_HOLD')
 def test_local_not_rerouted(self):
  for c,e in [('wayfatours','production'),('tours-central','staging')]:self.assertIsNone(m.remote_principal_route(self.row(c,e),self.scopes,self.routes))
 def test_no_identity(self):
  r=self.row('all-royal-egypt','production');r['site_identity_registered']=False;self.assertEqual(m.recover(r,self.scopes,{},self.routes)['state'],'NEEDS_ORIGINAL_SIGNED_SITE_PROFILE')
 def test_identity_drift(self):
  routes=dict(self.routes);k='all-royal-egypt:production';routes[k]=dict(routes[k],site_uuid='different');self.assertEqual(m.recover(self.row(*k.split(':')),self.scopes,{},routes)['state'],'EXACT_REMOTE_HOST_PRINCIPAL_ROUTER_POLICY_DRIFT')
 def test_original_selftest(self):self.assertEqual(m.selftest()['state'],'SELFTEST_PASS')
if __name__=='__main__':unittest.main()
