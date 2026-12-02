import importlib.util
import pathlib
import unittest
spec=importlib.util.spec_from_file_location('ownership',pathlib.Path(__file__).resolve().parents[1]/'architecture_ownership.py')
m=importlib.util.module_from_spec(spec); spec.loader.exec_module(m)
class OwnershipTest(unittest.TestCase):
    def test_explicit_claims_not_inferred_from_names(self):
        graph={'source_commit':'a'*40,'edges':[{'source':'placement:central','target':'file:a','relation':'CONTAINS'},{'source':'file:a','target':'option:company','relation':'WRITES'},{'source':'file:a','target':'option:unknown','relation':'WRITES'}]}
        claims={'source_commit':'a'*40,'claims':[{'resource':'option:company','owner_placement':'placement:company'}]}
        result=m.resolve(graph,claims)
        self.assertEqual([f['classification'] for f in result['findings']],['DATA_WRITER_REVIEW_REQUIRED','UNRESOLVED_OWNERSHIP'])
        self.assertFalse(result['transfer_authorized'])
        claims['claims'].append({'resource':'option:company','owner_placement':'placement:central'})
        self.assertEqual(m.resolve(graph,claims)['findings'][0]['classification'],'DUPLICATE_OWNER')
        claims['source_commit']='b'*40
        with self.assertRaises(ValueError): m.resolve(graph,claims)

    def test_code_data_and_consumer_are_independent(self):
        graph={'source_commit':'a'*40,'edges':[{'source':'placement:central','target':'file:a','relation':'CONTAINS'},{'source':'placement:company','target':'file:b','relation':'CONTAINS'},{'source':'file:a','target':'resource:x','relation':'REGISTERS'},{'source':'file:b','target':'resource:x','relation':'WRITES'},{'source':'file:b','target':'resource:x','relation':'READS'}]}
        claims={'source_commit':'a'*40,'claims':[{'resource':'resource:x','dimension':'code','owner_placement':'placement:central'},{'resource':'resource:x','dimension':'data','owner_placement':'placement:company'}]}
        findings=m.resolve(graph,claims)['findings']
        self.assertEqual([f['dimension'] for f in findings],['code','data'])
        self.assertEqual([f['classification'] for f in findings],['DECLARED_PLACEMENT_MATCH']*2)
        self.assertEqual(findings[0]['consumer_placements'],['placement:company'])

    def test_registry_discovers_consumers_and_excludes_test_providers(self):
        graph={'source_commit':'a'*40,'edges':[
            {'source':'placement:provider','target':'file:p','relation':'CONTAINS'},
            {'source':'placement:consumer','target':'file:c','relation':'CONTAINS'},
            {'source':'placement:test','target':'file:t','relation':'CONTAINS'},
            {'source':'release_component:one','target':'file:p','relation':'DECLARES_RELEASE_MEMBERSHIP'},
            {'source':'file:p','target':'hook:x','relation':'REGISTERS'},
            {'source':'file:c','target':'hook:x','relation':'CONSUMES'},
            {'source':'file:t','target':'hook:x','relation':'REGISTERS','evidence':{'source_role':'TEST_CANDIDATE'}},
            {'source':'file:c','target':'option:read_only','relation':'READS'}]}
        result=m.resolve(graph,{'source_commit':'a'*40,'claims':[]})
        entries={r['capability_identity']:r for r in result['registry']['entries']}
        self.assertEqual(entries['hook:x']['runtime_provider_candidates'],['placement:provider'])
        self.assertEqual(entries['hook:x']['consumer_scope_candidates'],['placement:consumer'])
        self.assertEqual(entries['hook:x']['package_membership_candidates'],['release_component:one'])
        self.assertEqual(len(entries['hook:x']['evidence_provenance']),3)
        self.assertEqual(entries['option:read_only']['consumer_scope_candidates'],['placement:consumer'])
        self.assertEqual(entries['hook:x']['declared_owners'],{})
        self.assertFalse(entries['hook:x']['transfer_authorized'])

    def test_reconciliation_plan_preserves_evidence_and_impact(self):
        commit='a'*40
        nodes=['placement:central','placement:company','source_file:provider.php','source_file:consumer.php','source_file:downstream.php','php_function:legacy','option:local']
        graph={'source_commit':commit,'nodes':[{'id':n} for n in nodes],'coverage_gaps':[],
               'compatibility_bridge_candidates':[{'symbol':'php_function:legacy','classification':'FORWARDING_WRAPPER_CANDIDATE','runtime_verified':False}],
               'edges':[
                   {'source':'placement:central','target':'source_file:provider.php','relation':'CONTAINS'},
                   {'source':'placement:company','target':'source_file:consumer.php','relation':'CONTAINS'},
                   {'source':'source_file:provider.php','target':'php_function:legacy','relation':'DEFINES_SYMBOL'},
                   {'source':'source_file:provider.php','target':'option:local','relation':'WRITES'},
                   {'source':'source_file:consumer.php','target':'php_function:legacy','relation':'REFERENCES_SYMBOL'},
                   {'source':'source_file:downstream.php','target':'source_file:consumer.php','relation':'LOADS_CANDIDATE'}]}
        ownership=m.resolve(graph,{'source_commit':commit,'claims':[{'resource':'php_function:legacy','dimension':'code','owner_placement':'placement:company'}]})
        result=m.plan_reconciliation(graph,ownership)
        plans={p['resource']:p for p in result['plans']}
        plan=plans['php_function:legacy']
        self.assertEqual(plan['destination_candidate'],'placement:company')
        self.assertIn('source_file:downstream.php',plan['candidate_impacted_nodes'])
        self.assertIn('option:local',plan['public_contracts_to_preserve'])
        self.assertIn('COMPATIBILITY_BEHAVIOR_UNVERIFIED',plan['blockers'])
        self.assertIsNone(plans['option:local']['destination_candidate'])
        self.assertFalse(plan['transfer_authorized'])
        self.assertEqual(result,m.plan_reconciliation(graph,ownership))
        with self.assertRaises(ValueError): m.plan_reconciliation({**graph,'source_commit':'b'*40},ownership)

    def test_group_by_implementation_without_inventing_owner(self):
        graph={'source_commit':'a'*40,'edges':[
            {'source':'placement:a','target':'file:a','relation':'CONTAINS','evidence':{'blob':'same'}},
            {'source':'placement:b','target':'file:b','relation':'CONTAINS','evidence':{'blob':'same'}},
            {'source':'release_component:b','target':'file:b','relation':'DECLARES_RELEASE_MEMBERSHIP','evidence':{'capabilities':['pricing']}},
            {'source':'placement:b','target':'plugin_scope:tenant-portable','relation':'DECLARES_PLUGIN_SCOPE','evidence':{'scope':'tenant-portable'}},
            *[{'source':f,'target':r,'relation':'DEFINES_SYMBOL'} for f in ('file:a','file:b') for r in ('php_class:x','php_method:x::run')],
            {'source':'file:a','target':'option:x','relation':'WRITES'}]}
        owner=m.resolve(graph,{'source_commit':'a'*40,'claims':[]})
        grouped=m.group_ownership_candidates(graph,owner)
        self.assertEqual(grouped['resource_count'],2)
        self.assertEqual(len(grouped['groups']),1)
        g=grouped['groups'][0]
        self.assertEqual(g['classification'],'IDENTICAL_SOURCE_REVIEW')
        self.assertEqual(g['declared_owner_candidates'],[])
        self.assertEqual(g['file_evidence'][1]['release_membership'][0]['capabilities'],['pricing'])
        self.assertFalse(g['transfer_authorized'])

    def test_profile_detects_single_misplaced_provider(self):
        resource='php_function:resolve_offer'
        evidence={'profile_path':'company/mad4b-portability.json','sha256':'a'*64,'features':['offers'],'ownership_claims':[{'resource':resource,'capability':'offers','contract':'owner.v1'}]}
        graph={'source_commit':'a'*40,'edges':[
            {'source':'placement:company','target':'plugin_scope:tenant-portable','relation':'DECLARES_PLUGIN_SCOPE','evidence':evidence},
            {'source':'placement:central','target':'file:only','relation':'CONTAINS'},
            {'source':'file:only','target':resource,'relation':'DEFINES_SYMBOL'}]}
        result=m.resolve(graph,{'source_commit':'a'*40,'claims':[]})
        row=result['findings'][0]
        self.assertEqual(row['classification'],'MISPLACED_COMPONENT_CANDIDATE')
        self.assertTrue(row['single_placement'])
        self.assertEqual(row['declared_owners'],['placement:company'])
        self.assertFalse(result['transfer_authorized'])
        self.assertEqual(m.group_ownership_candidates(graph,result)['groups'],[])
        evidence['ownership_claims'][0]['capability']='unregistered'
        result=m.resolve(graph,{'source_commit':'a'*40,'claims':[]})
        self.assertEqual(result['findings'][0]['classification'],'UNRESOLVED_OWNERSHIP')
        self.assertEqual(len(result['registry']['profile_claim_discovery']['gaps']),1)

    def test_semantic_affinity_requires_corroboration_and_preserves_ambiguity(self):
        a='source_file:a.php'; b='source_file:b.php'; c='source_file:c.php'
        owner='placement:provider'; foreign='placement:other'
        def edge(src,dst,kind,**evidence):
            return {'source':src,'target':dst,'relation':kind,'evidence':evidence}
        def call(path,caller,target,**extra):
            return {'path':path,'caller':caller,'literal':target,'call_kind':'METHOD' if '::' in target else 'FUNCTION','line':1,**extra}
        graph={'source_commit':'a'*40,'edges':[
            edge(owner,a,'CONTAINS'),edge(foreign,b,'CONTAINS'),edge('placement:third',c,'CONTAINS'),
            edge(a,'php_class:anchor','DEFINES_SYMBOL'),edge(a,'php_method:anchor::run','DEFINES_SYMBOL'),
            edge(b,'php_function:bridge','DEFINES_SYMBOL'),edge(b,'php_function:consumer','DEFINES_SYMBOL'),
            edge(b,'php_function:ambiguous','DEFINES_SYMBOL'),edge(c,'php_function:ambiguous','DEFINES_SYMBOL'),
            edge(b,'php_function:local','DEFINES_SYMBOL'),edge(b,'php_function:unsupported','DEFINES_SYMBOL')],
            'callable_sites':[call('a.php','anchor::run','bridge'),call('b.php','bridge','anchor::run'),call('b.php','consumer','anchor::run'),call('a.php','anchor::run','ambiguous'),call('b.php','unsupported','anchor::run',dispatch='PARENT')]}
        own=m.resolve(graph,{'source_commit':'a'*40,'claims':[{'resource':'php_class:anchor','owner_placement':owner},{'resource':'php_function:local','owner_placement':foreign}]})
        report=m.review_semantic_ownership(graph,own); rows={r['resource']:r for r in report['candidates']}
        self.assertEqual(rows['php_function:bridge']['classification'],'CROSS_PLACEMENT_SEMANTIC_REVIEW')
        self.assertEqual(rows['php_function:bridge']['owner_candidate'],owner)
        self.assertEqual(rows['php_function:consumer']['classification'],'ONE_WAY_AFFINITY_ONLY')
        self.assertIsNone(rows['php_function:consumer']['owner_candidate'])
        self.assertEqual(rows['php_method:anchor::run']['classification'],'LOCAL_SEMANTIC_AFFINITY')
        self.assertNotIn('php_function:ambiguous',rows)
        self.assertNotIn('php_function:unsupported',rows)
        self.assertEqual(report['mixed_file_candidates'][0]['source_file'],b)
        self.assertFalse(report['transfer_authorized'])
        self.assertEqual(report,m.review_semantic_ownership(graph,own))
        self.assertEqual(next(r for r in own['findings'] if r['resource']=='php_function:bridge')['classification'],'UNRESOLVED_OWNERSHIP')

    def test_semantic_conflict_does_not_select_destination(self):
        graph={'source_commit':'a'*40,'edges':[], 'callable_sites':[]}
        for name in ('a','b','c'):
            graph['edges'] += [{'source':'placement:'+name,'target':'source_file:'+name+'.php','relation':'CONTAINS'}, {'source':'source_file:'+name+'.php','target':'php_function:'+name,'relation':'DEFINES_SYMBOL'}]
        for caller,target in [('a','c'),('c','a'),('b','c'),('c','b')]:
            graph['callable_sites'].append({'path':caller+'.php','caller':caller,'literal':target,'call_kind':'FUNCTION','line':1})
        own=m.resolve(graph,{'source_commit':'a'*40,'claims':[{'resource':'php_function:'+n,'owner_placement':'placement:'+n} for n in ('a','b')]})
        row=m.review_semantic_ownership(graph,own)['candidates'][0]
        self.assertEqual(row['classification'],'CONFLICTING_AFFINITY_REVIEW')
        self.assertIsNone(row['owner_candidate'])

    def test_resource_roles_do_not_turn_consumers_into_owners(self):
        g={'source_commit':'a'*40,'edges':[]}
        for name in ('schema','writer','reader','test'):
            file='source_file:'+name+'.php'
            g['edges'] += [{'source':'placement:'+name,'target':file,'relation':'CONTAINS'}, {'source':file,'target':'php_function:'+name,'relation':'DEFINES_SYMBOL'}]
        for name,relation in [('schema','REGISTERS'),('writer','WRITES'),('reader','READS'),('test','WRITES')]:
            g['edges'].append({'source':'source_file:'+name+'.php','target':'option:shared','relation':relation,'evidence':{'caller':name,'api_binding':'LEXICAL_GLOBAL_CANDIDATE','source_role':'TEST_CANDIDATE' if name=='test' else 'RUNTIME_CANDIDATE','line':1}})
        g['edges'].append({'source':'source_file:reader.php','target':'option:shared','relation':'WRITES','evidence':{'caller':'reader','api_binding':'UNRESOLVED'}})
        own=m.resolve(g,{'source_commit':'a'*40,'claims':[]})
        result=m.review_resource_ownership(g,own); row=result['resources'][0]
        self.assertEqual(row['classification'],'CROSS_PLACEMENT_WRITE_REVIEW')
        self.assertEqual(row['registration_placements'],['placement:schema'])
        self.assertEqual(row['writer_placements'],['placement:writer'])
        self.assertEqual(row['consumer_placements'],['placement:reader'])
        self.assertEqual(row['declared_data_owners'],[])
        self.assertEqual(result['callable_count'],3)
        self.assertEqual(result['observation_counts']['UNRESOLVED_API_OR_PLACEMENT'],1)
        self.assertFalse(result['transfer_authorized'])
        self.assertEqual(result,m.review_resource_ownership(g,own))

class LegacyFileRetirementTest(unittest.TestCase):
    def fixture(self):
        old='source_file:wp-content/mu-plugins/old.php'
        native='source_file:wp-content/plugins/owner/modules/new.php'
        consumer='source_file:wp-content/plugins/consumer/main.php'
        test='source_file:wp-content/plugins/owner/tests/test.php'
        empty='source_file:wp-content/plugins/owner/legacy-mu-tree/bootstrap.php'
        def edge(a,b,rel,**ev): return {'source':a,'target':b,'relation':rel,'evidence':ev}
        graph={'source_commit':'a'*40,'coverage_gaps':[], 'edges':[
            edge('placement:mu',old,'CONTAINS',blob='a'),edge('placement:owner',native,'CONTAINS',blob='a'),
            edge('placement:consumer',consumer,'CONTAINS',blob='b'),edge('placement:owner',test,'CONTAINS',blob='c'),
            edge('placement:owner',empty,'CONTAINS',blob='d'),
            edge('release_component:legacy',old,'DECLARES_RELEASE_MEMBERSHIP'),
            edge(old,'php_function:shared','DEFINES_SYMBOL'),edge(native,'php_function:shared','DEFINES_SYMBOL'),
            edge(old,'php_function:unique','DEFINES_SYMBOL'),edge(test,'php_function:unique','DEFINES_SYMBOL',source_role='TEST_CANDIDATE'),
            edge(old,'style_handle:legacy','REGISTERS'),edge(native,'style_handle:legacy','REGISTERS'),
            edge(old,'option:local','WRITES'),edge(native,'option:local','READS'),
            edge(consumer,'php_function:shared','REFERENCES_SYMBOL'),edge(consumer,old,'LOADS_CANDIDATE'),
            edge(old,'hook:init','SUBSCRIBES'),edge(native,'hook:init','SUBSCRIBES'),
        ]}
        return graph,old,native,consumer,empty
    def test_whole_file_responsibilities_and_ambiguous_consumers(self):
        graph,old,native,consumer,empty=self.fixture()
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        report=m.review_legacy_file_retirement(graph,own)
        rows={r['source_file']:r for r in report['files']}
        self.assertEqual(set(rows),{old,empty})
        row=rows[old]
        self.assertEqual(row['identical_native_file_candidates'],[native])
        self.assertEqual(row['classification'],'UNMATCHED_RESPONSIBILITY_REVIEW')
        self.assertEqual(row['unmatched_responsibilities'],[{'resource':'php_function:unique','role':'implementation'},{'resource':'option:local','role':'data_write'}])
        self.assertIn(consumer,row['resource_consumer_candidates'])
        self.assertEqual(row['direct_dependency_candidates'],[{'source':consumer,'relation':'LOADS_CANDIDATE'}])
        self.assertEqual(row['release_memberships'],['release_component:legacy'])
        self.assertEqual(row['asset_handle_candidates'],['style_handle:legacy'])
        self.assertIn('DATA_WRITE_BEHAVIOR_REVIEW',row['blockers'])
        self.assertEqual(rows[empty]['classification'],'FILE_EFFECT_REVIEW')
        self.assertFalse(any(r['removal_authorized'] for r in rows.values()))
        self.assertEqual(report,m.review_legacy_file_retirement(graph,own))
    def test_complete_lexical_peer_coverage_is_not_parity(self):
        graph,old,native,consumer,empty=self.fixture()
        graph['edges']=[e for e in graph['edges'] if e['target'] not in ('php_function:unique','option:local')]
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        row=next(r for r in m.review_legacy_file_retirement(graph,own)['files'] if r['source_file']==old)
        self.assertEqual(row['classification'],'NATIVE_PEER_PARITY_REVIEW')
        self.assertFalse(row['runtime_verified'])
        self.assertFalse(row['removal_authorized'])
        self.assertIn('FUNCTIONAL_PARITY_UNVERIFIED',row['blockers'])
    def test_test_only_peer_and_wrong_source_revision(self):
        graph,old,native,consumer,empty=self.fixture()
        graph['edges'].append({'source':'source_file:wp-content/mu-plugins/tests/fixture.php','target':'php_function:unique','relation':'DEFINES_SYMBOL'})
        graph['coverage_gaps']=[{'path':'missing.php'}]
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        report=m.review_legacy_file_retirement(graph,own)
        row=next(r for r in report['files'] if r['source_file']==old)
        self.assertIn('SOURCE_EXTRACTION_GAPS',row['blockers'])
        self.assertIn({'resource':'php_function:unique','role':'implementation'},row['unmatched_responsibilities'])
        with self.assertRaises(ValueError):m.review_legacy_file_retirement(graph,{**own,'source_commit':'b'*40})

    def test_shared_hook_does_not_match_different_callbacks(self):
        graph,old,native,consumer,empty=self.fixture()
        for edge in graph['edges']:
            if edge['target']==native and edge['relation']=='CONTAINS':edge['evidence']['blob']='distinct'
        graph['edges']=[e for e in graph['edges'] if e['target'] not in ('php_function:unique','option:local','style_handle:legacy')]
        graph['callable_sites']=[{'path':p.removeprefix('source_file:'),'call_kind':'SUBSCRIPTION','hook':'init','hook_kind':'add_action','literal':cb} for p,cb in [(old,'old_boot'),(native,'new_boot')]]
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        def hook_row():
            row=next(r for r in m.review_legacy_file_retirement(graph,own)['files'] if r['source_file']==old)
            return next(x for x in row['responsibilities'] if x['resource']=='hook:init')
        row=hook_row();self.assertEqual(row['native_peer_candidates'],[]);self.assertEqual(row['shared_surface_only_count'],1)
        graph['callable_sites'][1]['literal']='old_boot'
        row=hook_row();self.assertEqual(row['peer_match_basis'],{native:'NAMED_CALLBACK_IDENTITY'})
        graph['callable_sites'].append({**graph['callable_sites'][0],'literal':None})
        self.assertEqual(hook_row()['native_peer_candidates'],[])

    def test_shared_emission_and_writer_not_proof_of_replacement(self):
        graph,old,native,consumer,empty=self.fixture()
        for edge in graph['edges']:
            if edge['target']==native and edge['relation']=='CONTAINS':edge['evidence']['blob']='different'
        for file in (old,native):
            graph['edges'].append({'source':file,'target':'filter:wpml_current_language','relation':'EMITS'})
            graph['edges'].append({'source':file,'target':'option:shared','relation':'WRITES'})
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        row=next(r for r in m.review_legacy_file_retirement(graph,own)['files'] if r['source_file']==old)
        for resource in ('filter:wpml_current_language','option:shared'):
            res=next(x for x in row['responsibilities'] if x['resource']==resource)
            self.assertEqual(res['native_peer_candidates'],[]);self.assertEqual(res['shared_surface_only_count'],1)
        self.assertFalse(row['removal_authorized'])

    def test_callable_token_matching_distinguishes_renames_and_changes(self):
        graph,old,native,consumer,empty=self.fixture()
        for edge in graph['edges']:
            if edge['target']==native and edge['relation']=='CONTAINS':edge['evidence']['blob']='distinct'
            if edge['target']=='php_function:shared':
                edge.setdefault('evidence',{}).update(callable_token_sha256='a'*64 if edge['source']==old else 'b'*64,callable_rename_token_sha256='c'*64 if edge['source']==old else 'd'*64)
        graph['edges'].append({'source':native,'target':'php_function:renamed','relation':'DEFINES_SYMBOL','evidence':{'callable_token_sha256':'e'*64,'callable_rename_token_sha256':'c'*64}})
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        def shared():
            row=next(r for r in m.review_legacy_file_retirement(graph,own)['files'] if r['source_file']==old)
            return next(x for x in row['responsibilities'] if x['resource']=='php_function:shared')
        self.assertEqual(shared()['native_peer_candidates'],[])
        self.assertEqual(shared()['renamed_callable_candidates'][0]['symbol'],'php_function:renamed')
        self.assertTrue(shared()['renamed_callable_candidates'][0]['requires_reference_and_context_review'])
        for edge in graph['edges']:
            if edge['source']==native and edge['target']=='php_function:shared':edge['evidence']['callable_token_sha256']='a'*64
        self.assertEqual(shared()['peer_match_basis'],{native:'EXACT_CALLABLE_TOKENS'})

    def test_type_matching_detects_property_or_parent_drift(self):
        graph,old,native,consumer,empty=self.fixture()
        for e in graph['edges']:
            if e['target']==native and e['relation']=='CONTAINS':e['evidence']['blob']='different'
        for file,digest in ((old,'a'),(native,'b')):
            graph['edges'].append({'source':file,'target':'php_class:owner','relation':'DEFINES_SYMBOL','evidence':{'type_token_sha256':digest*64,'type_rename_token_sha256':digest*64}})
        graph['edges'].append({'source':native,'target':'php_class:renamed','relation':'DEFINES_SYMBOL','evidence':{'type_token_sha256':'c'*64,'type_rename_token_sha256':'a'*64}})
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        def row():
            f=next(x for x in m.review_legacy_file_retirement(graph,own)['files'] if x['source_file']==old)
            return next(x for x in f['responsibilities'] if x['resource']=='php_class:owner')
        self.assertEqual(row()['native_peer_candidates'],[])
        self.assertEqual(row()['renamed_type_candidates'][0]['symbol'],'php_class:renamed')
        for e in graph['edges']:
            if e['source']==native and e['target']=='php_class:owner':e['evidence']['type_token_sha256']='a'*64
        self.assertEqual(row()['peer_match_basis'],{native:'EXACT_TYPE_TOKENS'})

    def test_rename_dependency_context_is_evidence_not_authority(self):
        graph,old,native,consumer,empty=self.fixture()
        for e in graph['edges']:
            if e['target']==native and e['relation']=='CONTAINS':e['evidence']['blob']='different'
            if e['source']==old and e['target']=='php_function:shared':e.setdefault('evidence',{})['callable_rename_token_sha256']='a'*64
        graph['edges'].append({'source':native,'target':'php_function:renamed','relation':'DEFINES_SYMBOL','evidence':{'callable_rename_token_sha256':'a'*64}})
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        def context():
            row=next(r for r in m.review_legacy_file_retirement(graph,own)['files'] if r['source_file']==old)
            item=next(x for x in row['responsibilities'] if x['resource']=='php_function:shared')
            return item['renamed_callable_candidates'][0]['dependency_context']
        self.assertEqual(context()['classification'],'LOW_INFORMATION_MATCH')
        def site(path,caller,target,kind='FUNCTION',**extra):
            return {'path':path.removeprefix('source_file:'),'caller':caller,'literal':target,'call_kind':kind,**extra}
        graph['callable_sites']=[site(old,'shared','get_option'),site(native,'renamed','get_option'),site(consumer,'use_old','shared')]
        ctx=context();self.assertEqual(ctx['classification'],'MATCHED_LEXICAL_CONTEXT_REVIEW')
        self.assertEqual(ctx['targets_outside_inventory'],['php_function:get_option'])
        self.assertIn(consumer,ctx['legacy_consumer_files']);self.assertFalse(ctx['removal_authorized'])
        graph['callable_sites'].append(site(old,'shared',None,'UNRESOLVED',reason='DYNAMIC_CALL'))
        self.assertEqual(context()['classification'],'DEPENDENCY_CONTEXT_UNRESOLVED')
        graph['callable_sites'].pop();graph['callable_sites'][1]['literal']='get_post_meta'
        self.assertEqual(context()['classification'],'DEPENDENCY_CONTEXT_DIFFERENT')
        graph['callable_sites'][1]['literal']='get_option'
        graph['callable_sites'] += [site(old,None,'shared','SUBSCRIPTION',hook='init',hook_kind='add_action'),site(native,None,'renamed','SUBSCRIPTION',hook='wp',hook_kind='add_action')]
        self.assertEqual(context()['classification'],'DEPENDENCY_CONTEXT_DIFFERENT')

    def test_rename_candidate_multiplicity_and_permission_context(self):
        graph,old,native,consumer,empty=self.fixture()
        for e in graph['edges']:
            if e['source']==old and e['target']=='php_function:shared':e.setdefault('evidence',{})['callable_rename_token_sha256']='a'*64
        for name in ('first','second'):
            graph['edges'].append({'source':native,'target':'php_function:'+name,'relation':'DEFINES_SYMBOL','evidence':{'callable_rename_token_sha256':'a'*64}})
        own=m.resolve(graph,{'source_commit':graph['source_commit'],'claims':[]})
        def candidates():
            row=next(r for r in m.review_legacy_file_retirement(graph,own)['files'] if r['source_file']==old)
            return next(x for x in row['responsibilities'] if x['resource']=='php_function:shared')['renamed_callable_candidates']
        self.assertEqual({c['candidate_count'] for c in candidates()},{2})
        self.assertEqual({c['review_priority'] for c in candidates()},{'AMBIGUOUS_RENAME_CANDIDATES'})
        graph['callable_sites']=[{'path':old.removeprefix('source_file:'),'caller':None,'literal':'handler','permission_callback':'shared','call_kind':'REST_REGISTRATION'}]
        self.assertEqual({c['review_priority'] for c in candidates()},{'SEPARATE_POLICY_CONTRACT'})
        self.assertTrue(all(c['dependency_context']['separate_permission_contract_review'] and not c['dependency_context']['removal_authorized'] for c in candidates()))
