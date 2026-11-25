import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_endpoint_review import review,sha,SQL
class EndpointTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'fixture-site','origin':'https://fixture.test'}
        self.w={'contract':'mad4b.database.wordpress-endpoint-observation.v1','site_uuid':self.i['site_uuid'],
                'origin':self.i['origin'],'environment':'staging','enrolled':True,'read_only':True,
                'authorizing':False,'mutation_performed':False,'endpoint_sha256':'a'*64}
        h=sha(('a'*64+'\n').encode())
        self.r={'contract':'mad4b.native-vps-operator.v1','company':'fixture','environment':'staging','kind':'sql',
                'intent':'diagnostic','mutating':False,'state':'VERIFIED','execution_performed':True,
                'mutation_performed':False,'readback_matches_expected':True,'exit_code':0,'readback_exit_code':0,
                'command_sha256':sha(SQL),'readback_command_sha256':sha(SQL),'expected_readback_sha256':h,
                'output_sha256':h,'readback_sha256':h,
                'runtime_target':{'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture',
                                  'site_uuid':'fixture-site','environment':'staging','canonical_origin':'https://fixture.test',
                                  'authorization_created':False,'target_container_id':'b'*64,'database_container_id':'c'*64}}
    def test_match_not_backup_proof(self):
        r=review(self.i,self.w,self.r);self.assertTrue(r['endpoint_observations_match'])
        self.assertFalse(r['backup_origin_verified']);self.assertFalse(r['migration_eligible'])
    def test_wrong_sql_rejected(self):
        self.r['command_sha256']='f'*64
        with self.assertRaises(ValueError):review(self.i,self.w,self.r)
    def test_wrong_runtime_rejected(self):
        self.r['runtime_target']['site_uuid']='foreign'
        with self.assertRaises(ValueError):review(self.i,self.w,self.r)
    def test_readback_mismatch(self):
        self.r['readback_sha256']='f'*64
        self.assertFalse(review(self.i,self.w,self.r)['endpoint_observations_match'])
    def test_mutation_rejected(self):
        self.r['mutating']=True
        with self.assertRaises(ValueError):review(self.i,self.w,self.r)
