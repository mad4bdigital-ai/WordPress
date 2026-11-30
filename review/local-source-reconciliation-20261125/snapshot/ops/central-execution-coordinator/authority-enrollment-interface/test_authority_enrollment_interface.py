import copy,datetime,unittest
import authority_enrollment_interface as m
class Tests(unittest.TestCase):
 def setUp(self):
  self.now=1800000000;self.c=dict(contract='mad4b.original-host-v142.single-owner-readiness-readonly.v1',company='mad4b-central',environment='staging',site_uuid='test-central',write_authorized=False,production_authorized=False,checks={k:False for k in m.CHECKS},observed_epoch=self.now,next_state='WAITING');self.f=dict(no_new_host_scope_issued=True,no_owner_impersonation=True,observed_utc=datetime.datetime.fromtimestamp(self.now,datetime.timezone.utc).isoformat(),targets={'other:production':{'state':'OBSERVED'},'other:staging':{'state':'BLOCKED'}})
 def rows(self):return m.project(self.c,self.f,self.now)
 def test_dynamic(self):self.f['targets']['future:staging']={'state':'NEW'};self.assertIn('future:staging',self.rows())
 def test_distinct(self):self.assertNotEqual(self.rows()['other:production']['reported_state'],self.rows()['other:staging']['reported_state'])
 def test_no_authority(self):self.c['checks']={k:True for k in m.CHECKS};r=m.response(self.rows(),'prepare','mad4b-central:staging');self.assertFalse(r['write_authorized']);self.assertFalse(r['enrollment_issued']);self.assertTrue(r['review_draft']['not_valid_as_owner_intent'])
 def test_stale(self):self.c['observed_epoch']-=1201;self.assertEqual(self.rows()['mad4b-central:staging']['reported_checks'],{})
 def test_wrong_site(self):self.c['company']='other';self.assertRaises(ValueError,self.rows)
 def test_no_cross_scope(self):r=m.response(self.rows(),'prepare','other:production');self.assertIsNone(r['review_draft']['site_uuid'])
 def test_unknown(self):self.assertRaises(ValueError,m.response,self.rows(),'prepare','unknown:staging')
 def test_reject_active_report(self):self.c['write_authorized']=True;self.assertRaises(ValueError,self.rows)
 def test_collision(self):self.f['targets']['mad4b-central:staging']={'state':'BAD'};self.assertRaises(ValueError,self.rows)
if __name__=='__main__':unittest.main(verbosity=2)
