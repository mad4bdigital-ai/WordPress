import shutil,subprocess,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
from runtime_source_inventory import observe,dynamic_import_observation,php_dependency_observation,php_tokenizer_prefix,dependency_graph,process_dependency_observation,selective_test_plan,advisory_test_schedule

class RuntimeInventoryTests(unittest.TestCase):
    def setUp(self):
        temp=tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        base=Path(temp.name)
        self.repo=base/'repo';self.repo.mkdir()
        self.runtime=base/'runtime';self.runtime.mkdir()
        for name,data in [('canonical.py','import local\n'),('different.py','x=1\n'),('local.py','x=2\n')]:
            (self.repo/name).write_text(data)
        self.git('init','-q');self.git('add','.')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture')
        self.head=self.git('rev-parse','HEAD').strip()
    def git(self,*args):
        return subprocess.check_output(['git','-C',str(self.repo),*args],text=True)
    def test_candidates_and_dependencies(self):
        for name,data in [('renamed.py','import local\n'),('different.py','x=3\n'),('local.py','x=2\n'),('test_only.py','import missing\n')]:
            (self.runtime/name).write_text(data)
        report=observe(self.runtime,self.repo,self.head)
        rows={r['file']:r for r in report['files']}
        self.assertEqual(rows['renamed.py']['byte_candidates'],['canonical.py'])
        self.assertEqual(rows['renamed.py']['local_static_imports'],['local.py'])
        self.assertEqual(rows['different.py']['state'],'same_name_different_bytes')
        self.assertEqual(rows['test_only.py']['state'],'no_named_or_byte_candidate')
        self.assertEqual(report['static_local_edges'],1)
        self.assertFalse(report['ownership_verified'])
        self.assertFalse(report['write_admitted'])
    def test_exact_commit_not_worktree(self):
        (self.runtime/'local.py').write_text('x=2\n')
        (self.repo/'local.py').write_text('x=3\n')
        self.assertEqual(observe(self.runtime,self.repo,self.head)['counts'],{'exact_bytes_candidate':1})
    def test_symlink_and_parse_failure(self):
        (self.runtime/'bad.py').write_text('def ???')
        (self.runtime/'link.py').symlink_to(self.repo/'local.py')
        rows={r['file']:r for r in observe(self.runtime,self.repo,self.head)['files']}
        self.assertEqual(rows['link.py']['state'],'symlink_unobserved')
        self.assertEqual(rows['bad.py']['dependency_state'],'parse_failed')
    def test_ref_not_exact_commit(self):
        with self.assertRaises(ValueError):
            observe(self.runtime,self.repo,'HEAD')

    def test_additional_source_candidate_not_primary_owner(self):
        (self.runtime/'extra.py').write_text('x=3\n')
        (self.repo/'extra.py').write_text('x=3\n')
        self.git('add','extra.py')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','second')
        second=self.git('rev-parse','HEAD').strip()
        report=observe(self.runtime,self.repo,self.head,[('secondary',self.repo,second)])
        row=report['files'][0]
        self.assertEqual(row['state'],'no_named_or_byte_candidate')
        self.assertEqual(row['repository_candidates'][0]['source'],'secondary')
        self.assertEqual(report['any_repository_byte_match_count'],1)
        self.assertFalse(row['ownership_verified'])
    def test_duplicate_source_label_rejected(self):
        with self.assertRaisesRegex(ValueError,'DUPLICATE'):
            observe(self.runtime,self.repo,self.head,[('primary',self.repo,self.head)])
    def test_dynamic_literal_and_expression(self):
        rows=dynamic_import_observation(b"importlib.import_module('local')\n__import__(variable)\nrunpy.run_path('local.py')\nrunpy.run_path('/tmp/local.py')",{'local':'local.py'})
        self.assertEqual([x['state'] for x in rows],['local_literal_candidate','unresolved_expression','local_literal_candidate','literal_outside_scope'])
    def test_duplicate_bytes_not_ownership(self):
        for name in ('one.py','two.py'):(self.runtime/name).write_text('x=2\n')
        report=observe(self.runtime,self.repo,self.head)
        self.assertEqual(report['local_duplicate_byte_groups'],[['one.py','two.py']])
        self.assertFalse(report['ownership_verified'])

    @unittest.skipUnless(shutil.which('php'),'PHP tokenizer unavailable')
    def test_php_directory_binding_and_unknown(self):
        data=b"""<?php
        // require __DIR__.'/comment.php';
        require __DIR__.'/local.php';
        require_once ABSPATH.'wp-load.php';
        include '/fixture/local.php';
        require __DIR__.'/missing.php';
        """
        rows=php_dependency_observation(data,{'local.php'})
        self.assertEqual([r['state'] for r in rows],['local_directory_candidate','unresolved_expression','literal_outside_directory_binding','local_target_unobserved'])
        self.assertEqual(rows[0]['local_file'],'local.php')
    def test_builtin_php_tokenizer_keeps_no_ini(self):
        php_tokenizer_prefix.cache_clear()
        self.addCleanup(php_tokenizer_prefix.cache_clear)
        with patch('runtime_source_inventory.subprocess.run',return_value=subprocess.CompletedProcess([],0,b'TOKENIZER_READY',b'')) as run:
            self.assertEqual(php_tokenizer_prefix('fixture-php'),('fixture-php','-n'))
            self.assertEqual(php_tokenizer_prefix('fixture-php'),('fixture-php','-n'))
            self.assertEqual(run.call_count,1)

    def test_shared_php_tokenizer_loads_only_required_module(self):
        php_tokenizer_prefix.cache_clear()
        self.addCleanup(php_tokenizer_prefix.cache_clear)
        with patch('runtime_source_inventory.subprocess.run',side_effect=[
            subprocess.CompletedProcess([],0,b'TOKENIZER_MISSING',b''),
            subprocess.CompletedProcess([],0,b'TOKENIZER_READY',b'')]) as run:
            expected=('fixture-php','-n','-d','extension=tokenizer')
            self.assertEqual(php_tokenizer_prefix('fixture-php'),expected)
            self.assertEqual(tuple(run.call_args.args[0][:-2]),expected)

    def test_missing_php_tokenizer_remains_unavailable(self):
        php_tokenizer_prefix.cache_clear()
        self.addCleanup(php_tokenizer_prefix.cache_clear)
        with patch('runtime_source_inventory.subprocess.run',return_value=subprocess.CompletedProcess([],0,b'TOKENIZER_MISSING',b'')) as run:
            with self.assertRaisesRegex(ValueError,'PHP_TOKENIZER_UNAVAILABLE'):
                php_tokenizer_prefix('fixture-php')
            self.assertEqual(run.call_count,2)

    def test_unexpected_php_probe_does_not_select_another_configuration(self):
        php_tokenizer_prefix.cache_clear()
        self.addCleanup(php_tokenizer_prefix.cache_clear)
        with patch('runtime_source_inventory.subprocess.run',return_value=subprocess.CompletedProcess([],0,b'other',b'')) as run:
            with self.assertRaisesRegex(ValueError,'PHP_TOKENIZER_PROBE_INVALID'):
                php_tokenizer_prefix('fixture-php')
            self.assertEqual(run.call_count,1)

    def test_transitive_graph_with_cycles_and_tests(self):
        rows=[
            {'file':'a.py','sha256':'a','role':'source','local_static_imports':['b.py']},
            {'file':'b.py','sha256':'b','role':'source','local_static_imports':['a.py','missing.py']},
            {'file':'test_a.py','sha256':'c','role':'test','local_static_imports':['a.py']},
            {'file':'test_b.py','sha256':'d','role':'test','local_static_imports':['test_a.py']},
        ]
        g=dependency_graph(rows)
        self.assertEqual(g['edge_count'],4)
        self.assertEqual(g['impact']['b.py']['dependencies'],['a.py'])
        self.assertEqual(g['impact']['b.py']['test_candidates'],['test_a.py','test_b.py'])
        self.assertFalse(g['selective_test_sufficiency_verified'])
    @unittest.skipUnless(shutil.which('php'),'PHP tokenizer unavailable')
    def test_php_observation_integrated(self):
        (self.runtime/'local.php').write_text('<?php echo 1;')
        (self.runtime/'test_local.php').write_text("<?php require __DIR__.'/local.php';")
        report=observe(self.runtime,self.repo,self.head)
        self.assertEqual(report['php_dependency_counts'],{'local_directory_candidate':1})
        self.assertEqual(report['dependency_graph']['impact']['local.php']['test_candidates'],['test_local.php'])

    def test_process_syntax_only(self):
        data=b"""subprocess.run(['php','local.php'])
subprocess.run([sys.executable,'local.py'])
subprocess.run(['wp','eval-file','local.php'])
subprocess.run(['php','local.php'],shell=True)
subprocess.run(['php','/elsewhere/local.php'])
subprocess.run(argv)
"""
        rows=process_dependency_observation(data,{'local.php','local.py'})
        self.assertEqual([r['state'] for r in rows],['local_argv_candidate','local_argv_candidate','interpreter_observed_target_unresolved','shell_expression_unresolved','interpreter_observed_target_unresolved','unresolved_process_expression'])
        self.assertNotIn('/elsewhere',str(rows))
    def test_process_graph_edge(self):
        (self.runtime/'local.php').write_text('<?php echo 1;')
        (self.runtime/'test_local.py').write_text("subprocess.run(['php','local.php'])")
        report=observe(self.runtime,self.repo,self.head)
        self.assertEqual(report['dependency_graph']['impact']['local.php']['test_candidates'],['test_local.py'])
    def test_plan_preserves_previous_consumers_and_deleted_tests(self):
        def report(rows):
            return {'files':rows,'dependency_graph':dependency_graph(rows)}
        source={'file':'a.py','sha256':'a','role':'source'}
        test={'file':'test_a.py','sha256':'b','role':'test','local_static_imports':['a.py']}
        old=report([source,test,dict(test,file='test_removed.py')])
        new=report([dict(source,sha256='c'),dict(test,sha256='d',local_static_imports=[])])
        plan=selective_test_plan(old,new)
        self.assertEqual(plan['test_candidates'],['test_a.py'])
        self.assertEqual(plan['removed_test_candidates'],['test_removed.py'])
        self.assertTrue(plan['full_regression_required'])
        self.assertFalse(plan['tests_executed'])
    def test_plan_detects_environment_change_without_file_change(self):
        rows=[{'file':'source.py','sha256':'a','role':'source'},
              {'file':'test_source.py','sha256':'b','role':'test','local_static_imports':['source.py']}]
        old={'files':rows,'dependency_graph':dependency_graph(rows,'a'*64)}
        new={'files':rows,'dependency_graph':dependency_graph(rows,'b'*64)}
        plan=selective_test_plan(old,new)
        self.assertEqual(plan['changed_files'],[])
        self.assertEqual(plan['test_candidates'],['test_source.py'])
        self.assertEqual(plan['test_input_change_counts'],{'OBSERVED_INPUTS_CHANGED':1})
        self.assertFalse(plan['result_reuse_authorized'])
        self.assertTrue(plan['full_regression_required'])

    def test_plan_detects_edge_change_without_file_change(self):
        rows=[{'file':'source.py','sha256':'a','role':'source'},
              {'file':'test_source.py','sha256':'b','role':'test','local_static_imports':['source.py']}]
        modified=[rows[0],dict(rows[1],local_static_imports=[])]
        plan=selective_test_plan({'files':rows,'dependency_graph':dependency_graph(rows)},
                                {'files':modified,'dependency_graph':dependency_graph(modified)})
        self.assertEqual(plan['changed_files'],[])
        self.assertEqual(plan['test_candidates'],['test_source.py'])
        self.assertEqual(plan['test_input_change_counts'],{'OBSERVED_INPUTS_CHANGED':1})

    def test_plan_matching_observation_does_not_authorize_reuse(self):
        rows=[{'file':'test_source.py','sha256':'a','role':'test'}]
        report={'files':rows,'dependency_graph':dependency_graph(rows)}
        plan=selective_test_plan(report,report)
        self.assertEqual(plan['test_candidates'],[])
        self.assertEqual(plan['test_input_change_counts'],{'MATCHING_OBSERVATION_ONLY':1})
        self.assertFalse(plan['test_input_changes'][0]['result_reuse_authorized'])
        self.assertTrue(plan['full_regression_required'])
        self.assertFalse(plan['selective_test_sufficiency_verified'])

    def test_plan_historical_missing_fingerprint_requires_review(self):
        rows=[{'file':'test_source.py','sha256':'a','role':'test'}]
        old={'files':rows,'dependency_graph':dependency_graph(rows)}
        old['dependency_graph'].pop('test_input_fingerprints')
        new={'files':rows,'dependency_graph':dependency_graph(rows)}
        plan=selective_test_plan(old,new)
        self.assertEqual(plan['test_candidates'],['test_source.py'])
        self.assertEqual(plan['test_input_change_counts'],{'OBSERVATION_UNAVAILABLE':1})

    def test_dynamic_schedule_uses_matching_timing_history(self):
        rows=[{'file':'source.py','sha256':'a','role':'source'},
              {'file':'test_a.py','sha256':'b','role':'test','local_static_imports':['source.py']},
              {'file':'test_b.py','sha256':'c','role':'test'}]
        current={'files':rows,'dependency_graph':dependency_graph(rows,'a'*64)}
        plan={'test_candidates':['test_a.py'],'changed_files':['source.py']}
        fp=current['dependency_graph']['test_input_fingerprints']
        history=[{'test':name,'duration_ms':ms,'complete':True,
                  'observed_input_sha256':fp[name]['observed_input_sha256']}
                 for name,ms in [('test_a.py',6),('test_a.py',8),('test_b.py',3)]]
        result=advisory_test_schedule(plan,current,history)
        self.assertEqual(result['budget_ms'],8)
        self.assertEqual(result['budget_source'],'longest_observed_estimate')
        self.assertEqual([b['tests'] for b in result['batches']],[['test_a.py'],['test_b.py']])
        self.assertTrue(result['full_regression_required'])
        self.assertFalse(result['result_reuse_authorized'])
        limited=advisory_test_schedule(plan,current,history,5)
        self.assertTrue(limited['batches'][0]['over_budget'])

    def test_dynamic_schedule_unknown_duration_requires_measurement(self):
        rows=[{'file':'test_large.py','sha256':'a','role':'test'},
              {'file':'test_unknown.py','role':'test'}]
        current={'files':rows,'dependency_graph':dependency_graph(rows)}
        result=advisory_test_schedule({'test_candidates':[],'changed_files':[]},current)
        self.assertIsNone(result['budget_ms'])
        self.assertEqual(result['budget_source'],'measurement_required')
        self.assertEqual(result['batches'][0]['tests'],['test_large.py'])
        self.assertTrue(result['batches'][0]['measurement_required'])
        self.assertEqual(result['blocked_tests'][0]['test'],'test_unknown.py')

    def test_dynamic_schedule_ignores_stale_or_incomplete_samples(self):
        rows=[{'file':'test_a.py','sha256':'a','role':'test'}]
        current={'files':rows,'dependency_graph':dependency_graph(rows,'b'*64)}
        fp=current['dependency_graph']['test_input_fingerprints']['test_a.py']['observed_input_sha256']
        plan={'test_candidates':[],'changed_files':[]}
        history=[{'test':'test_a.py','duration_ms':8,'complete':True,'observed_input_sha256':'a'*64},
                 {'test':'test_a.py','duration_ms':9,'complete':False,'observed_input_sha256':fp}]
        result=advisory_test_schedule(plan,current,history)
        self.assertEqual(result['ignored_timing_sample_count'],2)
        self.assertEqual(result['measurement_required_count'],1)

    def test_dynamic_schedule_rejects_invalid_timing(self):
        current={'files':[],'dependency_graph':dependency_graph([])}
        plan={'test_candidates':[],'changed_files':[]}
        for value in (False,0,-1):
            with self.assertRaisesRegex(ValueError,'INVALID_TEST_DURATION_SAMPLE'):
                advisory_test_schedule(plan,current,[{'test':'test_a.py','duration_ms':value}])
        with self.assertRaisesRegex(ValueError,'INVALID_TEST_SCHEDULE_BUDGET'):
            advisory_test_schedule(plan,current,[],0)

    def test_plan_unknown_change_requires_review(self):
        old={'files':[],'dependency_graph':dependency_graph([])}
        rows=[{'file':'unknown.py','role':'source','state':'file_unobserved'}]
        plan=selective_test_plan(old,{'files':rows,'dependency_graph':dependency_graph(rows)})
        self.assertEqual(plan['changes_without_test_candidate'],['unknown.py'])
        self.assertFalse(plan['selective_test_sufficiency_verified'])

    def test_file_relative_context_and_shadowing(self):
        data=b"""ROOT=Path(__file__).resolve().parent
TARGET=ROOT/'local.py'
importlib.util.spec_from_file_location('fixture',TARGET)
"""
        rows=dynamic_import_observation(data,{'local':'local.py'})
        self.assertEqual(rows[0]['state'],'local_context_candidate')
        self.assertEqual(rows[0]['local_file'],'local.py')
        for extra in (b"ROOT=other",b"def f(ROOT): pass",b"def f(): ROOT=other"):
            self.assertEqual(dynamic_import_observation(data+b'\n'+extra,{'local':'local.py'})[0]['state'],'unresolved_expression')
    def test_context_outside_scope_is_not_local(self):
        for expr in ("ROOT/'../local.py'","ROOT/'/tmp/local.py'","ROOT/'sub/local.py'"):
            data=("ROOT=Path(__file__).parent\nimportlib.util.spec_from_file_location('x',"+expr+")").encode()
            self.assertEqual(dynamic_import_observation(data,{'local':'local.py'})[0]['state'],'unresolved_expression')
    def test_context_process_and_prefix(self):
        data=b"""ROOT=pathlib.Path(__file__).parent
subprocess.run(['php',str(ROOT/'local.php')]+args)
subprocess.run(prefix+['php','local.php'])
subprocess.run(['php',str(ROOT/'local.php')],shell=True)
"""
        rows=process_dependency_observation(data,{'local.php'})
        self.assertEqual([r['state'] for r in rows],['local_context_argv_candidate','unresolved_process_expression','shell_expression_unresolved'])
    def test_context_graph_edge(self):
        (self.runtime/'local.py').write_text('x=1')
        (self.runtime/'test_local.py').write_text("ROOT=Path(__file__).parent\nimportlib.util.spec_from_file_location('x',ROOT/'local.py')")
        report=observe(self.runtime,self.repo,self.head)
        self.assertEqual(report['dependency_graph']['impact']['local.py']['test_candidates'],['test_local.py'])

    def test_absolute_context_never_claims_local_identity(self):
        data=b"ROOT=Path('/outside')\nimportlib.util.spec_from_file_location('x',ROOT/'local.py')"
        rows=dynamic_import_observation(data,{'local':'local.py'})
        self.assertEqual(rows[0]['state'],'absolute_context_unbound')
        self.assertNotIn('local_file',rows[0])
        self.assertNotIn('/outside',str(rows))

    def test_component_groups_and_cycles(self):
        rows=[
            {'file':'a.py','sha256':'a','role':'source','local_static_imports':['b.py']},
            {'file':'b.py','sha256':'b','role':'source','local_static_imports':['a.py']},
            {'file':'test_a.py','sha256':'c','role':'test','local_static_imports':['a.py']},
            {'file':'isolated.py','sha256':'d','role':'source'},
            {'file':'self.py','sha256':'e','role':'source','local_static_imports':['self.py']},
        ]
        g=dependency_graph(rows)['component_groups']
        self.assertEqual(g['component_count'],3)
        self.assertEqual(g['largest_group_size'],3)
        self.assertEqual(g['isolated_node_count'],1)
        self.assertEqual(g['cyclic_groups'],[['a.py','b.py'],['self.py']])
        self.assertEqual(g['source_without_test_candidate_count'],2)
        self.assertFalse(g['connected_groups'][0]['ownership_verified'])

    def test_input_fingerprint_changes_for_transitive_source_and_environment(self):
        rows=[
            {'file':'leaf.py','sha256':'a','role':'source'},
            {'file':'parent.py','sha256':'b','role':'source','local_static_imports':['leaf.py']},
            {'file':'test_parent.py','sha256':'c','role':'test','local_static_imports':['parent.py']},
            {'file':'unrelated.py','sha256':'d','role':'source'},
        ]
        def fingerprint(rows,env='a'*64):
            return dependency_graph(rows,env)['test_input_fingerprints']['test_parent.py']
        original=fingerprint(rows)
        self.assertEqual(original['input_count'],3)
        self.assertEqual(original,fingerprint(list(reversed(rows))))
        self.assertEqual(original,fingerprint([*rows[:3],dict(rows[3],sha256='e')]))
        self.assertNotEqual(original,fingerprint([dict(rows[0],sha256='f'),*rows[1:]]))
        self.assertNotEqual(original,fingerprint(rows,'b'*64))
        self.assertFalse(original['result_reuse_authorized'])
        self.assertFalse(original['environment_verified'])

    def test_fingerprint_rejects_invalid_environment_identity(self):
        with self.assertRaisesRegex(ValueError,'INVALID_TEST_ENVIRONMENT_DIGEST'):
            dependency_graph([], 'not-a-digest')

    def test_dependency_fingerprint_tracks_edge_and_observation_changes(self):
        rows=[{'file':'a.py','sha256':'a','role':'source'},
              {'file':'test_a.py','sha256':'b','role':'test','local_static_imports':['a.py']}]
        def fingerprint(rows):return dependency_graph(rows)['test_input_fingerprints']['test_a.py']
        original=fingerprint(rows)
        self.assertNotEqual(original,fingerprint([rows[0],dict(rows[1],local_static_imports=[])]))
        self.assertNotEqual(original,fingerprint([dict(rows[0],dynamic_import_observations=[{'state':'unresolved_expression'}]),rows[1]]))
        self.assertFalse(original['environment_digest_supplied'])

    def test_source_read_sibling_and_literal_loop(self):
        from runtime_source_inventory import source_read_observations
        data=b"""ROOT=Path(__file__).parent
def test_source():
    a=Path(__file__).with_name('a.py').read_text()
    for name in ('b.py','c.php'):
        b=(ROOT/name).read_bytes()
    z=Path('/outside/a.py').read_text()
"""
        rows=source_read_observations(data,{'a.py','b.py','c.php'})
        self.assertEqual([r['local_file'] for r in rows],['a.py','b.py','c.php'])
    def test_source_read_loop_rebinding_not_resolved(self):
        from runtime_source_inventory import source_read_observations
        data=b"""ROOT=Path(__file__).parent
for name in ('a.py',):
    name=other
    (ROOT/name).read_text()
"""
        self.assertEqual(source_read_observations(data,{'a.py'}),[])
    def test_source_reads_affect_graph_and_fingerprint(self):
        (self.runtime/'a.py').write_text('x=1')
        (self.runtime/'test_a.py').write_text("Path(__file__).with_name('a.py').read_text()")
        report=observe(self.runtime,self.repo,self.head)
        g=report['dependency_graph']
        self.assertEqual(g['impact']['a.py']['test_candidates'],['test_a.py'])
        self.assertEqual(g['test_input_fingerprints']['test_a.py']['input_count'],2)
        self.assertEqual(report['test_source_read_candidate_count'],1)
    def test_suffix_php_test_role(self):
        from runtime_source_inventory import source_role
        self.assertEqual(source_role('native_asset_version_test.php'),'test')
        self.assertEqual(source_role('native_asset_revision.php'),'source')
    def test_function_local_cycle_context(self):
        (self.runtime/'a.py').write_text('def f():\n import b')
        (self.runtime/'b.py').write_text('def g():\n import a')
        g=observe(self.runtime,self.repo,self.head)['dependency_graph']
        self.assertEqual(g['component_groups']['cyclic_groups'],[['a.py','b.py']])
        self.assertEqual([x['scope'] for x in g['cycle_import_context']],['function_local','function_local'])
