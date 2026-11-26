import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_tls_host_scope import scope_review,coverage

class ScopeTests(unittest.TestCase):
    def setUp(self):
        self.registry={}
        self.policy={'contract':'mad4b.native-vps-operator.v1','revoked':False,'scopes':{}}
        self.binding={'native_host_sha256':'a'*64,'endpoint_sha256':'b'*64,'ca_sha256':'c'*64}
        for env in ('staging','production'):
            key='fixture:'+env
            self.registry[key]={'company':'fixture','environment':env,'site_uuid':env+'-site','origin':'https://'+env+'.fixture.invalid'}
            self.policy['scopes'][key]={'site_uuid':env+'-site','canonical_origin':'https://'+env+'.fixture.invalid'}
    def test_same_policy_both_environments(self):
        for r in coverage(self.registry,self.policy).values():
            self.assertEqual(r['state'],'ORIGINAL_SCOPE_CA_BINDING_NOT_DECLARED')
            self.assertFalse(r['authorizing'])
    def test_no_cross_environment_scope(self):
        key='fixture:production'
        self.policy['scopes'][key]=self.policy['scopes']['fixture:staging']
        self.assertEqual(scope_review(self.registry,self.policy,key)['state'],'HOST_SCOPE_MISSING_OR_MISMATCHED')
    def test_declared_does_not_enroll(self):
        key='fixture:production'
        self.policy['scopes'][key]['database_tls_binding']=self.binding
        r=scope_review(self.registry,self.policy,key)
        self.assertTrue(r['ca_binding_declared'])
        self.assertFalse(r['original_ca_enrollment_verified'])
    def test_revoked_host(self):
        self.policy['revoked']=True
        with self.assertRaises(ValueError):coverage(self.registry,self.policy)
    def test_invalid_binding(self):
        key='fixture:production'
        self.policy['scopes'][key]['database_tls_binding']={'ca_sha256':'invalid'}
        with self.assertRaises(ValueError):scope_review(self.registry,self.policy,key)
    def test_observations_bound_to_scope(self):
        for key,i in self.registry.items():
            self.policy['scopes'][key]['database_tls_binding']=self.binding
            wp={'contract':'mad4b.database.wordpress-endpoint-observation.v1',**{k:i[k] for k in ('site_uuid','origin','environment')},'enrolled':True,'read_only':True,'authorizing':False,'mutation_performed':False,'endpoint_sha256':'b'*64}
            tls={'contract':'mad4b.original313.database-tls-endpoint-review.v1','state':'DECLARED_ENDPOINT_AND_TLS_OBSERVED',**self.binding,'declared_binding_matched':True,'authorizing':False,'mutation_performed':False,'original_trust_enrollment_verified':False}
            r=scope_review(self.registry,self.policy,key,wp,tls)
            self.assertTrue(r['declared_observations_matched'])
            self.assertFalse(r['operational_transaction_ready'])
            self.assertFalse(scope_review(self.registry,self.policy,key,wp,dict(tls,native_host_sha256='d'*64))['declared_observations_matched'])
            with self.assertRaises(ValueError):scope_review(self.registry,self.policy,key,dict(wp,environment='other'),tls)
