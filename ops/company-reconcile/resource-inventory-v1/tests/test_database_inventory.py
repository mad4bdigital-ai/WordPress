import sys,time,unittest
from pathlib import Path
from unittest.mock import Mock,patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_inventory as d

class InventoryTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.scope={'allow_operator':True}
        self.binding={'site_uuid':'site','canonical_origin':'https://fixture.test','target_container':'local'}
        self.wp={'endpoint_sha256':'a'*64}
        self.snapshot={'contract':'mad4b.database.structural-census.v1',**self.i,'enrolled':True,
                       'read_only':True,'authorizing':False,'complete_schema_verified':False,
                       'tables':{'options':{'table':{'TABLE_TYPE':'BASE TABLE','ENGINE':'InnoDB'},
                                  'columns':[{}],'indexes':[],'constraints':[],'keys':[]}}}
        self.registry=Mock();self.host=Mock();self.bindings=Mock()
        self.local=Mock(return_value=(self.wp,self.snapshot));self.remote=Mock()
        for obj,key,v in [(d.live,'registered_environments',self.registry),(d.live,'host_reader',self.host),
                          (d.live,'local_bindings',self.bindings),(d,'combined_observation',self.local),
                          (d.remote,'observe',self.remote)]:
            p=patch.object(obj,key,v);p.start();self.addCleanup(p.stop)
        self.configure('staging')
    def configure(self,env):
        self.i['environment']=self.snapshot['environment']=env
        key='fixture:'+env
        self.registry.return_value={key:self.i}
        self.host.return_value=(Mock(),{'revoked':False,'scopes':{key:self.scope}})
        self.bindings.return_value={key:self.binding}
    def go(self):return d.observe('fixture',self.i['environment'],time.monotonic()+10)
    def test_local_both_envs(self):
        for env in ('staging','production'):
            self.configure(env);r=self.go()
            self.assertEqual(r['reader'],'original_local_wpcli')
            self.assertEqual(r['table_count'],1)
            self.assertFalse(r['execution_authorized'])
        self.remote.assert_not_called()
    def test_remote_same_contract(self):
        self.scope['registry_binding']='remote:staging'
        self.remote.return_value={'target':self.i,'reader':'cross_ssh_wpcli','endpoint_sha256':'a'*64,
            'snapshot_sha256':'b'*64,'readiness_sha256':'c'*64,'table_count':1,'router_observation_sha256':'d'*64}
        self.assertEqual(self.go()['contract'],'mad4b.database.inventory-observation.v1')
        self.local.assert_not_called()
    def test_no_local_authority(self):
        self.scope['allow_operator']=False
        with self.assertRaisesRegex(ValueError,'PROVIDER_UNAVAILABLE'):self.go()
        self.local.assert_not_called()
    def test_local_conflicting_scope(self):
        self.scope['site_uuid']='foreign'
        with self.assertRaisesRegex(ValueError,'PROVIDER_UNAVAILABLE'):self.go()
    def test_binding_change(self):
        self.bindings.side_effect=[{'fixture:staging':self.binding},
                                   {'fixture:staging':dict(self.binding,target_container='new')}]
        with self.assertRaisesRegex(ValueError,'SCOPE_CHANGED'):self.go()
    def test_no_fallback_on_local_failure(self):
        self.local.side_effect=ValueError('READ_FAILED')
        with self.assertRaisesRegex(ValueError,'READ_FAILED'):self.go()
        self.remote.assert_not_called()
