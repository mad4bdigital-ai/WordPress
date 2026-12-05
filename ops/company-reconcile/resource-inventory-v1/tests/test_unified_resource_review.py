import unittest
from unified_resource_review import combine,review_target,SOURCE

class UnifiedReview(unittest.TestCase):
    def setUp(self):
        self.source={'company':'tours-central','environment':'staging','site_uuid':'source','origin':'https://tours.dev.mad4b.com'}
        self.target={'company':'fixture','environment':'staging','site_uuid':'target','origin':'https://fixture.invalid'}
        self.registry={SOURCE:self.source,'fixture:staging':self.target}
        self.base={'source_site_uuid':'source','target_site_uuid':'target','target_origin':self.target['origin'],'target_environment':'staging',
                   'read_only':True,'authorizing':False,'mutation_performed':False}
        self.resource={**self.base,'contract':'mad4b.company.resource.reconcile.observation.v1','reconcile_closure_accepted':False}
        self.schema={**self.base,'contract':'mad4b.database.structural-census-comparison.v1','complete_schema_verified':False}
    def test_combined_partial_never_closure(self):
        row=review_target(self.target,self.source,self.resource,self.schema)
        doc=combine('a'*40,self.registry,{'fixture:staging':row})
        self.assertEqual(doc['resource_compared_count'],1)
        self.assertEqual(doc['schema_compared_count'],1)
        self.assertFalse(doc['complete_reconciliation_verified'])
        self.assertFalse(row['tenant_business_rows_compared'])
    def test_missing_is_not_parity(self):
        doc=combine('a'*40,self.registry,{})
        self.assertEqual(doc['registered_environment_count'],2)
        self.assertEqual(doc['environments']['fixture:staging']['schema_state'],'NOT_OBSERVED')
    def test_wrong_identity(self):
        with self.assertRaises(ValueError):review_target(self.target,self.source,dict(self.resource,target_site_uuid='other'))
        with self.assertRaises(ValueError):review_target(self.target,self.source,census=dict(self.schema,target_environment='production'))
    def test_metadata_only(self):
        m={'contract':'mad4b.database.inventory-observation.v1','target':self.target,'read_only':True,'authorizing':False,'mutation_performed':False}
        row=review_target(self.target,self.source,metadata=m)
        self.assertEqual(row['schema_state'],'TARGET_METADATA_ONLY')
        self.assertIsNone(row['schema_review'])
    def test_stale_preflight_rejected(self):
        with self.assertRaises(ValueError):combine('a'*40,self.registry,{}, {'contract':'mad4b.release-source-reconciliation-preflight.v1','source':{'immutable_git_sha':'b'*40}})
    def test_authorizing_observation_rejected(self):
        with self.assertRaises(ValueError):review_target(self.target,self.source,dict(self.resource,authorizing=True))
    def test_fleet_coverage_includes_unobserved(self):
        coverage={k:{'target':v,'resource_reader_state':'UNOBSERVED'} for k,v in self.registry.items()}
        doc=combine('a'*40,self.registry,{},coverage=coverage)
        self.assertEqual(doc['environments']['fixture:staging']['reader_coverage']['resource_reader_state'],'UNOBSERVED')
        with self.assertRaises(ValueError):combine('a'*40,self.registry,{},coverage={})
    def test_original_catalog_preserves_target_only(self):
        from unified_resource_review import attach_schema_catalog
        from compare import digest
        c=dict(self.schema,tables=[{'table':'local_table','state':'PRESERVE_TARGET_ONLY','source_sha256':None,'target_sha256':'a'*64}])
        row=review_target(self.target,self.source,census=c)
        attach_schema_catalog(row,{},'a'*40)
        self.assertEqual(row['database_resource_catalog']['schema_state_breakdown']['PRESERVE_TARGET_ONLY'],{'PRESERVE_TARGET_ONLY':1})
        self.assertFalse(row['database_resource_catalog']['tables'][0]['migration_eligible'])
        with self.assertRaises(ValueError):attach_schema_catalog(row,{'references':{'source_commit':'b'*40}},'a'*40)

    def test_archive_recompose_exact_digest(self):
        from unified_resource_review import enrich_archive
        from compare import digest
        c=dict(self.schema,tables=[{'table':'local_table','state':'PRESERVE_TARGET_ONLY','source_sha256':None,'target_sha256':'a'*64}])
        row=review_target(self.target,self.source,census=c)
        doc=combine('a'*40,self.registry,{'fixture:staging':row})
        result=enrich_archive(doc,'fixture:staging',{})
        self.assertTrue(result['historical_observation_reused'])
        self.assertFalse(result['archived_evidence_recomposition']['fresh_live_observation'])
        self.assertNotIn('database_resource_catalog',doc['environments']['fixture:staging'])
        body=dict(result);sha=body.pop('review_sha256');self.assertEqual(sha,digest(body))
        with self.assertRaises(ValueError):enrich_archive(dict(doc,resource_compared_count=999),'fixture:staging',{})
    def test_archive_reject_mixed_source(self):
        from unified_resource_review import enrich_archive
        c=dict(self.schema,tables=[])
        doc=combine('a'*40,self.registry,{'fixture:staging':review_target(self.target,self.source,census=c)})
        with self.assertRaises(ValueError):enrich_archive(doc,'fixture:staging',{'references':{'source_commit':'b'*40}})
        with self.assertRaises(ValueError):enrich_archive(doc,'fixture:staging',{}, {}, {})

    def test_evidence_summary_keeps_unknown_environment(self):
        from unified_resource_review import evidence_summary
        from compare import digest
        doc=combine('a'*40,self.registry,{})
        out=evidence_summary(doc)
        target=next(x for x in out['environments'] if x['environment_key']=='fixture:staging')
        self.assertEqual(target['resource_state'],'NOT_OBSERVED')
        self.assertIsNone(target['schema_summary'])
        self.assertFalse(out['fresh_live_observation'])
        body=dict(out);h=body.pop('summary_sha256');self.assertEqual(h,digest(body))
        with self.assertRaises(ValueError):evidence_summary(dict(doc,source_commit='b'*40))
    def test_summary_retains_observed_family_without_claimed_mapping(self):
        from unified_resource_review import evidence_summary
        r=dict(self.resource,checks=[{'state':'PARTIAL_INVENTORY_ONLY'}],observations={
            'definition_reconciliation_review':{'families':{'unclassified:glossary':{
                'state':'OBSERVED','candidates':[],'identity_kind':'candidate_label_only',
                'source_only_definition_count':0,'target_only_definition_count':0,'ambiguous_identity_count':1}}}})
        doc=combine('a'*40,self.registry,{'fixture:staging':review_target(self.target,self.source,resources=r)})
        out=evidence_summary(doc)
        family=next(x for x in out['environments'] if x['environment_key']=='fixture:staging')['definition_families'][0]
        self.assertEqual(family['observed_family'],'unclassified:glossary')
        self.assertFalse(family['catalog_family_binding_verified'])
    def test_native_option_reference_summary_is_bounded_and_non_authorizing(self):
        from unified_resource_review import evidence_summary
        import copy
        refs={'contract':'mad4b.native-option-reference-review.v1','read_only':True,'authorizing':False,
              'mutation_performed':False,'rows':[{'state':'TARGET_REFERENCE_CANDIDATE_REVIEW',
              'mutation_eligible':False,'effective_domain_verified':False,'target_candidate_local_id':'77'}],
              'counts':{'TARGET_REFERENCE_CANDIDATE_REVIEW':1}}
        projection={'contract':'mad4b.native-inventory-dependency-projection.v1','read_only':True,
                    'authorizing':False,'mutation_performed':False,'automatic_projection_complete':False,
                    'effective_option_domains_verified':False,'option_reference_review':refs}
        def summary(value):
            r=dict(self.resource,checks=[],observations={'native_dependency_projection':value})
            doc=combine('a'*40,self.registry,{'fixture:staging':review_target(self.target,self.source,resources=r)})
            return next(x for x in evidence_summary(doc)['environments'] if x['environment_key']=='fixture:staging')['native_option_reference_summary']
        out=summary(projection)
        self.assertEqual(out['reference_count'],1)
        self.assertEqual(out['state_counts'],refs['counts'])
        self.assertNotIn('rows',out)
        self.assertFalse(out['effective_option_domains_verified'])
        for key,value in [('counts',{}),('authorizing',True),('rows',[dict(refs['rows'][0],mutation_eligible=True)])]:
            bad=copy.deepcopy(projection);bad['option_reference_review'][key]=value
            with self.subTest(key=key),self.assertRaises(ValueError):summary(bad)
    def test_summary_catalog_counts_bound_to_census(self):
        from unified_resource_review import evidence_summary,attach_schema_catalog
        from compare import digest
        c=dict(self.schema,tables=[{'table':'local_table','state':'PRESERVE_TARGET_ONLY','source_sha256':None,'target_sha256':'a'*64}])
        row=review_target(self.target,self.source,census=c)
        attach_schema_catalog(row,{},'a'*40)
        doc=combine('a'*40,self.registry,{'fixture:staging':row})
        out=evidence_summary(doc)
        self.assertEqual(next(x for x in out['environments'] if x['environment_key']=='fixture:staging')['schema_summary']['table_count'],1)
        row['database_resource_catalog']['state_counts']={}
        bad=combine('a'*40,self.registry,{'fixture:staging':row})
        with self.assertRaises(ValueError):evidence_summary(bad)

    def structural_summary(self,tables):
        from unified_resource_review import evidence_summary,attach_schema_catalog
        c=dict(self.schema,tables=tables)
        row=review_target(self.target,self.source,census=c)
        attach_schema_catalog(row,{},'a'*40)
        doc=combine('a'*40,self.registry,{'fixture:staging':row})
        return next(x for x in evidence_summary(doc)['environments'] if x['environment_key']=='fixture:staging')['schema_summary']['structural_diagnostics']
    def test_structural_summary_preserves_observation_families(self):
        from database_schema_census import compare
        import copy
        table={'table':{'ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id','COLUMN_TYPE':'int'}],
               'indexes':[],'constraints':[],'keys':[]}
        a={**self.source,'tables':{'items':table}}
        b={**self.target,'tables':copy.deepcopy(a['tables'])}
        b['tables']['items']['columns'][0]['COLUMN_TYPE']='bigint'
        b['tables']['local']=copy.deepcopy(table)
        result=self.structural_summary(compare(a,b)['tables'])
        self.assertEqual(result['columns'],{'OBSERVED_COLUMN_DIFFERENCES':1,'TABLE_PAIR_NOT_OBSERVED':1})
        self.assertEqual(result['indexes'],{'OBSERVED_MATCH':1,'TABLE_PAIR_NOT_OBSERVED':1})
        self.assertEqual(result['constraints'],result['indexes'])
        self.assertEqual(result['keys'],result['indexes'])
        self.assertFalse(result['complete_schema_verified'])
    def test_structural_summary_legacy_rows_are_not_verified(self):
        result=self.structural_summary([{'table':'items','state':'OBSERVED_METADATA_MATCH',
            'source_sha256':'a'*64,'target_sha256':'a'*64}])
        for family in ('columns','indexes','constraints','keys'):
            self.assertEqual(result[family],{'NOT_OBSERVED':1})
    def test_structural_summary_invalid_states_and_claims(self):
        row={'table':'items','state':'OBSERVED_METADATA_MATCH','source_sha256':'a'*64,'target_sha256':'a'*64,
             'column_review':{'state':'OBSERVED_COLUMN_MATCH','complete_schema_verified':True},
             'index_review':{'state':'MADE_UP','complete_schema_verified':False},
             'constraint_review':None,
             'key_review':{'state':'IDENTITY_UNRESOLVED','complete_schema_verified':False}}
        result=self.structural_summary([row])
        for family in ('columns','indexes','constraints'):
            self.assertEqual(result[family],{'INVALID_OBSERVATION':1})
        self.assertEqual(result['keys'],{'IDENTITY_UNRESOLVED':1})
    def test_structural_summary_empty_table_set(self):
        result=self.structural_summary([])
        for family in ('columns','indexes','constraints','keys'):
            self.assertEqual(result[family],{})
        self.assertFalse(result['complete_schema_verified'])
    def field_summary(self,observation):
        from unified_resource_review import evidence_summary
        checks=[{'check':'tenant_field_mapping','state':'PARTIAL_INVENTORY_ONLY'},
                {'check':'post_taxonomy_schema','state':'PARTIAL_INVENTORY_ONLY'}]
        r=dict(self.resource,checks=checks,observations=observation)
        doc=combine('a'*40,self.registry,{'fixture:staging':review_target(self.target,self.source,resources=r)})
        return next(x for x in evidence_summary(doc)['environments'] if x['environment_key']=='fixture:staging')['field_inventory_summary']
    def test_field_summary_scoped_counts(self):
        raw={'scope':'matched_native_definition_field_maps','authorizing':False,'automatic_dispatch':False,
             'items':[{'family':'post_type','identity':'tour','side':'source','reason':'field_inventory_unobserved',
                       'policy_checks':['tenant_field_mapping','post_taxonomy_schema'],'mutation_eligible':False}]}
        result=self.field_summary({'field_inventory_reinspection':raw})
        self.assertEqual(result['checks']['tenant_field_mapping']['reason_counts'],{'field_inventory_unobserved':1})
        self.assertEqual(result['checks']['post_taxonomy_schema']['side_counts'],{'source':1})
        self.assertNotIn('items',result['checks']['tenant_field_mapping'])
        self.assertFalse(result['field_mapping_verified'])
    def test_field_summary_unknown_and_invalid(self):
        result=self.field_summary({})
        self.assertEqual(result['checks']['tenant_field_mapping']['state'],'NOT_OBSERVED')
        result=self.field_summary({'field_inventory_reinspection':{'scope':'invalid'}})
        self.assertEqual(result['checks']['tenant_field_mapping']['state'],'INVALID_OBSERVATION')
    def test_field_summary_empty_is_not_verified(self):
        raw={'scope':'matched_native_definition_field_maps','authorizing':False,'automatic_dispatch':False,'items':[]}
        result=self.field_summary({'field_inventory_reinspection':raw})
        self.assertEqual(result['checks']['tenant_field_mapping']['state'],'NO_SCOPED_GAPS_REPORTED')
        self.assertFalse(result['field_mapping_verified'])
    def test_dependency_summary_reuses_census_projection(self):
        from unified_resource_review import evidence_summary,attach_schema_catalog
        from database_schema_census import compare
        import copy
        table={'table':{'ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id','COLUMN_TYPE':'int'}],
               'indexes':[],'constraints':[],'keys':[]}
        a={**self.source,'tables':{'items':table,'rates':copy.deepcopy(table)}}
        a['tables']['rates']['keys']=[{'CONSTRAINT_NAME':'ref','COLUMN_NAME':'id',
          'reference_scope':'same_site_prefix','reference_table':'items','REFERENCED_COLUMN_NAME':'id'}]
        b={**self.target,'tables':copy.deepcopy(a['tables'])}
        b['tables']['items']['columns'][0]['COLUMN_TYPE']='bigint'
        c=compare(a,b)
        row=review_target(self.target,self.source,census=c)
        attach_schema_catalog(row,{},'a'*40)
        doc=combine('a'*40,self.registry,{'fixture:staging':row})
        result=next(x for x in evidence_summary(doc)['environments'] if x['environment_key']=='fixture:staging')['schema_summary']['dependency_diagnostics']
        self.assertEqual(result['source']['seed_count'],1)
        self.assertEqual(result['target']['direct_dependent_count'],1)
        self.assertEqual(result['target']['indirect_dependent_count'],0)
        self.assertFalse(result['dependency_closure_verified'])
    def test_dependency_summary_missing_and_invalid(self):
        from unified_resource_review import dependency_diagnostic_summary
        c={'tables':[]}
        self.assertEqual(dependency_diagnostic_summary(c)['source']['state'],'NOT_OBSERVED')
        c['dependency_impact']={'source':None}
        self.assertEqual(dependency_diagnostic_summary(c)['source']['state'],'INVALID_OBSERVATION')
    def test_storage_summary_preserves_target_only_conflicts(self):
        from unified_resource_review import evidence_summary,attach_schema_catalog
        from compare import digest
        c=dict(self.schema,tables=[
            {'table':'local','state':'PRESERVE_TARGET_ONLY','source_sha256':None,'target_sha256':'b'*64},
            {'table':'shared','state':'OBSERVED_METADATA_MATCH','source_sha256':'a'*64,'target_sha256':'a'*64},
            {'table':'clean','state':'OBSERVED_METADATA_MATCH','source_sha256':'c'*64,'target_sha256':'c'*64}])
        j={'contract':'mad4b.database.jet-storage-review.v1','census_sha256':digest(c),
           'authorizing':False,'mutation_performed':False,'tables':[
             {'table':'local','custom_meta_census_disagreement':['target'],'state':'PRESERVE_TARGET_ONLY'},
             {'table':'shared','state':'AMBIGUOUS_LOCAL_STORAGE_REVIEW','custom_meta_census_disagreement':['source']}]}
        row=review_target(self.target,self.source,census=c)
        attach_schema_catalog(row,{'jet':j},'a'*40)
        doc=combine('a'*40,self.registry,{'fixture:staging':row})
        result=next(x for x in evidence_summary(doc)['environments'] if x['environment_key']=='fixture:staging')['schema_summary']['conflict_diagnostics']
        self.assertEqual(result['tables_with_reported_conflicts'],2)
        self.assertEqual(result['preserve_target_only_with_conflicts'],1)
        self.assertEqual(result['reason_counts'],{'LOCAL_STORAGE_OBSERVATION_DISAGREEMENT':2,'DECLARATION_OR_STORAGE_AMBIGUITY':1})
        self.assertEqual(result['tables_without_reported_conflicts'],1)
        self.assertFalse(result['ownership_verified'])
    def test_storage_summary_missing_distinct_from_empty(self):
        from unified_resource_review import catalog_conflict_summary
        result=catalog_conflict_summary([{}, {'review_reasons':[]}])
        self.assertEqual(result['tables_without_reported_conflicts'],1)
        self.assertEqual(result['tables_not_observed'],1)
        self.assertFalse(result['conflict_coverage_verified'])
    def test_storage_summary_invalid_reasons_not_counted(self):
        from unified_resource_review import catalog_conflict_summary
        result=catalog_conflict_summary([
            {'review_reasons':None},{'review_reasons':['BAD REASON']},
            {'review_reasons':['DUPLICATE','DUPLICATE']},
            {'review_reasons':['NEW_PROVIDER_REVIEW']}])
        self.assertEqual(result['tables_with_invalid_observations'],3)
        self.assertEqual(result['reason_counts'],{'NEW_PROVIDER_REVIEW':1})
        self.assertEqual(result['tables_with_reported_conflicts'],1)
    def test_storage_summary_empty_catalog(self):
        from unified_resource_review import catalog_conflict_summary
        result=catalog_conflict_summary([])
        self.assertEqual(result['tables_with_reported_conflicts'],0)
        self.assertEqual(result['reason_counts'],{})
        self.assertFalse(result['authorizing'])
    def test_shared_post_storage_review_reaches_unified_summary(self):
        from unified_resource_review import evidence_summary,attach_schema_catalog
        from database_jet_storage import review
        from database_schema_census import compare
        table={'table':{'ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id','COLUMN_TYPE':'int'}],
               'indexes':[],'constraints':[],'keys':[]}
        for target_only in (False,True):
            with self.subTest(target_only=target_only):
                c=compare(dict(self.source,tables={} if target_only else {'items':table}),
                          dict(self.target,tables={'items':table}))
                def storage(identity,slugs):
                    return dict(identity,definitions=[],reviewed_source_rules_match=True,plugin_active=True,
                        runtime_observation={'state':'REGISTERED_OBJECTS_OBSERVED','custom_meta_storage':[
                            {'observation_kind':'registered_metadata_callback_object','table':'items',
                             'object_type':'post','object_slug':slug,'physical_table_observed':True}
                            for slug in slugs]})
                j=review(c,storage(self.source,[]),storage(self.target,['hotel','tour']))
                row=review_target(self.target,self.source,census=c)
                attach_schema_catalog(row,{'jet':j},'a'*40)
                doc=combine('a'*40,self.registry,{'fixture:staging':row})
                result=next(x for x in evidence_summary(doc)['environments'] if x['environment_key']=='fixture:staging')['schema_summary']['conflict_diagnostics']
                self.assertEqual(result['reason_counts']['SHARED_POST_STORAGE_CONTEXT_REVIEW'],1)
                self.assertEqual(result['preserve_target_only_with_conflicts'],int(target_only))
                self.assertFalse(result['ownership_verified'])
                self.assertFalse(row['database_resource_catalog']['tables'][0]['migration_eligible'])
                if target_only:
                    self.assertEqual(row['database_resource_catalog']['tables'][0]['state'],'PRESERVE_TARGET_ONLY')
    def test_completed_review_host_event_output(self):
        from unified_resource_review import output_review
        doc=combine('a'*40,self.registry,{})
        event=output_review(doc,self.registry,host_observation=True)
        self.assertEqual(event['state'],'NEW_OBSERVATION_PREPARED')
        self.assertEqual(event['observation']['summary']['original_review_sha256'],doc['review_sha256'])
        self.assertFalse(event['published'])
        with self.assertRaises(ValueError):output_review(doc,host_observation=True)
        with self.assertRaises(ValueError):output_review(doc,self.registry,host_observation=True,summary=True)

    def test_database_metadata_projects_without_schema_or_execution_claim(self):
        from unified_resource_review import output_review
        m={'contract':'mad4b.database.inventory-observation.v1','target':self.target,
           'read_only':True,'authorizing':False,'mutation_performed':False,
           'operation':'database.schema.inventory.read','state':'WORDPRESS_DATABASE_METADATA_OBSERVED',
           'reader':'cross_ssh_wpcli','table_count':12,'endpoint_sha256':'a'*64,
           'snapshot_sha256':'b'*64,'readiness_sha256':'c'*64,'provider_observation_sha256':'d'*64,
           'native_sql_endpoint_verified':False,'backup_execution_ready':False,'execution_authorized':False}
        def project(value):
            row=review_target(self.target,self.source,metadata=value)
            doc=combine('a'*40,self.registry,{'fixture:staging':row})
            return output_review(doc,self.registry,host_observation=True)
        result=project(m)
        target=next(x for x in result['observation']['summary']['environments'] if x['environment_key']=='fixture:staging')
        self.assertEqual(target['database_metadata_summary']['table_count'],12)
        self.assertFalse(target['database_metadata_summary']['execution_authorized'])
        self.assertIsNone(target['schema_summary'])
        self.assertFalse(result['published'])
        for change in ({'execution_authorized':True},{'reader':'unregistered'},{'table_count':True},
                       {'snapshot_sha256':'invalid'},{'operation':'database.write'}):
            with self.subTest(change=change),self.assertRaisesRegex(ValueError,'DATABASE_METADATA_EVIDENCE_INVALID'):
                project(dict(m,**change))

class CoverageProjection(unittest.TestCase):
    def test_exact_coverage_visible_without_execution(self):
        from unified_resource_review import evidence_summary
        source={'company':'tours-central','environment':'staging','site_uuid':'source','origin':'https://tours.dev.mad4b.com'}
        target={'company':'fixture','environment':'production','site_uuid':'target','origin':'https://fixture.invalid'}
        registry={SOURCE:source,'fixture:production':target}
        coverage={k:{'target':v,'resource_reader_state':'CENTRAL_SOURCE' if k==SOURCE else 'ORIGINAL_PINNED_RESOURCE_READ',
            'local_database_binding_observed':k==SOURCE,'host_authority_required_globally':False,
            'operation_specific_admission_required':True,'authorizing':False} for k,v in registry.items()}
        row=evidence_summary(combine('a'*40,registry,{},coverage=coverage))['environments'][0]
        self.assertEqual(row['reader_coverage_summary']['state'],'ORIGINAL_PINNED_RESOURCE_READ')
        self.assertFalse(row['reader_coverage_summary']['authorizing'])
        self.assertEqual(row['resource_state'],'NOT_OBSERVED')
        coverage['fixture:production']['authorizing']=True
        with self.assertRaises(ValueError):evidence_summary(combine('a'*40,registry,{},coverage=coverage))
