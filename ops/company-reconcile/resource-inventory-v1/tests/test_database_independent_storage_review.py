import sys,unittest
from pathlib import Path
from unittest.mock import Mock
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_independent_storage_review import parse,review,collect
class StorageTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'production','site_uuid':'fixture-site','origin':'https://fixture.invalid'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture','environment':'production','site_uuid':self.i['site_uuid'],'canonical_origin':self.i['origin'],'coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,'authorization_created':False}
        self.w={'contract':'mad4b.database.wordpress-endpoint-observation.v1','site_uuid':self.i['site_uuid'],'origin':self.i['origin'],'environment':'production','enrolled':True,'read_only':True,'authorizing':False,'mutation_performed':False,'endpoint_sha256':'d'*64}
    def sample(self,s):
        return parse(('d'*64+'\t'+s+'\n').encode(),'d'*64)
    def test_positive_grant_not_authority(self):
        r=review(self.i,self.t,self.w,self.sample('1\t0\t1\t3\t1'))
        self.assertEqual(r['state'],'NATIVE_ZERO_TRIGGERS_WITH_GLOBAL_GRANT_OBSERVED')
        self.assertFalse(r['trigger_policy_verified'])
        self.assertFalse(r['transaction_bound'])
    def test_missing_grant(self):
        self.assertEqual(review(self.i,self.t,self.w,self.sample('1\t0\t0\t3\t1'))['state'],'NATIVE_TRIGGER_VISIBILITY_UNPROVEN')
    def test_trigger(self):
        self.assertEqual(review(self.i,self.t,self.w,self.sample('1\t1\t1\t3\t1'))['state'],'NATIVE_TRIGGERS_PRESENT')
    def test_invalid_shape(self):
        self.assertEqual(review(self.i,self.t,self.w,self.sample('1\t0\t1\t2\t1'))['state'],'NATIVE_STORAGE_SHAPE_MISMATCH')
    def test_endpoint_mismatch(self):
        with self.assertRaises(ValueError):parse(('e'*64+'\t1\t0\t1\t3\t1\n').encode(),'d'*64)
    def test_bad_count(self):
        with self.assertRaises(ValueError):self.sample('1\t-1\t1\t3\t1')
    def test_remote_not_promoted(self):
        k='fixture:production';p={'contract':'mad4b.native-vps-operator.v1','revoked':False,'allow_raw_sql':True,'scopes':{k:{'site_uuid':self.i['site_uuid'],'canonical_origin':self.i['origin'],'allow_operator':False}}}
        op=Mock()
        self.assertEqual(collect({k:self.i},p,{},k,op)['state'],'NATIVE_STORAGE_READER_NOT_ADMITTED')
        op.scoped_sql_runtime.assert_not_called()
