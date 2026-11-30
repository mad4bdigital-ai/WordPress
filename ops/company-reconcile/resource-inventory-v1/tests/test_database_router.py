import json,unittest
from unittest.mock import Mock,patch
from test_single_router import load

class DatabaseRouterTests(unittest.TestCase):
    def setUp(self):
        self.r=load()
        self.target='fixture:staging'
        self.scope={'site_uuid':'site','canonical_origin':'https://fixture.test','environment':'staging',
                    'preferences':['cross_ssh_wpcli','hostinger_pinned_read'],
                    'providers':{'cross_ssh_wpcli':{'registered_target':'host:staging','expected_root':'/fixed/root'},
                                 'hostinger_pinned_read':{}},
                    'database_schema_inventory_read':{'operation':self.r.DATABASE_OP,'enabled':True,
                        'probe_sha256':self.r._resource_sha(self.r.root_database_probe())}}
        self.policy={'targets':{self.target:self.scope},'allowed_read_operations':[self.r.DATABASE_OP]}
        ident={'site_uuid':'site','origin':'https://fixture.test','environment':'staging','enrolled':True,'read_only':True,'authorizing':False}
        self.doc={'endpoint':{**ident,'contract':'mad4b.database.wordpress-endpoint-observation.v1','endpoint_sha256':'a'*64,
                              'table_prefix':'wp_','mutation_performed':False},
                  'schema':{**ident,'contract':'mad4b.database.structural-census.v1','complete_schema_verified':False,
                            'tables':{'options':{'table':{},'columns':[{}],'indexes':[],'constraints':[],'keys':[]}}}}
        self.module=Mock();self.module.guard.return_value='/fixed/root'
        self.module.ssh_base.return_value=(['ssh'],'host',None,None)
        self.module.ssh_cmd.return_value=['pinned-ssh']
        self.dispatch=Mock()
        self.dispatch.side_effect=lambda *args:Mock(returncode=0,stdout=json.dumps(self.doc))
        self.cross=Mock(return_value='READY');self.pinned=Mock(return_value='READY')
        for k,v in [('load',Mock(return_value=self.policy)),('registered_target',Mock(return_value=True)),
                    ('authority',Mock(return_value='VERIFIED')),('cross_preflight',self.cross),
                    ('pinned_hostinger_preflight',self.pinned),('registry_module',Mock(return_value=self.module)),
                    ('pinned_hostinger_read_scope',Mock(return_value=(self.module,'/fixed/root','host'))),
                    ('_resource_bounded_command',self.dispatch)]:
            p=patch.object(self.r,k,v);p.start();self.addCleanup(p.stop)
    def test_cross_ssh_and_pinned_in_both_environments(self):
        for env in ('staging','production'):
            for lane in ('cross_ssh_wpcli','hostinger_pinned_read'):
                self.target='fixture:'+env
                self.scope['environment']=env
                self.policy['targets']={self.target:self.scope}
                self.scope['preferences']=[lane]
                for item in self.doc.values():item['environment']=env
                self.assertEqual(self.r.database_inventory(self.target)['provider'],lane)
        self.assertEqual(self.dispatch.call_count,4)
    def test_global_allowlist_required(self):
        self.policy['allowed_read_operations']=['wordpress.home.read']
        self.assertEqual(self.r.database_inventory_status(self.target)['state'],'DATABASE_OPERATION_NOT_ADMITTED')
        with self.assertRaises(ValueError):self.r.database_inventory(self.target)
        self.dispatch.assert_not_called()
    def test_exact_payload_pin_required(self):
        self.scope['database_schema_inventory_read']['probe_sha256']='0'*64
        with self.assertRaises(ValueError):self.r.database_inventory(self.target)
        self.dispatch.assert_not_called()
    def test_authority_required(self):
        self.r.authority.return_value='AUTHORITY_DENIED'
        with self.assertRaises(ValueError):self.r.database_inventory(self.target)
        self.dispatch.assert_not_called()
    def test_only_before_dispatch_fallback(self):
        self.cross.return_value='PROVIDER_UNAVAILABLE'
        self.assertEqual(self.r.database_inventory(self.target)['provider'],'hostinger_pinned_read')
        self.dispatch.assert_called_once()
    def test_no_fallback_after_failed_dispatch(self):
        self.dispatch.side_effect=None
        self.dispatch.return_value=Mock(returncode=1,stdout='')
        with self.assertRaises(RuntimeError):self.r.database_inventory(self.target)
        self.dispatch.assert_called_once()
        self.pinned.assert_not_called()
    def test_read_only_scope_never_uses_cross_ssh(self):
        self.scope['read_only_hostinger_binding']=True
        self.assertEqual(self.r.database_inventory(self.target)['provider'],'hostinger_pinned_read')
        self.cross.assert_not_called()
    def test_reject_wrong_environment(self):
        self.doc['endpoint']['environment']='production'
        with self.assertRaisesRegex(ValueError,'IDENTITY_MISMATCH'):self.r.database_inventory(self.target)
    def test_scalar_router_cannot_dispatch_typed_probe(self):
        self.assertEqual(self.r.plan(self.target,self.policy,operation=self.r.DATABASE_OP)['state'],'DENIED')
        self.assertEqual(self.r.run(self.target,'fixture-id',self.policy,operation=self.r.DATABASE_OP)['state'],'DENIED')
    def test_original_probe_matches_source(self):
        from database_schema_capture import combined_probe
        self.assertEqual(self.r.root_database_probe(),('<?php\n'+combined_probe()+'\n').encode())
