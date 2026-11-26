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
