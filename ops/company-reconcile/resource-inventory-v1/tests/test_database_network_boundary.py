import sys,unittest
from pathlib import Path
from unittest.mock import Mock
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_network_boundary import review,collect

class NetworkBoundaryTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'production','site_uuid':'fixture-site','origin':'https://fixture.invalid'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture','environment':'production','site_uuid':'fixture-site','canonical_origin':self.i['origin'],'coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,'authorization_created':False,'read_only':True,'native_execution_performed':False}
        self.p={'endpoint_sha256':'d'*64,'tls_negotiated':False}
        self.e={'endpoint_sha256':'d'*64,'native_schema_selection_verified':True}
        self.m={'shared_networks':[{'driver':'bridge','scope':'local','internal':False}],'database_published_port_count':0,'app_network_count':1,'database_network_count':1,'app_host_network':False,'database_host_network':False}
    def test_bridge_not_approval(self):
        r=review(self.i,self.t,self.p,self.m,self.e)
        self.assertEqual(r['state'],'SHARED_LOCAL_BRIDGE_OBSERVED')
        self.assertFalse(r['plaintext_policy_approved'])
        self.assertFalse(r['actual_packet_route_verified'])
    def test_port_published(self):
        self.m['database_published_port_count']=1
        self.assertEqual(review(self.i,self.t,self.p,self.m,self.e)['state'],'NETWORK_BOUNDARY_REVIEW_REQUIRED')
    def test_no_shared_network(self):
        self.m['shared_networks']=[]
        self.assertFalse(review(self.i,self.t,self.p,self.m,self.e)['shared_local_bridge'])
    def test_wrong_endpoint(self):
        self.e['endpoint_sha256']='e'*64
        with self.assertRaises(ValueError):review(self.i,self.t,self.p,self.m,self.e)
    def test_remote_scope_not_promoted(self):
        key='fixture:production'
        p={'contract':'mad4b.native-vps-operator.v1','revoked':False,'allow_raw_sql':True,'scopes':{key:{'site_uuid':self.i['site_uuid'],'canonical_origin':self.i['origin'],'allow_operator':False,'registry_binding':'hosting-2:production'}}}
        op=Mock()
        self.assertEqual(collect({key:self.i},p,{},key,op)['state'],'LOCAL_NATIVE_NETWORK_READER_NOT_ADMITTED')
        op.scoped_sql_runtime.assert_not_called()

    def test_exact_owned_peer_matches_one_bridge(self):
        self.p['established_tcp_peer']={'family':'ipv4','source_sha256':'1'*64,'peer_sha256':'2'*64}
        self.m['shared_networks'][0].update(app_ipv4_sha256='1'*64,database_ipv4_sha256='2'*64)
        r=review(self.i,self.t,self.p,self.m,self.e)
        self.assertTrue(r['established_ipv4_peer_matched'])
        self.assertFalse(r['matched_network_internal'])
        self.assertFalse(r['plaintext_policy_approved'])
        self.p['established_tcp_peer']['peer_sha256']='3'*64
        self.assertFalse(review(self.i,self.t,self.p,self.m,self.e)['established_ipv4_peer_matched'])
    def test_ambiguous_bridge_not_matched(self):
        self.p['established_tcp_peer']={'family':'ipv4','source_sha256':'1'*64,'peer_sha256':'2'*64}
        self.m['shared_networks'][0].update(app_ipv4_sha256='1'*64,database_ipv4_sha256='2'*64)
        self.m['shared_networks'].append(dict(self.m['shared_networks'][0]))
        self.assertFalse(review(self.i,self.t,self.p,self.m,self.e)['established_ipv4_peer_matched'])

    def test_ipv6_peer_matches_only_same_family(self):
        self.p['established_tcp_peer']={'family':'ipv6','source_sha256':'1'*64,'peer_sha256':'2'*64}
        self.m['shared_networks'][0].update(app_ipv6_sha256='1'*64,database_ipv6_sha256='2'*64)
        r=review(self.i,self.t,self.p,self.m,self.e)
        self.assertTrue(r['established_ipv6_peer_matched'])
        self.assertFalse(r['established_ipv4_peer_matched'])
        self.p['established_tcp_peer']['family']='ipv4'
        self.assertFalse(review(self.i,self.t,self.p,self.m,self.e)['established_tcp_peer_matched'])
