import copy,hashlib,json,sys,unittest
from pathlib import Path
from unittest.mock import Mock,patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'router-integration'))
import pinned_resource_provider as provider

class PinnedProvider(unittest.TestCase):
    def setUp(self):
        self.key='example:production'
        self.probe=b'<?php echo "fixture";'
        self.scope={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production','read_only_hostinger_binding':True,'preferences':['hostinger_pinned_read'],'providers':{'hostinger_pinned_read':{}},'resource_inventory_read':{'operation':provider.OP,'enabled':True,'probe_sha256':provider.sha(self.probe)}}
        self.policy={'targets':{self.key:self.scope},'allowed_read_operations':[provider.OP]}
        self.data=dict.fromkeys(provider.KEYS,None)
        for k in provider.MAPS:self.data[k]={}
        self.data.update(contract=provider.CONTRACT,site_uuid='target',origin=self.scope['canonical_origin'],environment='production',profile_digest='a'*64,enrolled=True,resources=[])
        self.router=Mock()
        self.router.root_resource_probe.return_value=self.probe
        self.router.load.return_value=self.policy
        self.router.operation_allowed.return_value=True
        self.router.registered_target.return_value=True
        self.router.authority.return_value='VERIFIED'
        self.router.pinned_hostinger_preflight.return_value='READY'
        module=Mock();module.ssh_cmd.return_value=['fake-ssh']
        self.router.pinned_hostinger_read_scope.return_value=(module,'/fixed/root','fixed-host')
        self.router.command.return_value=Mock(returncode=0,stdout=json.dumps(self.data))
    def read(self):
        with patch.object(provider,"bounded_command",self.router.command):
            return provider.read(self.router,self.key)
    def test_exact_read(self):
        self.assertEqual(self.read(),self.data)
        self.assertEqual(self.router.pinned_hostinger_preflight.call_count,2)
        self.assertEqual(self.router.command.call_count,1)
        self.assertIn('wp --skip-themes eval',self.router.command.call_args.args[0][-1])
    def test_home_read_not_inventory_grant(self):
        self.policy['allowed_read_operations']=['wordpress.home.read']
        with self.assertRaisesRegex(ValueError,'NOT_ADMITTED'):self.read()
        self.router.command.assert_not_called()
    def test_per_scope_opt_in_required(self):
        self.scope['resource_inventory_read']['enabled']=False
        with self.assertRaisesRegex(ValueError,'NOT_ADMITTED'):self.read()
        self.router.command.assert_not_called()
    def test_wrong_payload_digest(self):
        self.router.root_resource_probe.return_value=b'<?php other'
        with self.assertRaisesRegex(ValueError,'NOT_ADMITTED'):self.read()
    def test_denied_original_authority(self):
        self.router.authority.return_value='AUTHORITY_DENIED'
        with self.assertRaisesRegex(ValueError,'NOT_ADMITTED'):self.read()
        self.router.command.assert_not_called()
    def test_wrong_identity(self):
        self.router.command.return_value.stdout=json.dumps(dict(self.data,site_uuid='other'))
        with self.assertRaisesRegex(ValueError,'IDENTITY_MISMATCH'):self.read()
    def test_unexpected_schema(self):
        self.router.command.return_value.stdout=json.dumps(dict(self.data,submissions=[]))
        with self.assertRaisesRegex(ValueError,'SCHEMA_INVALID'):self.read()
    def test_duplicate_json_key_rejected(self):
        self.router.command.return_value.stdout='{"site_uuid":"a","site_uuid":"b"}'
        with self.assertRaisesRegex(ValueError,'DUPLICATE_JSON_KEY'):self.read()
    def test_no_dispatch_after_preflight_failure(self):
        self.router.pinned_hostinger_preflight.return_value='SCOPE_MISMATCH'
        with self.assertRaisesRegex(ValueError,'PRE_READ'):self.read()
        self.router.command.assert_not_called()
    def test_postflight_failure_no_replay(self):
        self.router.pinned_hostinger_preflight.side_effect=['READY','SCOPE_MISMATCH']
        with self.assertRaisesRegex(ValueError,'POST_READ'):self.read()
        self.router.command.assert_called_once()
    def test_revocation_during_read(self):
        fresh=copy.deepcopy(self.policy)
        fresh['targets'][self.key]['resource_inventory_read']['enabled']=False
        self.router.load.side_effect=[self.policy,fresh]
        with self.assertRaisesRegex(ValueError,'SCOPE_CHANGED'):self.read()
        self.router.command.assert_called_once()
    def test_transport_error_no_replay(self):
        self.router.command.return_value.returncode=1
        with self.assertRaisesRegex(RuntimeError,'READ_FAILED'):self.read()
        self.router.command.assert_called_once()

    def test_status_requires_admission_without_dispatch(self):
        self.assertEqual(provider.status(self.router,self.key)['state'],'RESOURCE_OPERATION_ADMITTED')
        self.scope['resource_inventory_read']['enabled']=False
        self.assertEqual(provider.status(self.router,self.key)['state'],'RESOURCE_OPERATION_NOT_ADMITTED')
        self.router.command.assert_not_called()

    def test_empty_php_map_normalized(self):
        self.router.command.return_value.stdout=json.dumps(dict(self.data,definition_tables=[]))
        self.assertEqual(self.read()['definition_tables'],{})
    def test_reflected_provider_evidence_contract(self):
        data=dict(self.data,registered_widget_providers={'grid':{'state':'REFLECTED_SOURCE'}},
                  registered_dynamic_tag_providers=[],option_source_providers=[{'state':'UNRESOLVED_CALLBACK'}])
        actual=provider.validate_payload(json.dumps(data),self.scope)
        self.assertEqual(actual['registered_widget_providers'],data['registered_widget_providers'])
        self.assertEqual(actual['registered_dynamic_tag_providers'],{})
        self.assertEqual(actual['option_source_providers'],data['option_source_providers'])
        actual=provider.validate_payload(json.dumps(self.data),self.scope)
        self.assertIsNone(actual['registered_dynamic_tag_providers'])
        self.assertIsNone(actual['option_source_providers'])
    def test_malformed_provider_evidence_rejected(self):
        for key,value in [('registered_widget_providers',['bad']),('registered_dynamic_tag_providers',{'tag':{'state':1}}),
                          ('option_source_providers',{}),('option_source_providers',[{'state':None}])]:
            with self.subTest(key=key,value=value),self.assertRaisesRegex(ValueError,'RESOURCE_(PROVIDER_MAP|CALLBACK_ROWS)_INVALID'):
                provider.validate_payload(json.dumps(dict(self.data,**{key:value})),self.scope)
    def test_missing_reflected_field_rejected(self):
        data=dict(self.data);del data['option_source_providers']
        with self.assertRaisesRegex(ValueError,'RESOURCE_SCHEMA_INVALID'):
            provider.validate_payload(json.dumps(data),self.scope)
    def test_nonfinite_json_rejected(self):
        self.router.command.return_value.stdout=json.dumps(dict(self.data,theme=float('nan')))
        with self.assertRaisesRegex(ValueError,'NONFINITE_JSON'):self.read()
    def test_invalid_resource_row_rejected(self):
        self.router.command.return_value.stdout=json.dumps(dict(self.data,resources=[{'type':'customer','slug':'x'}]))
        with self.assertRaisesRegex(ValueError,'ROW_IDENTITY'):self.read()
    def test_actual_bounded_process(self):
        result=provider.bounded_command([sys.executable,'-c','print("ok")'],2)
        self.assertEqual(result.stdout,'ok\n')
    def test_actual_stdout_bound(self):
        with self.assertRaisesRegex(ValueError,'STDOUT_BOUND'):
            provider.bounded_command([sys.executable,'-c','print("x"*100000)'],2,max_stdout=1024)
    def test_actual_stderr_bound(self):
        with self.assertRaisesRegex(ValueError,'STDERR_BOUND'):
            provider.bounded_command([sys.executable,'-c','import sys;sys.stderr.write("x"*100000)'],2,max_stderr=1024)
    def test_actual_timeout(self):
        with self.assertRaises(TimeoutError):
            provider.bounded_command([sys.executable,'-c','import time;time.sleep(10)'],0.1)
