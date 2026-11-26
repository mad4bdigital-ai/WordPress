import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_fence_session_review import EVENTS,instance_binding,review
class FenceReviewTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture','environment':'staging','site_uuid':'site','canonical_origin':'https://fixture.test','coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,'read_only':True,'authorization_created':False,'native_execution_performed':False}
        key=instance_binding(self.i,self.t)['instance_key']
        self.e=[{'event':n,'instance_key':key,'connection_id':42,'elapsed_seconds':i,'success':True} for i,n in enumerate(EVENTS)]
    def run_review(self):return review(self.i,self.t,self.e,5)
    def test_complete_is_not_authority(self):
        r=self.run_review();self.assertEqual(r['elapsed_hold_seconds'],4);self.assertFalse(r['capture_authorized']);self.assertFalse(r['release_independently_verified'])
    def test_instance_shared_across_company_identity(self):
        i=dict(self.i,company='other',site_uuid='other')
        t=dict(self.t,company_id='other',site_uuid='other',target_container_id='d'*64)
        self.assertEqual(instance_binding(i,t)['instance_key'],instance_binding(self.i,self.t)['instance_key'])
    def test_replacement_database_changes_key(self):
        self.assertNotEqual(instance_binding(self.i,dict(self.t,database_container_id='e'*64))['instance_key'],self.e[0]['instance_key'])
    def test_lost_or_reconnected_session(self):
        self.e[3]['connection_id']=43
        with self.assertRaisesRegex(ValueError,'SESSION_CHANGED'):self.run_review()
    def test_missing_release(self):
        self.e.pop()
        with self.assertRaisesRegex(ValueError,'INCOMPLETE'):self.run_review()
    def test_budget(self):
        self.e[-1]['elapsed_seconds']=6
        with self.assertRaisesRegex(ValueError,'BUDGET_EXCEEDED'):self.run_review()
    def test_failed_capture(self):
        self.e[2]['success']=False
        with self.assertRaisesRegex(ValueError,'EVENT_INVALID'):self.run_review()
    def test_wrong_instance(self):
        self.e[2]['instance_key']='wrong'
        with self.assertRaisesRegex(ValueError,'EVENT_INVALID'):self.run_review()
    def test_wrong_order(self):
        self.e[1],self.e[2]=self.e[2],self.e[1]
        with self.assertRaisesRegex(ValueError,'EVENT_INVALID'):self.run_review()
    def test_no_reconnect_after_release(self):
        self.e[-1]['connection_id']=43
        with self.assertRaisesRegex(ValueError,'SESSION_CHANGED'):self.run_review()
    def test_invalid_clock(self):
        self.e[3]['elapsed_seconds']=float('nan')
        with self.assertRaisesRegex(ValueError,'EVENT_INVALID'):self.run_review()
