import unittest
from execution_dependency_review import evaluate
class Tests(unittest.TestCase):
 def fixture(self):return ({'head_matches_candidate':False,'git_clean':True,'external_remotes_present':False},{'observations':[],'unavailable_sources':[]},{'tasks':{'source':{'pending':False,'due_in_seconds':-1,'starved':False}}})
 def test_missing_evidence(self):
  d=evaluate(*self.fixture());n={r['id']:r for r in d['nodes']};self.assertEqual(n['original305']['state'],'await_original_evidence');self.assertFalse(d['dispatch_attempted']);self.assertIn('312_313_evidence',n)
 def test_source_drift_independent_optional(self):
  n={r['id']:r for r in evaluate(*self.fixture())['nodes']};self.assertEqual(n['local_source']['state'],'candidate_review_required');self.assertEqual(n['optional:source']['state'],'due_existing_scheduler');self.assertFalse(n['optional:source']['dispatch_allowed_by_review'])
 def test_fingerprint_stable(self):
  x=self.fixture();a=evaluate(*x)['dependency_fingerprint'];x[2]['tasks']['source']['due_in_seconds']=-9;self.assertEqual(a,evaluate(*x)['dependency_fingerprint'])
 def test_history_never_current_receipt(self):
  x=self.fixture();x[1]['observations']=[{'phase':'scope_observation','scope':{'target':'wayfa:production'},'checks':{'observation_fresh':True,'original312_ready_at_observation':True,'historic_original313_verified':True},'blockers':[]} for _ in range(4)];n={r['id']:r for r in evaluate(*x)['nodes']};self.assertEqual(n['312:wayfa:production']['state'],'observed_ready');self.assertEqual(n['313:wayfa:production']['state'],'independent_current_receipt_required')
if __name__=='__main__':unittest.main()

class MaintenanceOrderTests(unittest.TestCase):
 def test_cadence_weighted(self):
  from execution_dependency_review import maintenance_order
  self.assertEqual(maintenance_order({'source':{'due':0},'faore':{'due':100}},500,{'source':900,'faore':300}),['faore','source'])
 def test_starvation_over_cadence(self):
  from execution_dependency_review import maintenance_order
  self.assertEqual(maintenance_order({'source':{'due':0},'faore':{'due':800}},1900,{'source':900,'faore':300}),['source','faore'])
 def test_retry_pending_unchanged(self):
  from execution_dependency_review import maintenance_order
  self.assertEqual(maintenance_order({'source':{'due':0,'retry_after':600},'faore':{'due':0,'pending':True},'wayfa':{'due':1}},500,{'source':900,'faore':300,'wayfa':900}),['wayfa'])
 def test_identity_changes_fingerprint(self):
  x=Tests().fixture();x[0]['registry_sha256']='a';a=evaluate(*x)['dependency_fingerprint'];x[0]['registry_sha256']='b';self.assertNotEqual(a,evaluate(*x)['dependency_fingerprint'])

class LockedSourcePolicyTests(unittest.TestCase):
 def test_development_drift_not_release_drift(self):
  x=Tests().fixture();x[0].update(release_checkout_policy='locked_release_snapshot_v1',selected_checkout_verified=True,development_head='new');a=evaluate(*x);self.assertEqual(next(n for n in a['nodes'] if n['id']=='local_source')['state'],'observed_ready');x[0]['development_head']='newer';self.assertEqual(a['dependency_fingerprint'],evaluate(*x)['dependency_fingerprint'])
 def test_failed_exact_snapshot_stays_blocked(self):
  x=Tests().fixture();x[0].update(release_checkout_policy='locked_release_snapshot_v1',selected_checkout_verified=False);self.assertEqual(next(n for n in evaluate(*x)['nodes'] if n['id']=='local_source')['state'],'candidate_review_required')

class PermanentBehaviorTests(unittest.TestCase):
 def test_central_not_tenant(self):
  x=Tests().fixture();x[1]['observations']=[{'phase':'scope_observation','scope':{'target':'tours-central:staging'},'checks':{'observation_fresh':True,'original312_ready_at_observation':False},'blockers':['CENTRAL_SELF_HOSTED_NATIVE_PRINCIPAL_SEPARATE_FROM_TENANT_305']} for _ in range(4)];r=evaluate(*x);n={v['id']:v for v in r['nodes']};self.assertEqual(n['312:tours-central:staging']['state'],'not_applicable_tenant_path');self.assertEqual(n['313:tours-central:staging']['state'],'separate_host_verification_required')
 def test_group_same_blocker(self):
  x=Tests().fixture();x[1]['observations']=[{'phase':'scope_observation','scope':{'target':t},'checks':{'observation_fresh':True,'original312_ready_at_observation':False},'blockers':['COMPANY_TARGET_IDENTITY_NOT_MATCHED']} for t in ('are:staging','etg:staging') for _ in range(4)];r=evaluate(*x);a=next(a for a in r['action_groups'] if a['reason']=='COMPANY_TARGET_IDENTITY_NOT_MATCHED');self.assertEqual(len(a['affected_nodes']),2);self.assertFalse(a['automatic_dispatch'])

class UnifiedReleaseActionTests(unittest.TestCase):
 def fixture(self):
  s,o,t=Tests().fixture();s.update(registry_sha256='r',hold_sha256='h');o['observations']=[{'phase':'incident_review','checks':{'signed_readiness_observed':False,'observation_fresh':True},'blockers':['ORIGINAL_REGISTRY_CHANGED_HOLD']}];o['registry_transition']={'state':'DOCUMENTED_REGISTRY_TRANSITION_AWAITING_INDEPENDENT_REVIEW','registry_sha256':'r','hold_sha256':'h','authorization_conferred':False};return s,o,t
 def test_one_primary_action(self):
  r=evaluate(*self.fixture());a=r['primary_release_action'];self.assertEqual(a['action'],'ORIGINAL_FIRSTPARTY_HOLD_INCIDENT_REVIEW');self.assertEqual(a['later_nodes'],['local_source','source_guards','release']);self.assertFalse(a['automatic_dispatch']);self.assertFalse(a['authorization_conferred'])
 def test_stale_transition_identity(self):
  x=self.fixture();x[0]['registry_sha256']='new';self.assertEqual(evaluate(*x)['primary_release_action']['action'],'REVIEW_CURRENT_ORIGINAL305_EVIDENCE')
 def test_transition_changes_fingerprint(self):
  x=self.fixture();a=evaluate(*x)['dependency_fingerprint'];x[1]['registry_transition']['state']='REGISTRY_TRANSITION_EVIDENCE_UNAVAILABLE';self.assertNotEqual(a,evaluate(*x)['dependency_fingerprint'])
 def test_observed_ready_moves_to_source(self):
  x=self.fixture();x[1]['observations'][0]['checks']['signed_readiness_observed']=True;x[1]['observations'][0]['blockers']=[];self.assertEqual(evaluate(*x)['primary_release_action']['node'],'local_source')
 def test_original_release_not_auto_dispatch(self):
  x=self.fixture();x[0]['head_matches_candidate']=True;x[1]['observations'][0]['checks']['signed_readiness_observed']=True;x[1]['observations'][0]['blockers']=[];x[1]['observations'] += [{'phase':'source_parity','checks':{'source_matches_pinned_reference':True,'observation_fresh':True},'blockers':[]} for _ in range(8)];a=evaluate(*x)['primary_release_action'];self.assertEqual(a['node'],'release');self.assertFalse(a['automatic_dispatch'])

class HostSelectedSourceTests(unittest.TestCase):
 def test_current_receipt_not_release_checkout(self):
  x=Tests().fixture();x[0].update(release_checkout_policy='host_selected_ref_v1',head_matches_candidate=True,selected_checkout_verified=True)
  n=next(n for n in evaluate(*x)['nodes'] if n['id']=='local_source')
  self.assertEqual(n['state'],'candidate_review_required');self.assertIn('EXACT_RELEASE_ARTIFACT_REVIEW_REQUIRED',n['blockers'])
 def test_stale_original_receipt_specific_blocker(self):
  x=Tests().fixture();x[0].update(release_checkout_policy='host_selected_ref_v1',head_matches_candidate=False)
  n=next(n for n in evaluate(*x)['nodes'] if n['id']=='local_source')
  self.assertIn('SOURCE_PREFLIGHT_REFRESH_REQUIRED',n['blockers'])
