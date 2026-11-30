import unittest
from provisioning_service_ownership import review,references
class Review(unittest.TestCase):
 def setUp(self):
  self.raw=b'[Service]\nExecStartPre=-/usr/bin/python3 /opt/mad4b-company-provisioning/bin/fixture.py\n'
  self.catalog={'owners':{}}
 def test_exact_not_authority(self):
  r=review({'ops/fixture.conf':self.raw},{'/etc/systemd/system/example.service.d/40-fixture.conf':self.raw},self.catalog,'a'*40)
  self.assertEqual(r['exact_declaration_count'],1)
  x=r['rows'][0]['components'][0]
  self.assertEqual(x['state'],'OWNER_CLAIM_UNOBSERVED')
  self.assertFalse(x['script_source_verified']);self.assertFalse(x['publication_authorized'])
 def test_duplicate_source_is_ambiguous(self):
  r=review({'a':self.raw,'b':self.raw},{'live':self.raw},self.catalog,'a'*40)
  self.assertEqual(r['unresolved_declaration_count'],1);self.assertEqual(r['rows'][0]['components'],[])
 def test_drift_not_matched_by_filename(self):
  r=review({'a':self.raw},{'a':self.raw+b'# drift'},self.catalog,'a'*40)
  self.assertEqual(r['unresolved_declaration_count'],1)
 def test_ignore_dynamic_and_outside(self):
  self.assertEqual(references(b'ExecStart=/opt/mad4b-company-provisioning/bin/%i.py\nExecStart=/opt/other/foo.py\nExecStart=/opt/mad4b-company-provisioning/../foo.py'),[])
 def test_owner_claim_not_certification(self):
  c={'owners':{'fixture':{'target_root':'/opt/mad4b-company-provisioning/bin','file_claims':[{'target':'fixture.py'}]}}}
  r=review({'a':self.raw},{'b':self.raw},c,'a'*40)
  self.assertEqual(r['rows'][0]['components'][0]['owner_id'],'fixture')
  self.assertFalse(r['publication_authorized'])

class ComponentSource(unittest.TestCase):
 def setUp(self):
  import hashlib
  self.raw=b'print("fixture")\n'
  self.oid=hashlib.sha1(b'blob '+str(len(self.raw)).encode()+b'\0'+self.raw).hexdigest()
  self.target='/opt/mad4b-company-provisioning/worktrees/example/ops/fixture/run.py'
  self.declarations={'rows':[{'state':'EXACT_DECLARATION_MATCH','source_config':'ops/fixture/unit.service','components':[{'installed_path':self.target}]}]}
 def run_review(self,scripts,raw=None):
  from provisioning_service_ownership import component_source_review,sha
  return component_source_review(self.declarations,scripts,lambda p:raw,lambda p:sha(self.raw),'sha1')
 def test_exact_bytes_do_not_prove_owner(self):
  r=self.run_review({'ops/fixture/run.py':self.oid},self.raw)
  row=r['components'][0];self.assertEqual(row['state'],'EXACT_SOURCE_BYTES_MATCH')
  self.assertFalse(row['owner_verified']);self.assertFalse(row['source_identity_verified'])
 def test_identical_duplicates_not_resolved(self):
  r=self.run_review({'ops/fixture/run.py':self.oid,'ops/other/run.py':self.oid},self.raw)
  self.assertEqual(r['components'][0]['state'],'AMBIGUOUS_EXACT_SOURCE_BYTES')
 def test_drift_hint_not_source_identity(self):
  r=self.run_review({'ops/fixture/run.py':self.oid},b'changed')
  self.assertEqual(r['components'][0]['state'],'NO_EXACT_SOURCE_BYTES')
  self.assertEqual(r['components'][0]['literal_source_path_hints'],['ops/fixture/run.py'])
 def test_unavailable_not_absent(self):
  r=self.run_review({},None);self.assertEqual(r['components'][0]['state'],'INSTALLED_SCRIPT_UNAVAILABLE')
 def test_blob_sha_verification(self):
  from provisioning_service_ownership import component_source_review
  with self.assertRaisesRegex(ValueError,'SOURCE_SCRIPT_DIGEST_MISMATCH'):
   component_source_review(self.declarations,{'ops/fixture/run.py':self.oid},lambda p:self.raw,lambda p:'0'*64,'sha1')

class EffectiveService(unittest.TestCase):
 def setUp(self):
  from provisioning_service_ownership import EFFECTIVE_PROPERTIES
  self.target='/opt/mad4b-company-provisioning/worktrees/old/ops/run.py'
  self.config='/etc/systemd/system/mad4b-fixture.service'
  self.doc={'rows':[{'installed_config':self.config,'components':[{'installed_path':self.target}]}],
   'component_source_review':{'components':[{'installed_path':self.target,'state':'INSTALLED_SCRIPT_UNAVAILABLE'}]}}
  self.props=dict.fromkeys(EFFECTIVE_PROPERTIES,'')
  self.props.update(LoadState='loaded',NeedDaemonReload='no',FragmentPath=self.config,ActiveState='inactive',Result='success')
 def result(self):
  from provisioning_service_ownership import effective_service_review
  return effective_service_review(self.doc,lambda unit:self.props)['rows'][0]
 def test_retained_reference(self):
  self.props['ExecStart']='{ argv[]=/usr/bin/python3 '+self.target+' ; }'
  self.assertEqual(self.result()['state'],'OLD_REFERENCE_STILL_OBSERVED')
 def test_replacement_not_retirement_proof(self):
  self.props['ExecStart']='{ argv[]=/opt/mad4b-company-provisioning/bin/run.py ; }'
  r=self.result()
  self.assertEqual(r['state'],'OLD_REFERENCE_NOT_OBSERVED')
  self.assertFalse(r['retirement_authorized'])
 def test_pending_reload_unobserved(self):
  self.props['NeedDaemonReload']='yes'
  self.assertEqual(self.result()['state'],'MANAGER_COMMANDS_UNOBSERVED')
 def test_unbound_fragment_unobserved(self):
  self.props['FragmentPath']='/etc/systemd/system/other.service'
  self.assertEqual(self.result()['state'],'MANAGER_COMMANDS_UNOBSERVED')
