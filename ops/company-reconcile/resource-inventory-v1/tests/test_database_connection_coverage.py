import sys,unittest
from pathlib import Path
from unittest.mock import Mock,patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_connection_coverage import validate,collect
from database_native_declarations import connection_profile_payload

class ConnectionCoverageTests(unittest.TestCase):
    def setUp(self):
        self.key='fixture:production'
        self.identity={'company':'fixture','environment':'production','site_uuid':'fixture-site','origin':'https://fixture.invalid'}
        self.registry={self.key:self.identity}
        self.scope={'site_uuid':'fixture-site','canonical_origin':'https://fixture.invalid','allow_operator':True}
        self.policy={'contract':'mad4b.native-vps-operator.v1','revoked':False,'scopes':{self.key:self.scope}}
        self.doc={'contract':'mad4b.database.connection-profile-observation.v1','site_uuid':'fixture-site','origin':'https://fixture.invalid','environment':'production','enrolled':True,
            'endpoint_sha256':'a'*64,'configured_transport':'network_tcp_dns','observed_transport':'tcp','tls_negotiated':False,'tls_version':None,
            'ca_constant_names':[],'system_ca_file_available':True,'client_flags_present':False,'ca_enrollment_verified':False,'peer_identity_verified':False,
            'read_only':True,'authorizing':False,'mutation_performed':False}
    def test_metadata_not_trust(self):
        r=validate(self.doc,self.identity)
        self.assertFalse(r['tls_negotiated'])
        self.assertTrue(r['system_ca_file_available'])
        self.assertNotIn('ca_enrollment_verified',r)
    def test_wrong_identity_rejected(self):
        with self.assertRaises(ValueError):validate(dict(self.doc,environment='staging'),self.identity)
    def test_unexpected_ca_name_rejected(self):
        with self.assertRaises(ValueError):validate(dict(self.doc,ca_constant_names=['arbitrary']),self.identity)
    def test_inconsistent_tls_rejected(self):
        with self.assertRaises(ValueError):validate(dict(self.doc,tls_version='TLSv1.3'),self.identity)
    def test_local_native_reader(self):
        bindings={self.key:{'site_uuid':'fixture-site','canonical_origin':'https://fixture.invalid','target_container':'fixture'}}
        with patch('database_connection_coverage._collect_fixed',return_value=self.doc) as read:
            r=collect(self.registry,self.policy,bindings,Mock(),self.key)
            self.assertEqual(r['state'],'CONNECTION_PROFILE_OBSERVED')
            self.assertFalse(r['operational_transaction_ready'])
            read.assert_called_once()
    def test_remote_production_not_promoted(self):
        self.scope['registry_binding']='hosting-2:production'
        m=Mock()
        r=collect(self.registry,self.policy,{},m,self.key)
        self.assertEqual(r['state'],'CONNECTION_PROFILE_NOT_OBSERVED')
        m.remote_wordpress_read.assert_not_called()
    def test_payload_fixed(self):
        s=connection_profile_payload()
        self.assertIn('class MAD4B_Original313_Database_Endpoint_Resolver_V1',s)
        self.assertIn('SHOW SESSION STATUS',s)
        self.assertNotIn('DB_PASSWORD',s)
