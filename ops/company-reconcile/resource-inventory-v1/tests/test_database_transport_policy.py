import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from compare import digest
from database_transport_policy import review

class TransportTests(unittest.TestCase):
    def fixture(self,env):
        i={'company':'fixture','environment':env,'site_uuid':'fixture-'+env,'origin':'https://fixture.invalid'}
        key='fixture:'+env
        s={'contract':'mad4b.database.tls-host-scope-review.v1','target':key,'identity_sha256':digest(i),'host_scope_identity_matched':True,'authorizing':False,'mutation_performed':False}
        p={'target':key,'state':'CONNECTION_PROFILE_OBSERVED','endpoint_sha256':'a'*64,'configured_transport':'network_tcp_dns','observed_transport':'tcp','tls_negotiated':False,'client_flags_present':False,'authorizing':False,'mutation_performed':False}
        n={'contract':'mad4b.database.network-boundary-observation.v1','target':key,'endpoint_sha256':'a'*64,'state':'SHARED_LOCAL_BRIDGE_OBSERVED','tls_negotiated':False,'native_endpoint_matched':True,'shared_local_bridge':True,'database_published_port_count':0,'established_tcp_peer_matched':True,'authorizing':False,'mutation_performed':False}
        return i,s,p,n
    def test_same_policy_both_environments(self):
        for env in ('staging','production'):
            r=review(*self.fixture(env))
            self.assertEqual(r['candidate_transport'],'native_container_bridge')
            self.assertFalse(r['plaintext_policy_approved'])
            self.assertFalse(r['operational_transaction_ready'])
    def test_shared_bridge_without_peer_not_qualified(self):
        i,s,p,n=self.fixture('production');n['established_tcp_peer_matched']=False
        self.assertEqual(review(i,s,p,n)['candidate_transport'],'verified_tls')
    def test_port_exposed(self):
        i,s,p,n=self.fixture('production');n['database_published_port_count']=1
        self.assertEqual(review(i,s,p,n)['candidate_transport'],'verified_tls')
    def test_loopback(self):
        i,s,p,n=self.fixture('production');p['configured_transport']='loopback_tcp_ipv4'
        self.assertEqual(review(i,s,p)['candidate_transport'],'native_loopback_tcp')
    def test_socket(self):
        i,s,p,n=self.fixture('staging');p.update(configured_transport='implicit_localhost',observed_transport='unix_socket')
        self.assertEqual(review(i,s,p)['candidate_transport'],'native_unix_socket')
    def test_tls_not_automatically_enrolled(self):
        i,s,p,n=self.fixture('staging');p.update(tls_negotiated=True,tls_version='TLSv1.3')
        self.assertEqual(review(i,s,p)['state'],'TLS_TRUST_ENROLLMENT_REQUIRED')
    def test_cross_scope_denied(self):
        i,s,p,n=self.fixture('production');n['target']='fixture:staging'
        with self.assertRaises(ValueError):review(i,s,p,n)
    def test_wrong_endpoint_denied(self):
        i,s,p,n=self.fixture('production');n['endpoint_sha256']='b'*64
        with self.assertRaises(ValueError):review(i,s,p,n)
    def test_missing_profile(self):
        i,s,p,n=self.fixture('production');p['state']='CONNECTION_PROFILE_NOT_OBSERVED'
        self.assertIsNone(review(i,s,p)['candidate_transport'])
    def test_revoked_or_unmatched_scope(self):
        i,s,p,n=self.fixture('production');s['host_scope_identity_matched']=False
        self.assertEqual(review(i,s,p,n)['state'],'EXACT_HOST_SCOPE_REQUIRED')
