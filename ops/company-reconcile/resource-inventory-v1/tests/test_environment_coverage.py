import sys,unittest,copy
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import compare,live_inventory as live

class EnvironmentCoverage(unittest.TestCase):
    def setUp(self):
        self.a={'contract':compare.CONTRACT,'origin':'https://tours.dev.mad4b.com','site_uuid':'source','enrolled':True,'environment':'staging','plugins':{},'post_types':{},'taxonomies':{},'definition_tables':{},'wpml_translation_policy':{},'selected_definition_options':{},'languages':['en'],'registered_widgets':[],'definition_option_names':[],'default_language':'en','theme':'test','resources':[],'jet_definitions':{}}
        self.b=copy.deepcopy(self.a);self.b.update(origin='https://example.test',site_uuid='target',environment='production')
        self.policy={'contract':'mad4b.company-start-reconcile-completeness.v1','stages':{'functional':['plugin_activation']}}
        self.identity={'company':'example','environment':'production','site_uuid':'target','origin':'https://example.test'}
        self.scope={'site_uuid':'target','canonical_origin':'https://example.test','registry_binding':'hosting-2:production'}
    def test_production_comparison_explicit_and_read_only(self):
        r=compare.plan(self.a,self.b,self.policy,'target',self.b['origin'],expected_environment='production')
        self.assertEqual(r['target_environment'],'production')
        self.assertFalse(r['authorizing'])
        self.assertFalse(r['mutation_performed'])
        self.assertFalse(r['reconcile_closure_accepted'])
    def test_wrong_environment_rejected(self):
        with self.assertRaises(ValueError):compare.plan(self.a,self.b,self.policy,'target',self.b['origin'],expected_environment='staging')
    def test_cross_environment_baseline_rejected(self):
        baseline=compare.plan(self.a,self.b,self.policy,'target',self.b['origin'],expected_environment='production')['inventory_baseline']
        b=dict(self.b,environment='staging')
        with self.assertRaises(ValueError):compare.plan(self.a,b,self.policy,'target',b['origin'],baseline)
    def test_reader_not_promoted_by_discovery(self):
        self.assertEqual(live.reader_selection(self.identity,self.scope),'NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED')
        self.assertEqual(live.reader_selection(self.identity,dict(self.scope,registry_binding=None)),'NATIVE_LOCAL_RESOURCE_READER_NOT_QUALIFIED')
    def test_unbound_future_environment_visible(self):
        self.assertEqual(live.reader_selection(dict(self.identity,environment='testing'),None),'EXACT_HOST_SCOPE_NOT_REGISTERED')
    def test_mismatched_staging_identity_rejected(self):
        self.assertEqual(live.reader_selection(dict(self.identity,environment='staging',site_uuid='wrong'),self.scope),'CENTRAL_AND_HOST_SCOPE_MISMATCH')
    def test_fleet_reports_all_and_reads_source_once(self):
        staging=dict(self.identity,environment='staging')
        registry={'example:production':self.identity,'example:staging':staging,'example:testing':dict(self.identity,environment='testing'),'tours-central:staging':{'company':'tours-central','environment':'staging','site_uuid':'source','origin':self.a['origin']}}
        scopes={'example:production':self.scope,'example:staging':dict(self.scope,registry_binding='hosting-2:staging')}
        with patch.object(live,'host_reader',return_value=(None,{'scopes':scopes})),patch.object(live,'local_bindings',return_value={}),patch.object(live,'registered_environments',return_value=registry),patch.object(live,'source_snapshot',return_value=self.a) as source,patch.object(live,'collect',return_value={'read_only':True}) as collect:
            r=live.collect_fleet()
        self.assertEqual(set(r['coverage']),set(registry))
        self.assertEqual(r['unresolved_environments'],['example:production','example:testing'])
        self.assertEqual(r['coverage']['tours-central:staging']['reader_state'],'SOURCE_VERIFIED')
        self.assertFalse(r['complete_environment_coverage'])
        self.assertEqual(source.call_count,1)
        self.assertEqual(collect.call_count,1)

    def test_local_reader_requires_exact_root_binding(self):
        scope={'allow_operator':True}
        binding={'site_uuid':'target','canonical_origin':'https://example.test','target_container':'old-alias'}
        self.assertEqual(live.reader_selection(self.identity,scope,binding),'ORIGINAL_LOCAL_WPCLI_READ')
        self.assertEqual(live.reader_selection(self.identity,scope,dict(binding,site_uuid='other')),'NATIVE_LOCAL_RESOURCE_READER_NOT_QUALIFIED')
        self.assertEqual(live.reader_selection(self.identity,{'allow_operator':False},binding),'NATIVE_LOCAL_RESOURCE_READER_NOT_QUALIFIED')
    def test_local_read_uses_original_resolver_and_rechecks_profile(self):
        from unittest.mock import Mock
        original=Mock()
        original.Blocked=RuntimeError;original.Deferred=RuntimeError
        proof={'site_uuid':'target','authority_ready':True}
        original.exact_container.return_value=('resolved-runtime',proof)
        original.wp.return_value=self.b
        original.origin_proof.return_value=proof
        with patch.object(live,'local_operator',return_value=original):
            self.assertEqual(live.local_resource_read(self.identity),self.b)
            original.exact_container.assert_called_once_with({'site_uuid':'target','canonical_origin':'https://example.test','environment':'production'})
            self.assertEqual(original.wp.call_args.args[0],'resolved-runtime')
            original.origin_proof.return_value=dict(proof,authority_ready=False)
            with self.assertRaisesRegex(ValueError,'LOCAL_PROFILE_CHANGED'):
                live.local_resource_read(self.identity)

    def test_pinned_identity_does_not_grant_inventory(self):
        from unittest.mock import Mock
        original=Mock()
        original.load.return_value={'targets':{'example:production':dict(self.identity,canonical_origin=self.identity['origin'])},'allowed_read_operations':['wordpress.home.read']}
        original.operation_allowed.return_value=True
        original.plan.return_value={'contract':'mad4b.unified-execution-router.v1','target':'example:production','site_uuid':'target','canonical_origin':self.identity['origin'],'environment':'production','operation':'wordpress.home.read','state':'READY','selected_lane':'hostinger_pinned_read','binding_evidence':'ORIGINAL_SCOPE_PINNED_HOSTINGER_LIVE_WORDPRESS','production_mutation':False,'effect_state':'NOT_STARTED'}
        worker=Mock();worker.original_router.return_value=original
        with patch.object(live,'local_operator',return_value=worker):
            r=live.original_pinned_identity_read(self.identity)
            self.assertTrue(r['identity_verified'])
            self.assertFalse(r['resource_inventory_authorized'])
            original.plan.return_value['site_uuid']='wrong'
            self.assertFalse(live.original_pinned_identity_read(self.identity)['identity_verified'])
    def test_fleet_preserves_identity_only_as_unresolved_inventory(self):
        scope=dict(self.scope,allow_pinned_wpcli_read=True)
        registry={'example:production':self.identity}
        with patch.object(live,'host_reader',return_value=(None,{'scopes':{'example:production':scope}})),patch.object(live,'local_bindings',return_value={}),patch.object(live,'registered_environments',return_value=registry),patch.object(live,'source_snapshot',return_value=self.a),patch.object(live,'pinned_resource_available',return_value=False),patch.object(live,'original_pinned_identity_read',return_value={'identity_verified':True,'resource_inventory_authorized':False}) as read,patch.object(live,'collect') as collect:
            r=live.collect_fleet()
        self.assertTrue(r['complete_identity_coverage'])
        self.assertFalse(r['complete_environment_coverage'])
        self.assertEqual(r['unresolved_environments'],['example:production'])
        read.assert_called_once()
        collect.assert_not_called()

    def test_source_candidate_is_not_runtime_admission(self):
        from unittest.mock import Mock
        original=Mock(spec=[])
        worker=Mock();worker.original_router.return_value=original
        with patch.object(live,'local_operator',return_value=worker):
            self.assertFalse(live.pinned_resource_available(self.identity,dict(self.scope,allow_pinned_wpcli_read=True)))
