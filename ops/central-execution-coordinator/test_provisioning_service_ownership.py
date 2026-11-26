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
