import sys
from pathlib import Path
import unittest
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import host_worker as w

class RefreshTests(unittest.TestCase):
 def setUp(self):
  self.req={'type':'local_integration','reference':'fix/discovered-branch'}
  self.sha='a'*40
  self.prev={'request_sha':'request','source_sha':self.sha,'processed_at':100,'signed':False,'status':'NEEDS_RECONCILIATION'}
 def test_current_within_cooldown(self):
  self.assertTrue(w.reuse_previous(self.prev,'request',self.sha,101))
 def test_head_change_invalidates_cooldown(self):
  self.assertFalse(w.reuse_previous(self.prev,'request','b'*40,101))
 def test_different_request(self):
  self.assertFalse(w.reuse_previous(self.prev,'other',self.sha,101))
 def test_force(self):
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,101,True))
 def test_periodic_full_preflight_retained(self):
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,1900))
 def test_future_marker(self):
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,99))
 def test_signed_age_unchanged(self):
  self.prev['signed']=True
  self.assertFalse(w.reuse_previous(self.prev,'request',self.sha,600))
 def test_source_head_from_actual_ref(self):
  with patch.object(w.pre,'branch_name',return_value=self.req['reference']),patch.object(w.pre,'command',return_value=self.sha.encode()) as cmd:
   self.assertEqual(w.observe_local_source(self.req,{'repo':'/fixture/repo'}),self.sha)
   self.assertEqual(cmd.call_args.args[0][-1],'refs/heads/fix/discovered-branch^{commit}')
 def test_observation_not_authority(self):
  r=w.source_observation(self.req,'request',self.sha,self.prev,101)
  self.assertTrue(r['report_current']);self.assertFalse(r['authorizing'])
  self.assertTrue(r['observation_only'])
 def test_report_from_old_commit_stale(self):
  r=w.source_observation(self.req,'request','b'*40,self.prev,101)
  self.assertFalse(r['report_current'])
 def test_old_request_not_current(self):
  self.assertFalse(w.source_observation(self.req,'other',self.sha,self.prev,101)['report_current'])
 def test_other_source_unchanged(self):
  self.assertIsNone(w.observe_local_source({'type':'github_master'},{}))

class BranchCatalogTests(unittest.TestCase):
 def test_discovered_actual_local_refs(self):
  with patch.object(w.pre,'command',return_value=('fix/actual\t'+'a'*40+'\tcommit\n').encode()) as cmd:
   x=w.branch_catalog({'repo':'/fixture/repo'},100)
   self.assertEqual(x['branches'],[{'reference':'fix/actual','head':'a'*40}])
   self.assertFalse(x['authorizing']);self.assertIn('refs/heads',cmd.call_args.args[0])
 def test_bad_rows_filtered(self):
  with patch.object(w.pre,'command',return_value=('fix/../bad\t'+'a'*40+'\tcommit\nother\t'+'b'*40+'\tblob').encode()):
   self.assertEqual(w.branch_catalog({'repo':'/fixture/repo'},100)['branches'],[])
 def test_duplicate_rejected(self):
  line=('fix/actual\t'+'a'*40+'\tcommit\n')
  with patch.object(w.pre,'command',return_value=(line*2).encode()):
   with self.assertRaises(w.WorkerBlocked):w.branch_catalog({'repo':'/fixture/repo'},100)
 def test_bound(self):
  rows='\n'.join('fix/ref'+str(i)+'\t'+'a'*40+'\tcommit' for i in range(1001))
  with patch.object(w.pre,'command',return_value=rows.encode()):
   with self.assertRaises(w.WorkerBlocked):w.branch_catalog({'repo':'/fixture/repo'},100)

class ComponentObservationTests(unittest.TestCase):
 def test_grouping_and_exact_count(self):
  head='a'*40
  report={'source':{'immutable_git_sha':head},'targets':{'toursdev':{'reconciliation':{'reconciliation_actions':[{'path':'plugin/includes/a.php'},{'path':'plugin/includes/b.php'},{'path':'mu/a.php'}],'reconciliation_delta_count':3,'reconciliation_plan_sha256':'b'*64}}}}
  result=w.component_observation(report,'toursdev','request',head,100)
  self.assertEqual(result['components'],{'mu':1,'plugin/includes':2})
  self.assertEqual(result['total'],3)
  self.assertFalse(result['authorizing'])
  with self.assertRaises(w.WorkerBlocked):w.component_observation(report,'toursdev','request','c'*40,100)
  report['targets']['toursdev']['reconciliation']['reconciliation_delta_count']=4
  with self.assertRaises(w.WorkerBlocked):w.component_observation(report,'toursdev','request',head,100)

class ReconciliationProgressTests(unittest.TestCase):
 def test_exact_pairs_and_tampered_previous(self):
  import tempfile,json
  with tempfile.TemporaryDirectory() as td:
   root=Path(td);path=root/'previous.json';site='toursdev'
   def report(commit,rows):
    return {'contract':'mad4b.release-source-reconciliation-preflight.v1','policy_sha256':'a'*64,'source':{'type':'local_integration','repository':'fixture','reference':'main','immutable_git_sha':commit},'targets':{site:{'reconciliation':{'reconciliation_actions':rows,'reconciliation_delta_count':len(rows),'reconciliation_plan_sha256':w.pre.digest(w.pre.canonical(rows))}}}}
   def row(p,sha):return {'path':p,'selected_sha256':sha,'target_sha256':'b'*64,'category':'shared_component','automatically_reconciled':False}
   old=report('a'*40,[row('same','c'*64),row('changed','d'*64),row('gone','e'*64)])
   new=report('f'*40,[row('same','c'*64),row('changed','f'*64),row('new','1'*64)])
   path.write_bytes(w.pre.canonical(old));path.chmod(0o600)
   marker={'site':site,'request_sha':'request','source_sha':'a'*40,'report_file':path.name,'report_sha256':w.pre.digest(path.read_bytes())}
   result=w.reconciliation_progress(new,site,marker,root,'request')
   self.assertEqual([result[k] for k in ('unchanged','changed','new','no_longer_different','previous_total')],[1,1,1,1,3])
   self.assertFalse(result['authorizing']);self.assertTrue(result['review_only'])
   self.assertIsNone(w.reconciliation_progress(new,site,marker,root,'other'))
   self.assertIsNone(w.reconciliation_progress(dict(new,policy_sha256='b'*64),site,marker,root,'request'))
   self.assertIsNone(w.reconciliation_progress(new,site,dict(marker,report_file='../previous.json'),root,'request'))
   path.write_bytes(b'changed');self.assertIsNone(w.reconciliation_progress(new,site,marker,root,'request'))

class ReleaseVersionTests(unittest.TestCase):
 def test_source_and_candidate_are_independent(self):
  head='a'*40
  with patch.object(w.pre,'command',side_effect=[b'/*\n * Version: 0.4.130\n */',b'/*\n * Version: 0.4.5\n */']),patch.object(w,'run',side_effect=w.WorkerBlocked('missing snapshot')):
   r=w.release_version_observation({'repo':'/fixture'},'request',head,100)
  self.assertEqual(r['source_versions'],{'control_plane':'0.4.130','company_manager':'0.4.5'})
  self.assertEqual(r['candidate']['state'],'NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT')
  self.assertFalse(r['authorizing'])
 def test_exact_verified_candidate_and_stale_candidate(self):
  import json
  from types import SimpleNamespace
  head='a'*40
  row={'contract':'mad4b.selected-release-artifact-review.v1','state':'VERIFIED_UNSIGNED_BUILD',
       'selected_commit':head,'observation_only':True,'release_certified':False,'write_authorized':False,
       'eligible_to_install_on_site':False,'artifact_sha256':'b'*64}
  for commit,state in ((head,'VERIFIED_UNSIGNED_BUILD'),('c'*40,'NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT')):
   row['selected_commit']=commit
   with patch.object(w.Path,'lstat',return_value=SimpleNamespace(st_mode=0o100750,st_uid=0)),patch.object(w.pre,'command',return_value=b'* Version: 0.4.130'),patch.object(w,'run',return_value=json.dumps(row).encode()):
    r=w.release_version_observation({'repo':'/fixture'},'request',head,100)
   self.assertEqual(r['candidate']['state'],state)

 def test_identity_projection_remains_observation_only(self):
  import json
  from types import SimpleNamespace
  head='a'*40
  identity={'contract':'mad4b.local-package-identity-observation.v1','source_commit_sha':head,
       'version':'0.4.130','archive_sha256':'b'*64,'size_bytes':100,'source_blob_matches':2,
       'build_fingerprint':'c'*64,'package_manifest_digest':'d'*64,'observation_only':True,
       'authorizing':False,'release_certified':False}
  row={'contract':'mad4b.selected-release-artifact-review.v1','state':'VERIFIED_UNSIGNED_BUILD',
       'selected_commit':head,'observation_only':True,'release_certified':False,'write_authorized':False,
       'eligible_to_install_on_site':False,'artifact_sha256':'b'*64}
  for change in ({},{'source_commit_sha':'c'*40},{'archive_sha256':'c'*64},{'authorizing':True},{'size_bytes':0}):
   row['package_identity']=dict(identity,**change)
   with patch.object(w.Path,'lstat',return_value=SimpleNamespace(st_mode=0o100750,st_uid=0)),patch.object(w.pre,'command',return_value=b'* Version: 0.4.130'),patch.object(w,'run',return_value=json.dumps(row).encode()):
    r=w.release_version_observation({'repo':'/fixture'},'request',head,100)
   self.assertEqual(r['candidate'].get('package_identity'),identity if not change else None)
   self.assertFalse(r['authorizing'])

class QualificationEventTests(unittest.TestCase):
 def test_waiting_exact_package_stable_event(self):
  head='a'*40
  x=w.qualification_event('request',head,{'state':'NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT'})
  self.assertEqual(x['state'],'WAITING_EXACT_PACKAGE')
  self.assertEqual(x,w.qualification_event('request',head,{}))
  self.assertFalse(x['execution_dispatched'])
  self.assertFalse(x['authorizing'])
  self.assertNotEqual(x['event_key'],w.qualification_event('request','b'*40,{})['event_key'])
 def test_exact_artifact_changes_event_and_requires_qualification(self):
  head='a'*40
  row={'state':'VERIFIED_UNSIGNED_BUILD','source_commit':head,'archive_sha256':'b'*64}
  x=w.qualification_event('request',head,row)
  self.assertEqual(x['state'],'EXACT_PACKAGE_QUALIFICATION_REQUIRED')
  self.assertNotEqual(x['event_key'],w.qualification_event('request',head,{})['event_key'])
  self.assertNotEqual(x['event_key'],w.qualification_event('request',head,dict(row,archive_sha256='c'*64))['event_key'])
  self.assertEqual(w.qualification_event('request','d'*40,row)['state'],'WAITING_EXACT_PACKAGE')
  self.assertFalse(x['mandatory_gate_reuse_authorized'])
  self.assertFalse(x['release_certified'])

class SourceReaderDeferralTests(unittest.TestCase):
 def test_busy_site_does_not_modify_previous_observation(self):
  with patch.object(w,'request_for',side_effect=w.WorkerBlocked('command_failed:docker:75')),patch.object(w,'remove_attestation') as remove,patch.object(w,'publish') as publish:
   result=w.process('toursdev',{})
  self.assertEqual(result['state'],'DEFERRED')
  self.assertFalse(result['authorizing'])
  remove.assert_not_called()
  publish.assert_not_called()
 def test_unrelated_failure_is_not_deferred(self):
  with patch.object(w,'request_for',side_effect=w.WorkerBlocked('command_failed:docker:1')):
   with self.assertRaises(w.WorkerBlocked):w.process('toursdev',{})

class LocalUpdateTargetTests(unittest.TestCase):
 def test_target_binding_and_report(self):
  head='a'*40
  req={'type':'local_integration','reference':'fix/actual','purpose':'local_technical_review','target_commit':head}
  self.assertTrue(w.update_target_matches(req,head))
  self.assertFalse(w.update_target_matches(req,'b'*40))
  self.assertFalse(w.update_target_matches(req,None))
  self.assertFalse(w.update_target_matches(dict(req,target_commit='HEAD'),head))
  self.assertTrue(w.update_target_matches({'type':'local_integration'},head))
  prev={'request_sha':'request','source_sha':'b'*40,'status':'NEEDS_RECONCILIATION','processed_at':100}
  self.assertFalse(w.source_observation(req,'request','b'*40,prev,101)['report_current'])
  self.assertIsNone(w.attest({'source':{'immutable_git_sha':'b'*40}},'toursdev',req,{}, {},None))
 def test_moving_head_stops_preflight_before_existing_write_path(self):
  import tempfile
  req={'type':'local_integration','reference':'fix/actual','purpose':'local_technical_review','target_commit':'a'*40}
  with tempfile.TemporaryDirectory() as td,patch.object(w,'request_for',return_value={'request':req}),patch.object(w,'branch_catalog',return_value={}),patch.object(w,'publish_branch_catalog'),patch.object(w,'observe_local_source',return_value='b'*40),patch.object(w,'publish') as publish,patch.object(w,'release_version_observation',return_value={}),patch.object(w,'publish_private_observation'),patch.object(w,'incremental_observation',return_value={}),patch.object(w,'remove_attestation') as remove,patch.object(w,'run') as run:
   result=w.process('toursdev',{'reports_dir':td})
   self.assertEqual(result['state'],'UPDATE_TARGET_CHANGED_NEW_REQUEST_REQUIRED')
   self.assertFalse(result['authorizing'])
   self.assertFalse(publish.call_args.args[2]['report_current'])
   remove.assert_not_called()
   run.assert_not_called()

class SourcePublicationPriorityTests(unittest.TestCase):
 def test_timeout_defers_without_replacing_current_evidence(self):
  import subprocess
  with patch.object(w,'request_for',side_effect=subprocess.TimeoutExpired('wp',35)),patch.object(w,'remove_attestation') as remove,patch.object(w,'publish') as publish:
   row=w.process('toursdev',{})
   self.assertEqual(row['state'],'DEFERRED')
   self.assertEqual(row['reason'],'central_source_reader_timeout')
   self.assertFalse(row['authorizing'])
   publish.assert_not_called()
   remove.assert_not_called()
 def test_current_head_published_before_optional_discovery(self):
  import tempfile
  calls=[]
  req={'type':'local_integration','reference':'fix/actual','purpose':'local_technical_review','target_commit':'a'*40}
  def record(*args):calls.append(args[-1])
  def busy(*args):calls.append('catalog');raise w.WorkerBlocked('command_failed:docker:75')
  with tempfile.TemporaryDirectory() as td,patch.object(w,'request_for',return_value={'request':req}),patch.object(w,'observe_local_source',return_value='b'*40),patch.object(w,'publish',side_effect=record),patch.object(w,'branch_catalog',return_value={}),patch.object(w,'publish_branch_catalog',side_effect=busy):
   row=w.process('toursdev',{'reports_dir':td})
  self.assertEqual(calls,['source-observation.json','catalog'])
  self.assertEqual(row['state'],'UPDATE_TARGET_CHANGED_NEW_REQUEST_REQUIRED')
  self.assertFalse(row['authorizing'])
