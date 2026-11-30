import sys,unittest
from pathlib import Path
from unittest.mock import Mock,patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import live_inventory as live

class ProviderFleet(unittest.TestCase):
    def setUp(self):
        self.a={'company':'example','environment':'staging','site_uuid':'target','origin':'https://example.test'}
        self.b=dict(self.a,environment='production',site_uuid='production')
        self.scope={'site_uuid':'target','canonical_origin':self.a['origin'],'registry_binding':'hosting-2:staging'}
        self.plan={'contract':'mad4b.provider-recertification-plan.v1','provider_id':'jetengine','read_only':True,'authorizing':False,'selected_capability_ids':['post_meta.bounded-write'],'selected_ability':'jetengine/update-post-meta','technical_review_candidates':[]}
        self.response=dict(self.a,enrolled=True,plan=self.plan)
        self.args=('jetengine','post_meta.bounded-write','jetengine/update-post-meta')
    def test_exact_observation(self):
        self.assertEqual(live.validate_provider_observation(self.a,self.response,*self.args)['plan'],self.plan)
    def test_wrong_scope(self):
        for k in ('site_uuid','origin','environment','enrolled'):
            with self.assertRaisesRegex(ValueError,'IDENTITY_MISMATCH'):
                live.validate_provider_observation(self.a,dict(self.response,**{k:None}),*self.args)
    def test_old_runtime(self):
        plan=dict(self.plan);del plan['technical_review_candidates']
        with self.assertRaisesRegex(ValueError,'UPGRADE_REQUIRED'):
            live.validate_provider_observation(self.a,dict(self.response,plan=plan),*self.args)
    def test_selector_drift(self):
        plan=dict(self.plan,selected_capability_ids=['post_meta.read'])
        with self.assertRaisesRegex(ValueError,'UPGRADE_REQUIRED'):
            live.validate_provider_observation(self.a,dict(self.response,plan=plan),*self.args)
    def test_invalid_selector_not_interpolated(self):
        for args in [("x';evil",),('jetengine','x;evil'),('jetengine','','x;evil')]:
            with self.assertRaises(ValueError):live.provider_plan_payload(*args)
        self.assertIn('recertification_plan',live.provider_plan_payload(*self.args))
    def test_fleet_preserves_unadmitted_production(self):
        reader=Mock();reader.remote_wordpress_read.return_value=(self.response,'runtime')
        registry={'example:staging':self.a,'example:production':self.b}
        scopes={'example:staging':self.scope,'example:production':dict(self.scope,registry_binding='hosting-2:production',site_uuid='production')}
        with patch.object(live,'host_reader',return_value=(reader,{'scopes':scopes})),patch.object(live,'registered_environments',return_value=registry),patch.object(live,'local_bindings',return_value={}),patch.object(live,'central_provider_groups',return_value={'unresolved':[]}) as groups:
            r=live.collect_provider_fleet(*self.args)
            self.assertEqual(r['observed_count'],1)
            self.assertEqual(r['unresolved_environments'],['example:production'])
            self.assertFalse(r['complete_grouping'])
            self.assertEqual(len(groups.call_args.args[0]),1)
            reader.remote_wordpress_read.assert_called_once()
    def test_grouping_failure_explicit(self):
        reader=Mock();reader.remote_wordpress_read.return_value=(self.response,'runtime')
        with patch.object(live,'host_reader',return_value=(reader,{'scopes':{'example:staging':self.scope}})),patch.object(live,'registered_environments',return_value={'example:staging':self.a}),patch.object(live,'local_bindings',return_value={}),patch.object(live,'central_provider_groups',side_effect=ValueError('UNAVAILABLE')):
            r=live.collect_provider_fleet(*self.args)
        self.assertTrue(r['complete_environment_coverage'])
        self.assertFalse(r['complete_grouping'])
        self.assertEqual(r['grouping_error'],'UNAVAILABLE')
    def test_central_command_readonly(self):
        import json
        result={'contract':'mad4b.company-reconcile.provider-review-groups.v1','read_only':True,'authorizing':False,'mutation_performed':False,'certification_reuse_authorized':False}
        with patch.object(live.subprocess,'check_output',return_value=json.dumps(result)) as proc:
            self.assertEqual(live.central_provider_groups([]),result)
            self.assertEqual(proc.call_args.kwargs['input'],'[]')
            self.assertIn('company-provider-review-plan',proc.call_args.args[0])
            self.assertEqual(proc.call_args.args[0][5],live.CENTRAL[4])

if __name__=='__main__':unittest.main()

class ResourceReaderPolicy(unittest.TestCase):
    def test_pinned_inventory_admission_does_not_grant_other_operations(self):
        identity={'company':'example','environment':'production','site_uuid':'target','origin':'https://example.test'}
        scope={'site_uuid':'target','canonical_origin':identity['origin'],'registry_binding':'hosting-2:production'}
        with patch.object(live,'pinned_resource_available',return_value=True) as admitted:
            self.assertEqual(live.resource_reader_selection(identity,scope),'ORIGINAL_PINNED_RESOURCE_READ')
            admitted.assert_called_once_with(identity,scope)
            self.assertEqual(live.reader_selection(identity,scope),'NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED')
    def test_unadmitted_production_remains_unavailable(self):
        identity={'company':'example','environment':'production','site_uuid':'target','origin':'https://example.test'}
        with patch.object(live,'pinned_resource_available',return_value=False):
            self.assertEqual(live.resource_reader_selection(identity,{'registry_binding':'p'}),'NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED')
