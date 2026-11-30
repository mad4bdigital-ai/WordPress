import copy,sys,time,unittest
from pathlib import Path
from unittest.mock import Mock,patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_backup_target as b

class BackupTargetTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture',
                'environment':'staging','site_uuid':'site','canonical_origin':'https://fixture.test',
                'coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,
                'read_only':True,'authorization_created':False,'native_execution_performed':False}
        self.wp={'table_prefix':'wp_','endpoint_sha256':'e'*64}
        row={'table':{'TABLE_TYPE':'BASE TABLE','ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],
             'indexes':[],'keys':[],'constraints':[]}
        self.snapshot={'contract':'mad4b.database.structural-census.v1',**self.i,'enrolled':True,
                       'read_only':True,'authorizing':False,'complete_schema_verified':False,
                       'tables':{'alpha':copy.deepcopy(row),'beta':copy.deepcopy(row)}}
        self.policy={'revoked':False,'allow_raw_sql':True,
                     'scopes':{'fixture:staging':{'allow_operator':True,'allow_sql':True}}}
        self.op=Mock();self.op.authority.return_value=self.policy
        self.op.scoped_sql_runtime.return_value=self.t
        self.endpoint=Mock(return_value={'native_schema_selection_verified':True})

        self.registry=Mock(return_value={'fixture:staging':self.i})
        for obj,attr,value in [(b.live,'registered_environments',self.registry),
                              (b.live,'host_reader',Mock(return_value=(Mock(),self.policy))),
                              (b.live,'local_bindings',Mock(return_value={'fixture:staging':{}})),
                              (b,'original_operator',Mock(return_value=self.op)),
                              (b,'verify_selected_endpoint',self.endpoint),
                              (b,'combined_observation',Mock(return_value=(self.wp,self.snapshot)))]:
            p=patch.object(obj,attr,value);p.start();self.addCleanup(p.stop)
    def go(self,selected=None,expected=None):
        return b.resolve('fixture','staging',selected or ['alpha','beta'],10,time.monotonic()+15,
                         expected=expected)
    def test_real_plan_built_from_original_metadata(self):
        ctx=self.go()
        self.assertEqual(ctx['physical_tables'],['wp_alpha','wp_beta'])
        self.assertEqual(ctx['reviewed_plan']['table_count'],2)
        self.assertEqual(self.endpoint.call_count,2)
        self.assertFalse(b.observation(ctx)['execution_authorized'])
        self.assertEqual(self.op.scoped_sql_runtime.call_count,2)
    def test_native_endpoint_conflict(self):
        self.endpoint.side_effect=ValueError('ENDPOINT_MISMATCH')
        with self.assertRaisesRegex(ValueError,'ENDPOINT_MISMATCH'):self.go()
    def test_container_changed_during_resolution(self):
        self.op.scoped_sql_runtime.side_effect=[self.t,dict(self.t,database_container_id='d'*64)]
        with self.assertRaisesRegex(ValueError,'TARGET_CHANGED'):self.go()
    def test_central_identity_changed(self):
        self.registry.side_effect=[{'fixture:staging':self.i},{'fixture:staging':dict(self.i,site_uuid='other')}]
        with self.assertRaisesRegex(ValueError,'TARGET_CHANGED'):self.go()
    def test_readback_plan_drift(self):
        prior=self.go()
        self.snapshot['tables']['alpha']['columns'].append({'COLUMN_NAME':'new'})
        with self.assertRaisesRegex(ValueError,'PREIMAGE_CHANGED'):self.go(expected=prior)
    def test_prefix_change_detected(self):
        prior=copy.deepcopy(self.go())
        self.wp['table_prefix']='other_'
        with self.assertRaisesRegex(ValueError,'PREIMAGE_CHANGED'):self.go(expected=prior)
    def test_dependency_closure(self):
        self.snapshot['tables']['alpha']['keys']=[{'reference_scope':'same_site_prefix','reference_table':'beta'}]
        with self.assertRaisesRegex(ValueError,'SCOPE_NOT_QUALIFIED'):self.go(['alpha'])
    def test_revoked_native_scope(self):
        self.op.authority.return_value=dict(self.policy,revoked=True)
        with self.assertRaisesRegex(ValueError,'SQL_READ_SCOPE'):self.go()
        self.endpoint.assert_not_called()
    def test_fresh_revalidation(self):
        prior=self.go()
        self.assertEqual(self.go(expected=prior)['reviewed_plan'],prior['reviewed_plan'])
    def test_production_not_admitted(self):
        with self.assertRaisesRegex(ValueError,'STAGING_BACKUP'):
            b.resolve('fixture','production',['alpha'],10,time.monotonic()+10)
