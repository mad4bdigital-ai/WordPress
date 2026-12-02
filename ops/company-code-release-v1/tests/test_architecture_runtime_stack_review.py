import pathlib,sys,unittest,copy
ROOT=pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
from architecture_runtime_review import normalize_runtime_stacks

class StackReviewTest(unittest.TestCase):
    def packet(self):
        obj={'class':'provider','object_ordinal':1,'object_properties':[{'property':'query','class':'query','object_ordinal':2}],'properties_truncated':False}
        base={'path':'wp-content/plugins/fixture/main.php','blob':'a'*40,'sha256':'b'*64,'declaration_line':1,'receiver':obj}
        return {'contract':'mad4b.native-runtime-stack-observation.v1','hook':'wp_ajax_nopriv_fixture','body_sha256':'c'*64,
          'observed_epoch':100,'truncated':False,'coverage_complete':False,'authorizing':False,'read_only_certified':False,
          'samples':[{'event':'query_execution','coverage_complete':False,'authorizing':False,'native_objects':{'query':{'class':'query','object_ordinal':2,'object_properties':[],'properties_truncated':False}},
          'frames':[{**base,'symbol':'provider::leaf','adjacent_callee':None},{**base,'symbol':'provider::render','adjacent_callee':0}]}]}
    def test_runtime_edges_types_and_privacy(self):
        p=self.packet();p['samples'][0]['frames'][0]['raw_arguments']='secret'
        roots,r=normalize_runtime_stacks([p],[p['hook']]);row=r['operations'][0]
        self.assertEqual(len(roots),2)
        self.assertEqual(row['adjacent_edges'][0]['callee']['symbol'],'provider::leaf')
        self.assertEqual(row['observed_receiver_classes'],2)
        self.assertEqual(row['property_types'][0]['value_class'],'query')
        self.assertNotIn('secret',str(r))
        self.assertFalse(r['authorizing'])
    def test_invalid_adjacency_and_identity(self):
        p=self.packet();p['samples'][0]['frames'][1]['adjacent_callee']=1
        with self.assertRaises(ValueError):normalize_runtime_stacks([p],[p['hook']])
        p=self.packet();p['samples'][0]['native_objects']['query']['class']='wrong'
        with self.assertRaises(ValueError):normalize_runtime_stacks([p],[p['hook']])
        p=self.packet();p['samples'][0]['frames'][0]['path']='wp-content/plugins/../secret.php'
        with self.assertRaises(ValueError):normalize_runtime_stacks([p],[p['hook']])

    def test_focused_review_requires_matching_source(self):
        import tempfile,subprocess
        from architecture_review import focused_review
        from plugin_portability_review import CATALOG
        with tempfile.TemporaryDirectory() as d:
            root=pathlib.Path(d)
            def git(*args):return subprocess.check_output(['git','-C',d,*args],text=True).strip()
            git('init','-q');git('config','user.name','Fixture');git('config','user.email','fixture@example.invalid')
            path='wp-content/plugins/fixture/main.php'
            f=root/path;f.parent.mkdir(parents=True);f.write_text('<?php class Provider { function render(){ $this->leaf(); } function leaf(){ wp_insert_post([]); } }')
            f=root/CATALOG;f.parent.mkdir(parents=True);f.write_text('{"components":[]}')
            git('add','.');git('commit','-qm','fixture');sha=git('rev-parse','HEAD')
            p=self.packet()
            for frame in p['samples'][0]['frames']:frame['blob']=git('rev-parse',sha+':'+path)
            r=focused_review(root,sha,[p['hook']],runtime_stacks=[p])
            self.assertEqual(r['runtime_stack_review']['operations'][0]['observed_callables'],2)
            self.assertEqual(r['ajax_effect_review']['callable_review'][0]['effects'][0]['effect'],'WRITE')
            self.assertFalse(r['transfer_authorized'])
            p['samples'][0]['frames'][0]['blob']='f'*40
            with self.assertRaises(ValueError):focused_review(root,sha,[p['hook']],runtime_stacks=[p])

class LegacyRuntimeCorrelationTest(unittest.TestCase):
    def fixture(self):
        old='wp-content/mu-plugins/old.php'; peer='wp-content/plugins/owner/native.php'; missing='wp-content/plugins/owner/other.php'; extra='wp-content/plugins/owner/legacy-mu-tree/local.php'
        report={'contract':'mad4b.architecture.legacy-file-retirement-review.v1','source_commit':'a'*40,'files':[{'source_file':'source_file:'+old,'blob':'b'*40,'native_peer_candidates':['source_file:'+peer,'source_file:'+missing],'identical_native_file_candidates':[],'responsibilities':[{'resource':'php_function:one','role':'implementation','native_peer_candidates':['source_file:'+peer]},{'resource':'style_handle:two','role':'registration','native_peer_candidates':['source_file:'+missing]}]}]}
        p={'contract':'mad4b.legacy-runtime-path-observation.v1','site':'https://fixture.invalid/','environment':'staging','observed_epoch':100,'observation_sha256':'c'*64,'coverage_complete':False,'included':[old,peer,extra],'functions':{'one':old},'classes':{}}
        return report,p,old,peer,missing,extra
    def test_partial_loaded_and_unknown_path(self):
        from architecture_runtime_review import correlate_legacy_runtime
        report,p,old,peer,missing,extra=self.fixture();r=correlate_legacy_runtime(report,[p]);rows={x['path']:x for x in r['sites'][0]['files']}
        self.assertEqual(rows[old]['state'],'PARTIAL_NATIVE_PEER_OBSERVED')
        self.assertEqual(rows[old]['reflected_symbols'],[{'symbol':'one','kind':'functions'}])
        self.assertEqual(rows[extra]['state'],'LIVE_PATH_OUTSIDE_SOURCE_REVIEW')
        self.assertFalse(rows[old]['source_bytes_verified']);self.assertFalse(r['removal_authorized'])
    def test_all_loaded_is_not_functional_parity(self):
        from architecture_runtime_review import correlate_legacy_runtime
        report,p,old,peer,missing,extra=self.fixture();p['included'].append(missing)
        r=correlate_legacy_runtime(report,[p]);row=next(x for x in r['sites'][0]['files'] if x['path']==old)
        self.assertEqual(row['state'],'ALL_LEXICAL_PEERS_OBSERVED_LOADED');self.assertFalse(row['removal_authorized']);self.assertFalse(row['functional_parity_verified'])
        p['included'].remove(peer);p['included'].remove(missing)
        row=next(x for x in correlate_legacy_runtime(report,[p])['sites'][0]['files'] if x['path']==old)
        self.assertEqual(row['state'],'NO_NATIVE_PEER_OBSERVED_LOADED')
    def test_identity_and_invalid_paths(self):
        from architecture_runtime_review import correlate_legacy_runtime
        report,p,old,peer,missing,extra=self.fixture()
        for bad in (dict(p,included=[old,'wp-content/plugins/../secret.php']),dict(p,functions={'one':missing}),dict(p,coverage_complete=True),dict(p,site='https://fixture.invalid/?secret=x')):
            with self.assertRaises(ValueError):correlate_legacy_runtime(report,[bad])
        with self.assertRaises(ValueError):correlate_legacy_runtime(report,[p,p])
        p2=dict(p,site='https://other.invalid/',environment='production');self.assertEqual(len(correlate_legacy_runtime(report,[p,p2])['sites']),2)

class UnknownSourceRecoveryTest(unittest.TestCase):
    def test_candidates_distinguish_declared_archive_and_basename(self):
        from architecture_runtime_review import review_unmatched_legacy_paths
        names=['exact','mapped','ambiguous','missing','similar','archive','unknown']
        old=lambda name:'wp-content/mu-plugins/'+name+'.php'
        new=lambda name:'wp-content/plugins/owner/'+name+'.php'
        report={'contract':'mad4b.architecture.legacy-runtime-correlation.v1','source_commit':'a'*40,'sites':[{'site':'https://fixture.invalid','environment':'staging','files':[{'path':old(n),'state':'LIVE_PATH_OUTSIDE_SOURCE_REVIEW'} for n in names]}]}
        tracked=[old('exact'),new('replacement'),new('alternative'),new('similar'),'packages/old/mu-plugins/archive.php','wp-content/plugins/owner/tests/unknown.php']
        def decl(n,m):return {'legacy_path':old(n),'replacement':new(m),'declaration':'fixture.json'}
        transitions=[decl('mapped','replacement'),decl('ambiguous','replacement'),decl('ambiguous','alternative'),decl('missing','absent')]
        r=review_unmatched_legacy_paths(report,'a'*40,tracked,transitions);rows={x['path']:x for x in r['files']}
        expected=['TRACKED_EXACT_PATH_REVIEW','DECLARED_REPLACEMENT_REVIEW','CONFLICTING_DECLARED_REPLACEMENTS','MISSING_DECLARED_REPLACEMENT','BASENAME_CANDIDATE_REVIEW','HISTORICAL_SNAPSHOT_REVIEW','SOURCE_NOT_LOCATED']
        self.assertEqual([rows[old(n)]['classification'] for n in names],expected)
        self.assertEqual(r['site_cases'],7);self.assertFalse(r['restoration_authorized']);self.assertFalse(r['removal_authorized'])
        self.assertFalse(any(x['owner_verified'] for x in r['files']))
        with self.assertRaises(ValueError):review_unmatched_legacy_paths(report,'b'*40,tracked,transitions)
        with self.assertRaises(ValueError):review_unmatched_legacy_paths(report,'a'*40,tracked,transitions+[decl('../escape','replacement')])

    def test_declared_transition_observation_is_not_equivalence(self):
        from architecture_runtime_review import review_declared_transition_observations
        old='wp-content/mu-plugins/old.php';new='wp-content/plugins/owner/new.php'
        site={'site':'https://fixture.invalid','environment':'staging'}
        recovery={'contract':'mad4b.architecture.unmatched-legacy-source-review.v1','source_commit':'a'*40,'files':[{'path':old,'declared_replacements':[{'path':new}],'sites':[site]}]}
        observation={'contract':'mad4b.legacy-runtime-path-observation.v1',**site,'coverage_complete':False,'observation_sha256':'b'*64,'included':[old,new]}
        def row():return review_declared_transition_observations(recovery,[observation])['cases'][0]
        self.assertEqual(row()['classification'],'LEGACY_AND_REPLACEMENT_COOBSERVED');self.assertFalse(row()['functional_parity_verified']);self.assertFalse(row()['removal_authorized'])
        observation['included'].remove(new);self.assertEqual(row()['classification'],'REPLACEMENT_NOT_OBSERVED')
        observation['included'].remove(old);self.assertEqual(row()['classification'],'OBSERVATION_MISSING_OR_MISMATCH')
        observation['included'].append(old);recovery['files'][0]['declared_replacements'].append({'path':'wp-content/plugins/owner/alternative.php'})
        self.assertEqual(row()['classification'],'DECLARATION_CONFLICT_REVIEW')
        with self.assertRaises(ValueError):review_declared_transition_observations(recovery,[observation,observation])

    def test_transition_package_evidence_does_not_certify_installed_bytes(self):
        from architecture_runtime_review import review_transition_package_evidence
        old='wp-content/mu-plugins/old.php';new='wp-content/plugins/owner/new.php'
        site={'site':'https://fixture.invalid','environment':'staging'}
        review={'contract':'mad4b.architecture.declared-transition-observation-review.v1','source_commit':'a'*40,'cases':[{**site,'legacy_path':old,'declared_targets':[new],'classification':'REPLACEMENT_NOT_OBSERVED','observation_sha256':'b'*64}]}
        inv={**site,'observation_sha256':'c'*64,'plugins':[{'name':'owner','version':'1.0','status':'active'}]}
        package={'slug':'owner','version':'1.1','archive_sha256':'d'*64,'archive_digest_verified':True,'php_members':[new]}
        def row():return review_transition_package_evidence(review,[inv],[package])['rows'][0]
        self.assertEqual(row()['classification'],'OWNER_VERSION_DIFFERENCE_REVIEW')
        inv['plugins'][0]['version']='1.1';self.assertEqual(row()['classification'],'MATCHING_VERSION_LOAD_PATH_REVIEW');self.assertFalse(row()['installed_bytes_verified'])
        inv['plugins'][0]['status']='inactive';self.assertEqual(row()['classification'],'OWNER_ACTIVATION_REVIEW')
        inv['plugins']=[];self.assertEqual(row()['classification'],'OWNER_NOT_LISTED_IN_INVENTORY')
        package['php_members']=[];self.assertEqual(row()['classification'],'REPLACEMENT_NOT_IN_VERIFIED_ARCHIVE')
        review['cases'][0]['classification']='LEGACY_AND_REPLACEMENT_COOBSERVED';self.assertEqual(row()['classification'],'COOBSERVED_OWNER_REVIEW');self.assertFalse(row()['removal_authorized'])
        package['archive_digest_verified']=False
        with self.assertRaises(ValueError):row()
