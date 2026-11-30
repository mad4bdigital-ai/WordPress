import importlib.util
from pathlib import Path
from unittest import TestCase, main
from unittest.mock import patch
from types import SimpleNamespace

spec=importlib.util.spec_from_file_location('site_operator',Path(__file__).with_name('company-site-operator-v1.py'))
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class InventoryTests(TestCase):
    def test_all_candidates_not_truncated(self):
        names=['php-'+str(i).zfill(16) for i in range(70)]
        with patch.object(m.subprocess,'run',return_value=SimpleNamespace(returncode=0,stdout='\n'.join(names+['nginx','php-invalid',names[0]]))):
            self.assertEqual(m.source_containers(),sorted(names))
    def test_inventory_failure_is_blocked(self):
        with patch.object(m.subprocess,'run',return_value=SimpleNamespace(returncode=1,stdout='')):
            with self.assertRaisesRegex(m.Blocked,'docker_container_inventory_failed'):
                m.source_containers()
    def test_target_after_30_is_found(self):
        names=['php-'+str(i).zfill(16) for i in range(70)]
        row={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production'}
        def probe(n):
            result={'contract':'mad4b.company-site.binding-readback.v1',**row,
                'effective_process_user':m.RUN_PHP_USER}
            for k in ('configured','origin_match','environment_match','deployment_binding_match','native_host_secret_available','authority_ready'):
                result[k]=True
            if n!=names[-1]:result['site_uuid']='other'
            return result
        with patch.object(m,'source_containers',return_value=names),patch.object(m,'origin_proof',side_effect=probe):
            self.assertEqual(m.exact_container(row)[0],names[-1])
    def test_duplicate_beyond_30_remains_ambiguous(self):
        names=['php-'+str(i).zfill(16) for i in range(70)]
        row={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production'}
        def probe(n):
            result={'contract':'mad4b.company-site.binding-readback.v1',**row}
            if n not in (names[0],names[-1]):result['site_uuid']='other'
            return result
        with patch.object(m,'source_containers',return_value=names),patch.object(m,'origin_proof',side_effect=probe):
            with self.assertRaisesRegex(m.Blocked,'local_wpcli_target_ambiguous'):
                m.exact_container(row)
class AuthorityObservationTests(TestCase):
    def setUp(self):
        self.row={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production','operation':'site.authority.inspect'}
        self.summary={'agent':True,'grant':True,'gates':True,'approval':True,'remote_write':False,'native_count':15}
        self.evidence={'contract':'mad4b.company-site.authority-readback.v1',**{k:self.row[k] for k in ('site_uuid','canonical_origin','environment')},
            'summary':self.summary,'read_only':True,'authorization_conferred':False,'mutation_performed':False}
    def test_local_and_remote_evidence(self):
        for remote in (False,True):
            state,data,contract=m.authority_observation(self.row,self.evidence,remote)
            self.assertEqual(state,'COMPLETED')
            self.assertEqual(contract,'mad4b.company-site.'+('remote-' if remote else '')+'authority-readback.v1')
            self.assertFalse(data['authorization_conferred'])
            diag=m.advisory_diagnostic(self.row,state,data,contract)
            self.assertEqual(diag['finding'],'AUTHORITY_INSPECTED')
            self.assertEqual(diag['authority_summary'],self.summary)
    def test_mismatch_and_claims_rejected(self):
        for field,value in [('site_uuid','foreign'),('environment','staging'),('authorization_conferred',True),('mutation_performed',True),('read_only',False)]:
            with self.subTest(field=field),self.assertRaisesRegex(m.Blocked,'authority_readback_identity_unverified'):
                m.authority_observation(self.row,dict(self.evidence,**{field:value}))
    def test_unexpected_summary_data_rejected(self):
        with self.assertRaisesRegex(m.Blocked,'authority_readback_shape_invalid'):
            m.authority_observation(self.row,dict(self.evidence,summary=dict(self.summary,unexpected='secret')))
    def test_local_route_calls_only_fixed_read(self):
        with patch.object(m,'exact_container',return_value=('fixture',{})),patch.object(m,'wp',return_value=self.evidence) as wp:
            self.assertEqual(m.perform(self.row)[0],'COMPLETED')
            wp.assert_called_once_with('fixture',['eval',m.AUTHORITY_PHP])
    def test_unknown_inventory_not_zero(self):
        state,data,_=m.authority_observation(self.row,dict(self.evidence,summary=dict(self.summary,native_count=None)))
        self.assertEqual(state,'COMPLETED');self.assertIsNone(data['summary']['native_count'])
    def test_registry_counts_extension_and_old_receipts(self):
        counts={'enabled_agents':2,'enabled_subjects':3,'grants':20,'wildcard_grants':0}
        state,data,contract=m.authority_observation(self.row,dict(self.evidence,summary=dict(self.summary,registry_counts=counts)),True)
        self.assertEqual(m.advisory_diagnostic(self.row,state,data,contract)['authority_summary']['registry_counts'],counts)
        self.assertNotIn('registry_counts',m.authority_observation(self.row,self.evidence)[1]['summary'])
    def test_registry_counts_reject_bad_shapes(self):
        counts={'enabled_agents':2,'enabled_subjects':3,'grants':20,'wildcard_grants':0}
        for bad in (dict(counts,enabled_agents=True),dict(counts,wildcard_grants=21),dict(counts,extra='secret'),dict(counts,grants=-1)):
            with self.subTest(bad=bad),self.assertRaisesRegex(m.Blocked,'authority_registry_counts_invalid'):
                m.authority_observation(self.row,dict(self.evidence,summary=dict(self.summary,registry_counts=bad)))
    def test_scope_observation_and_receipt_budget(self):
        import json,base64
        scope={'central':[10,0],'site':[5,5],'unknown':[0,0],'featured_drift':True}
        counts={'enabled_agents':1,'enabled_subjects':1,'grants':4,'wildcard_grants':0}
        summary=dict(self.summary,native_count=5,native_scope=scope,registry_counts=counts)
        state,data,contract=m.authority_observation(self.row,dict(self.evidence,summary=summary),True)
        diag=m.advisory_diagnostic(self.row,state,data,contract)
        self.assertEqual(diag['authority_summary']['native_scope'],scope)
        self.assertLessEqual(len(base64.b64encode(json.dumps(diag,separators=(',',':')).encode())),700)
    def test_scope_mismatch_rejected(self):
        scope={'central':[10,0],'site':[5,4],'unknown':[0,0],'featured_drift':True}
        with self.assertRaisesRegex(m.Blocked,'authority_native_scope_invalid'):
            m.authority_observation(self.row,dict(self.evidence,summary=dict(self.summary,native_count=5,native_scope=scope)))
class FederatedCatalogTests(TestCase):
    def setUp(self):
        self.row={'site_uuid':'target','canonical_origin':'https://example.test','environment':'production','operation':'site.catalog.inspect'}
        self.snapshot={'families':{'mad4b-read':{'mad4b/new-reader':True},'mad4b-other':{'vendor/new-write':False}},
            'candidates':['mad4b/new-reader','vendor/unregistered'],
            'operations':{'new_op':['vendor/new-write','vendor',True,False]},
            'alerts':{'content':5,'configuration':2,'css':None,'readiness_event_held':None}}
        self.evidence={'contract':'mad4b.company-site.catalog-readback.v1',**{k:self.row[k] for k in ('site_uuid','canonical_origin','environment')},
            'snapshot':self.snapshot,'read_only':True,'authorization_conferred':False,'mutation_performed':False}
    def test_discovered_families_preserved_and_no_execution(self):
        for remote in (False,True):
            state,data,contract=m.catalog_observation(self.row,self.evidence,remote)
            self.assertEqual(state,'COMPLETED')
            self.assertEqual(m.advisory_diagnostic(self.row,state,data,contract)['catalog_snapshot'],self.snapshot)
            self.assertFalse(data['authorization_conferred'])
    def test_identity_and_bad_snapshot(self):
        for change in ({'site_uuid':'foreign'},{'authorization_conferred':True},{'snapshot':dict(self.snapshot,operations={'bad':['vendor/new-write','vendor',False,True]})},{'snapshot':dict(self.snapshot,families={'x':{'vendor/new-write':'false'}})}):
            with self.subTest(change=change),self.assertRaises(m.Blocked):
                m.catalog_observation(self.row,dict(self.evidence,**change))
    def test_fixed_local_read_route(self):
        with patch.object(m,'exact_container',return_value=('fixture',{})),patch.object(m,'wp',return_value=self.evidence) as wp:
            self.assertEqual(m.perform(self.row)[0],'COMPLETED')
            wp.assert_called_once_with('fixture',['eval',m.CATALOG_PHP],120)
    def test_alert_sources_reconcile_to_original_totals(self):
        sources={'content':{'provider-a':3,'provider-b':2},'configuration':{'probe':2}}
        evidence=dict(self.evidence,snapshot=dict(self.snapshot,alert_sources=sources))
        self.assertEqual(m.catalog_observation(self.row,evidence)[1]['snapshot']['alert_sources'],sources)
        sources['content']['provider-a']=4
        with self.assertRaisesRegex(m.Blocked,'catalog_alert_source_counts_invalid'):m.catalog_observation(self.row,evidence)
    def test_native_configuration_routing(self):
        routing={'groups':{'investigation':{'investigate_root_cause':1},'configuration':{'configuration_job_manual_promotion':1}},'unclassified':0}
        e=dict(self.evidence,snapshot=dict(self.snapshot,configuration_routing=routing))
        self.assertEqual(m.catalog_observation(self.row,e)[1]['snapshot']['configuration_routing'],routing)
        routing['unclassified']=1
        with self.assertRaisesRegex(m.Blocked,'catalog_alert_routing_invalid'):m.catalog_observation(self.row,e)
    def test_unknown_future_route_preserved_without_execution(self):
        routing={'groups':{'future_family':{'future_next_action':2}},'unclassified':0}
        state,data,_=m.catalog_observation(self.row,dict(self.evidence,snapshot=dict(self.snapshot,configuration_routing=routing)))
        self.assertEqual(state,'COMPLETED');self.assertFalse(data['authorization_conferred'])
    def test_provider_observations_preserve_unknown_and_stale(self):
        obs={'adapter_states':{'LOCAL_ABILITIES_ONLY_NO_HANDSHAKE':4},'css_probe':{'fresh':False,'complete':True,'observed_issues':7},'event_checks':{'activation_ready':False}}
        evidence=dict(self.evidence,snapshot=dict(self.snapshot,provider_observations=obs))
        self.assertEqual(m.catalog_observation(self.row,evidence)[1]['snapshot']['provider_observations'],obs)
        obs['css_probe']['fresh']=True
        with self.assertRaisesRegex(m.Blocked,'catalog_provider_observations_invalid'):m.catalog_observation(self.row,evidence)
    def test_provider_observations_reject_forged_types(self):
        obs={'adapter_states':{'SITE_DISABLED':97},'css_probe':None,'event_checks':None}
        with self.assertRaisesRegex(m.Blocked,'catalog_provider_observations_invalid'):
            m.catalog_observation(self.row,dict(self.evidence,snapshot=dict(self.snapshot,provider_observations=obs)))
    def test_native_fallback_separates_inventory_from_health(self):
        obs={'adapter_registry':['vendor-a','vendor-b'],'css_runtime':{'manifest_present':False,'release':'none','epoch_match':None,'route_sample_count':0,'sample_states':{}},'event_provider_loaded':False}
        state,data,_=m.catalog_observation(self.row,dict(self.evidence,snapshot=dict(self.snapshot,native_observations=obs)))
        self.assertEqual(state,'COMPLETED');self.assertEqual(data['snapshot']['native_observations'],obs)
        self.assertFalse(data['authorization_conferred']);self.assertIsNone(data['snapshot']['alerts']['css'])
    def test_native_fallback_invalid_counts_rejected(self):
        obs={'adapter_registry':['vendor-a','vendor-a'],'css_runtime':None,'event_provider_loaded':False}
        with self.assertRaisesRegex(m.Blocked,'catalog_native_observations_invalid'):
            m.catalog_observation(self.row,dict(self.evidence,snapshot=dict(self.snapshot,native_observations=obs)))
        obs={'adapter_registry':[],'css_runtime':{'manifest_present':True,'release':'review','epoch_match':True,'route_sample_count':2,'sample_states':{'ready/pass':1}},'event_provider_loaded':False}
        with self.assertRaisesRegex(m.Blocked,'catalog_native_observations_invalid'):
            m.catalog_observation(self.row,dict(self.evidence,snapshot=dict(self.snapshot,native_observations=obs)))
if __name__=='__main__':main()
