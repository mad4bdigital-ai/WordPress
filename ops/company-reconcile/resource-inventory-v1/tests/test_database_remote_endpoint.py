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
        self.scope={'allow_operator':True,'allow_pinned_wpcli_read':True,'registry_binding':'hosting-1:staging',
                    'site_uuid':'site','canonical_origin':'https://fixture.test'}
        self.reader=Mock()
        self.reader.remote_wordpress_read.return_value=({'endpoint':self.wp,'schema':self.s},
                                                       'hosting-1-staging-external-wpcli')
        self.policy={'scopes':{'fixture:staging':self.scope}}
        self.registry=Mock(return_value={'fixture:staging':self.i})
        for attr,value in [('registered_environments',self.registry),
                           ('host_reader',Mock(return_value=(self.reader,self.policy)))]:
            p=patch.object(e.live,attr,value);p.start();self.addCleanup(p.stop)
    def go(self):return e.observe('fixture','staging',time.monotonic()+10)
    def test_remote_observation_no_docker(self):
        r=self.go()
        self.assertEqual(r['table_count'],1)
        self.assertFalse(r['database_container_required'])
        self.assertFalse(r['backup_execution_ready'])
        self.reader.remote_wordpress_read.assert_called_once()
        self.assertIn('information_schema.TABLES',self.reader.remote_wordpress_read.call_args.args[-1])
    def test_revoked_read_scope(self):
        self.scope['allow_pinned_wpcli_read']=False
        with self.assertRaisesRegex(ValueError,'READ_SCOPE_REQUIRED'):self.go()
        self.reader.remote_wordpress_read.assert_not_called()
    def test_remote_identity_mismatch(self):
        self.wp['site_uuid']='foreign'
        with self.assertRaisesRegex(ValueError,'ENDPOINT_OBSERVATION_INVALID'):self.go()
    def test_scope_changed(self):
        self.registry.side_effect=[{'fixture:staging':self.i},{}]
        with self.assertRaisesRegex(ValueError,'SCOPE_CHANGED'):self.go()
    def test_production_reader_not_assumed(self):
        with self.assertRaisesRegex(ValueError,'ENVIRONMENT_NOT_QUALIFIED'):
            e.observe('fixture','production',time.monotonic()+10)
