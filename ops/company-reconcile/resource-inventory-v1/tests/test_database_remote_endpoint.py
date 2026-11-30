import sys,time,unittest
from pathlib import Path
from unittest.mock import Mock,patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_remote_endpoint as e

class RemoteEndpointTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.wp={'contract':'mad4b.database.wordpress-endpoint-observation.v1',**self.i,
                 'endpoint_sha256':'a'*64,'table_prefix':'wp_','enrolled':True,
                 'read_only':True,'authorizing':False,'mutation_performed':False}
        self.s={'contract':'mad4b.database.structural-census.v1',**self.i,'enrolled':True,
                'read_only':True,'authorizing':False,'complete_schema_verified':False,
                'tables':{'options':{'table':{'TABLE_TYPE':'BASE TABLE','ENGINE':'InnoDB'},
                                    'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'keys':[],'constraints':[]}}}
        self.router=Mock()
        self.registry=Mock()
        self.configure('staging','cross_ssh_wpcli')
        for attr,value in [('registered_environments',self.registry),
                           ('local_operator',Mock(return_value=Mock(original_router=Mock(return_value=self.router))))]:
            p=patch.object(e.live,attr,value);p.start();self.addCleanup(p.stop)
    def configure(self,env,lane):
        self.i['environment']=self.wp['environment']=self.s['environment']=env
        key='fixture:'+env
        self.registry.return_value={key:self.i}
        self.router.database_inventory_status.return_value={'state':'DATABASE_OPERATION_ADMITTED',
            'operation':'database.schema.inventory.read','target':key,'site_uuid':'site',
            'canonical_origin':self.i['origin'],'environment':env,'providers':[lane],'authorizing':False}
        self.router.database_inventory.return_value={'contract':'mad4b.database.remote-router-observation.v1',
            'operation':'database.schema.inventory.read','target':key,'provider':lane,
            'observation':{'endpoint':self.wp,'schema':self.s},'read_only':True,
            'authorizing':False,'mutation_performed':False}
    def go(self):return e.observe('fixture',self.i['environment'],time.monotonic()+10)
    def test_environment_and_transport_are_independent(self):
        for env in ('staging','production'):
            for lane in ('cross_ssh_wpcli','hostinger_pinned_read'):
                with self.subTest(env=env,lane=lane):
                    self.configure(env,lane)
                    out=self.go()
                    self.assertEqual(out['reader'],lane)
                    self.assertEqual(out['table_count'],1)
                    self.assertFalse(out['backup_execution_ready'])
                    self.assertFalse(out['database_container_required'])
    def test_denied_no_read(self):
        self.router.database_inventory_status.return_value={'state':'DENIED'}
        with self.assertRaisesRegex(ValueError,'NOT_ADMITTED'):self.go()
        self.router.database_inventory.assert_not_called()
    def test_identity_mismatch(self):
        self.wp['site_uuid']='foreign'
        with self.assertRaisesRegex(ValueError,'ENDPOINT_OBSERVATION_INVALID'):self.go()
    def test_scope_changed(self):
        self.registry.side_effect=[{'fixture:staging':self.i},{}]
        with self.assertRaisesRegex(ValueError,'SCOPE_CHANGED'):self.go()
    def test_wrong_provider(self):
        self.router.database_inventory.return_value['provider']='unknown'
        with self.assertRaisesRegex(ValueError,'OBSERVATION_INVALID'):self.go()
