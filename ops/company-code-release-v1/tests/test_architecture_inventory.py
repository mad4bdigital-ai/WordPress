import importlib.util
import pathlib
import subprocess
import tempfile
import unittest

import sys
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))

spec=importlib.util.spec_from_file_location('inventory',pathlib.Path(__file__).resolve().parents[1]/'architecture_inventory.py')
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class InventoryTest(unittest.TestCase):

    def test_legacy_asset_inventory_uses_exact_git_blobs_not_names(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args):return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q');git('config','user.name','Test');git('config','user.email','test@example.invalid')
            files={'mu-plugins/a.js':'same','mu-plugins/b.css':'old','mu-plugins/c.js':'unique',
                   'plugins/example/assets/renamed.js':'same','plugins/example/assets/b.css':'new',
                   'plugins/example/tests/c.js':'unique',
                   'plugins/example/loader.php':'<?php // references a.js and renamed.js'}
            for rel,value in files.items():
                path=root/'wp-content'/rel;path.parent.mkdir(parents=True,exist_ok=True);path.write_text(value)
            catalog=root/'ops/company-code-release-v1/catalog/mad4b-release-components.json'
            catalog.parent.mkdir(parents=True)
            catalog.write_text('{"components":[{"id":"native","files":["wp-content/plugins/example/assets/renamed.js"]}]}')
            git('add','.');git('commit','-qm','fixture');sha=git('rev-parse','HEAD')
            (root/'wp-content/mu-plugins/a.js').write_text('dirty')
            (root/'wp-content/plugins/example/loader.php').write_text('changed working tree')
            result=module.legacy_asset_inventory(root,sha)
            rows={pathlib.Path(r['path']).name:r for r in result['rows']}
            self.assertEqual(rows['a.js']['classification'],'IDENTICAL_PLUGIN_ASSET_CANDIDATE')
            self.assertEqual(rows['a.js']['identical_peers'],['wp-content/plugins/example/assets/renamed.js'])
            self.assertEqual(rows['b.css']['classification'],'DIVERGENT_NAME_CANDIDATE')
            self.assertEqual(rows['c.js']['classification'],'NO_PLUGIN_PEER_FOUND')
            self.assertEqual(rows['a.js']['reference_discovery'],'LEXICAL_BASENAME_CANDIDATES')
            self.assertEqual(rows['a.js']['references_by_basename']['a.js']['runtime_source_candidate'],['wp-content/plugins/example/loader.php'])
            self.assertEqual(rows['a.js']['release_catalog_membership']['wp-content/plugins/example/assets/renamed.js'],['native'])
            self.assertEqual(rows['a.js']['release_catalog_membership']['wp-content/mu-plugins/a.js'],[])
            self.assertEqual(rows['a.js']['release_catalog_state'],'OBSERVED')
            self.assertEqual(rows['c.js']['reference_discovery'],'NOT_SCANNED_NO_PEER')
            self.assertFalse(result['removal_authorized'])
            self.assertTrue(all(not r['removal_authorized'] for r in rows.values()))
            with self.assertRaises(ValueError):module.legacy_asset_inventory(root,'HEAD')


    def test_exact_commit_and_blob_reuse(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args): return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q'); git('config','user.name','Test'); git('config','user.email','test@example.invalid')
            for name in ('one','two'):
                path=root/'wp-content/plugins'/name/'main.php'; path.parent.mkdir(parents=True); path.write_text('<?php add_action("init", "boot");')
            git('add','.'); git('commit','-qm','fixture'); sha=git('rev-parse','HEAD')
            result=module.inventory(root,sha)
            self.assertEqual(len(result['files']),2); self.assertEqual(result['unique_blobs'],1)
            self.assertEqual(result['files'][0]['observations'][0]['literal'],'init')
            self.assertFalse(result['ownership_certified']); self.assertEqual(result['gaps'],[])
            with self.assertRaises(ValueError): module.inventory(root,'HEAD')
            events=[]; cache=root/'cache'
            first=module.inventory(root,sha,cache_dir=cache,progress=events.append)
            second=module.inventory(root,sha,cache_dir=cache,progress=events.append)
            self.assertEqual(first['persistent_cache_hits'],0)
            self.assertEqual(second['persistent_cache_hits'],1)
            self.assertEqual(first['files'],second['files'])
            self.assertEqual(events[-1]['processed'],2)
            self.assertEqual(events[-1]['total'],2)

    def test_persistent_worker_parity_and_recovery(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args): return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q'); git('config','user.name','Test'); git('config','user.email','test@example.invalid')
            for i,body in enumerate([b"<?php function first(){} get_option('one');",b"<?php function second(){} update_option('two',1);",b""]):
                path=root/'wp-content/plugins/example'/f'{i}.php'
                path.parent.mkdir(parents=True,exist_ok=True); path.write_bytes(body)
            git('add','.'); git('commit','-qm','fixture')
            sha=git('rev-parse','HEAD')
            tokenizer=pathlib.Path(module.__file__).with_name('architecture_source_tokens.php')
            import json
            def single(body):
                return json.loads(subprocess.check_output(['php',str(tokenizer)],input=body))['evidence']
            direct=module.inventory(root,sha,extract=single)
            batch=module.inventory(root,sha)
            self.assertEqual(batch['files'],direct['files'])
            self.assertEqual(batch['gaps'],[])
            self.assertEqual(batch['worker_stats']['git_worker_starts'],1)
            self.assertEqual(batch['worker_stats']['php_worker_starts'],1)
            self.assertEqual(batch['worker_stats']['git_batch_reads'],3)
            self.assertEqual(batch['worker_stats']['php_worker_requests'],3)
            worker=module.InventoryWorkers(root,tokenizer)
            try:
                oid=batch['files'][0]['blob']
                body=worker.blob(oid); self.assertEqual(worker.extract(body),single(body))
                worker.git_worker.process.kill(); worker.git_worker.process.wait()
                worker.php_worker.process.kill(); worker.php_worker.process.wait()
                self.assertEqual(worker.blob(oid),body)
                self.assertEqual(worker.extract(body),single(body))
                self.assertEqual(worker.stats['fallback_reads'],1)
                self.assertEqual(worker.stats['fallback_extractions'],1)
                self.assertEqual(worker.blob(oid),body)
                self.assertEqual(worker.extract(body),single(body))
                self.assertEqual(worker.stats['git_worker_starts'],2)
                self.assertEqual(worker.stats['php_worker_starts'],2)
            finally: worker.close()

    def test_callable_delta_real_git_and_non_callable_context(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args): return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q'); git('config','user.name','Test'); git('config','user.email','test@example.invalid')
            path='wp-content/plugins/example/main.php'
            f=root/path; f.parent.mkdir(parents=True)
            f.write_text('<?php class A { public function stable(){return "x";} public function change(){return 1;} function removed(){} }')
            git('add','.'); git('commit','-qm','base'); base=git('rev-parse','HEAD')
            f.write_text('<?php class A { const X=2; public function stable() { /* comment */ return "x"; } private function change(){return 2;} function added(){} }')
            git('add','.'); git('commit','-qm','head'); head=git('rev-parse','HEAD')
            before=module.inventory(root,base,paths=[path])
            after=module.inventory(root,head,paths=[path])
            report=module.callable_delta(before,after)
            self.assertEqual({r['symbol']:r['state'] for r in report['items'][0]['callables']},
                             {'a::change':'TOKEN_CHANGED','a::removed':'REMOVED','a::added':'ADDED'})
            self.assertTrue(report['items'][0]['non_callable_context_review_required'])
            self.assertFalse(report['behavior_coverage_verified'])
            self.assertFalse(report['authorizing'])
            self.assertEqual(module.callable_delta(after,after)['items'][0]['state'],'UNCHANGED_BLOB')
            added_path='wp-content/plugins/example/added.php'
            (root/added_path).write_text('<?php function fresh(){return 1;}')
            git('add','.');git('commit','-qm','addition');next_head=git('rev-parse','HEAD')
            old=module.inventory(root,head,paths=[added_path])
            new=module.inventory(root,next_head,paths=[added_path])
            delta=module.callable_delta(old,new)
            self.assertEqual(delta['items'][0]['state'],'ADDED_SOURCE')
            self.assertEqual(delta['items'][0]['callables'][0]['state'],'ADDED')
            self.assertEqual(delta['base_gaps'],[])
            self.assertEqual(module.callable_delta(new,old)['items'][0]['state'],'REMOVED_SOURCE')
            old['gaps'][0]['reason']='EXTRACTION_FAILED'
            self.assertEqual(module.callable_delta(old,new)['items'][0]['state'],'UNRESOLVED_SOURCE')


    def test_focused_callable_test_sites_exclude_strings_and_local_shadows(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args): return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q');git('config','user.name','Test');git('config','user.email','test@example.invalid')
            path='wp-content/plugins/example/main.php'
            f=root/path;f.parent.mkdir(parents=True);f.write_text('<?php class A { static function run(){return 1;} static function other(){} }')
            git('add','.');git('commit','-qm','base');base=git('rev-parse','HEAD')
            f.write_text('<?php class A { static function run(){return 2;} static function other(){return 3;} }')
            (root/'tests').mkdir()
            (root/'tests/check.php').write_text('<?php check(A::run()); function verify(){ A::run(); } $s="A::other()"; $x::other(); A::other(...);')
            (root/'tests/shadow.php').write_text('<?php class A { static function other(){} } A::other();')
            git('add','.');git('commit','-qm','head');head=git('rev-parse','HEAD')
            delta=module.callable_delta(module.inventory(root,base,paths=[path]),module.inventory(root,head,paths=[path]))
            tests=module.inventory(root,head,paths=['tests/check.php','tests/shadow.php'],test_scope=True)
            report=module.callable_test_candidates(delta,tests)
            rows={r['symbol']:r for r in report['items']}
            self.assertEqual(rows['a::run']['state'],'DIRECT_CALL_CANDIDATE')
            self.assertEqual({x['scope'] for x in rows['a::run']['candidates']},{'FILE_SCOPE','NAMED_CALLABLE'})
            self.assertEqual(rows['a::other']['state'],'NO_DIRECT_CALL_DISCOVERED')
            self.assertFalse(report['behavior_coverage_verified'])
            self.assertTrue(all(not x['assertion_verified'] and not x['executed'] for x in rows['a::run']['candidates']))
            with self.assertRaises(ValueError):
                module.callable_test_candidates(delta,{**tests,'source_commit':base})
            with self.assertRaises(ValueError):
                module.inventory(root,head,paths=[path],test_scope=True)

    def test_transitive_candidate_unchanged_entry_cycles_and_ambiguity(self):
        def definition(name):
            return {'operation':'php_method_definition','literal':name}
        def call(caller,target,line=3,dispatch='CANDIDATE'):
            return {'operation':'php_callable_site','caller':caller,'literal':target,
                    'call_kind':'METHOD','line':line,'dispatch':dispatch}
        head='a'*40;blob='b'*40;path='wp-content/plugins/example/a.php'
        runtime={'contract':'mad4b.architecture.source-inventory.v1','scope':'focused',
                 'source_commit':head,'gaps':[],'files':[{'path':path,'blob':blob,
                   'observations':[definition('a::entry'),definition('a::helper'),definition('a::target'),
                    definition('a::parent_only'),call('a::entry','a::helper'),call('a::helper','a::target'),
                    call('a::target','a::entry'),call('a::entry','a::parent_only',dispatch='PARENT')]}]}
        def report():
            return {'contract':'mad4b.architecture.callable-test-candidates.v1','exact_head_sha':head,
                    'entry_candidates':[{'symbol':'a::entry','test_path':'tests/check.php','test_blob':'c'*40,'line':7}],
                    'items':[{'source_path':path,'source_blob':blob,'symbol':name,'change':'TOKEN_CHANGED',
                             'state':'NO_DIRECT_CALL_DISCOVERED'} for name in ('a::target','a::parent_only')]}
        result=module.transitive_test_candidates(report(),runtime)
        target,parent=result['items']
        self.assertEqual(target['state'],'TRANSITIVE_CALL_CANDIDATE')
        self.assertEqual([r['callee'] for r in target['transitive_candidates'][0]['chain']],['a::helper','a::target'])
        self.assertFalse(target['transitive_candidates'][0]['assertion_verified'])
        self.assertEqual(parent['state'],'NO_DIRECT_CALL_DISCOVERED')
        self.assertFalse(result['transitive_analysis']['truncated'])
        limited=module.transitive_test_candidates(report(),runtime,max_depth=1)
        self.assertTrue(limited['transitive_analysis']['truncated'])
        self.assertEqual(limited['items'][0]['state'],'NO_DIRECT_CALL_DISCOVERED')
        runtime['files'].append({'path':'wp-content/plugins/example/b.php','blob':'d'*40,
                                 'observations':[definition('a::helper')]})
        ambiguous=module.transitive_test_candidates(report(),runtime)
        self.assertEqual(ambiguous['items'][0]['state'],'NO_DIRECT_CALL_DISCOVERED')
        with self.assertRaises(ValueError):
            module.transitive_test_candidates(report(),{**runtime,'source_commit':'e'*40})

    def test_hook_dispatch_candidates_native_literals_and_mock_denial(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args):return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q');git('config','user.name','Test');git('config','user.email','test@example.invalid')
            path='wp-content/plugins/example/hooks.php'
            f=root/path;f.parent.mkdir(parents=True)
            f.write_text('<?php class A { static function run(){return self::helper();} static function helper(){return 1;} static function filter(){return 2;} static function idle(){return 3;} } add_action("fixture", [A::class,"run"]); add_filter("fixture",[A::class,"filter"]); add_action("unused",[A::class,"idle"]);')
            git('add','.');git('commit','-qm','base');base=git('rev-parse','HEAD')
            f.write_text(f.read_text().replace('return 1','return 4').replace('return 2','return 5').replace('return 3','return 6'))
            (root/'tests').mkdir()
            (root/'tests/native.php').write_text('<?php do_action("fixture"); $s="apply_filters"; do_action($dynamic);')
            (root/'tests/mock.php').write_text('<?php function do_action($hook){} do_action("unused");')
            git('add','.');git('commit','-qm','head');head=git('rev-parse','HEAD')
            runtime=module.inventory(root,head,paths=[path])
            delta=module.callable_delta(module.inventory(root,base,paths=[path]),runtime)
            tests=module.inventory(root,head,paths=['tests/native.php','tests/mock.php'],test_scope=True)
            report=module.transitive_test_candidates(module.callable_test_candidates(delta,tests),runtime)
            rows={r['symbol']:r for r in report['items']}
            self.assertEqual(rows['a::helper']['state'],'HOOK_DISPATCH_CANDIDATE')
            receipt=rows['a::helper']['hook_candidates'][0]
            self.assertEqual(receipt['entry']['registration']['symbol'],'a::run')
            self.assertEqual(receipt['entry']['test_path'],'tests/native.php')
            self.assertEqual(receipt['chain'][0]['callee'],'a::helper')
            self.assertFalse(receipt['assertion_verified'])
            self.assertEqual(rows['a::filter']['state'],'NO_DIRECT_CALL_DISCOVERED')
            self.assertEqual(rows['a::idle']['state'],'NO_DIRECT_CALL_DISCOVERED')
            self.assertFalse(report['behavior_coverage_verified'])

    def test_rest_ability_candidates_exact_dispatch_and_ambiguity(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args):return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q');git('config','user.name','Test');git('config','user.email','test@example.invalid')
            path='wp-content/plugins/example/api.php'
            f=root/path;f.parent.mkdir(parents=True)
            f.write_text("""<?php class A {
                static function register(){
                    register_rest_route('x/v1','/a',['methods'=>'GET','callback'=>[self::class,'read'],'permission_callback'=>'allow']);
                    register_rest_route('x/v1','/b',['methods'=>'POST','callback'=>[self::class,'wrong']]);
                    register_rest_route('x/v1','/duplicate',['methods'=>'GET','callback'=>[self::class,'duplicate']]);
                    register_rest_route('x/v1','/duplicate',['methods'=>'GET','callback'=>$unknown]);
                    wp_register_ability('x/run',['execute_callback'=>[__CLASS__,'run']]);
                    wp_register_ability('x/lookup',['execute_callback'=>[__CLASS__,'lookup']]);
                }
                static function read(){return 1;}
                static function wrong(){return 1;}
                static function duplicate(){return 1;}
                static function run(){return self::helper();}
                static function helper(){return 1;}
                static function lookup(){return 1;}
            }""")
            git('add','.');git('commit','-qm','base');base=git('rev-parse','HEAD')
            f.write_text(f.read_text().replace('return 1','return 2'))
            (root/'tests').mkdir()
            (root/'tests/api.php').write_text("""<?php
                rest_do_request(new WP_REST_Request('GET','/x/v1/a'));
                rest_do_request(new WP_REST_Request('GET','/x/v1/b'));
                rest_do_request('/x/v1/duplicate');
                wp_get_ability('x/run')->execute();
                wp_get_ability('x/lookup');
                wp_get_ability($dynamic)->execute();
            """)
            (root/'tests/mock.php').write_text("""<?php function rest_do_request($x){} rest_do_request(new WP_REST_Request('POST','/x/v1/b'));""")
            git('add','.');git('commit','-qm','head');head=git('rev-parse','HEAD')
            runtime=module.inventory(root,head,paths=[path])
            delta=module.callable_delta(module.inventory(root,base,paths=[path]),runtime)
            tests=module.inventory(root,head,paths=['tests/api.php','tests/mock.php'],test_scope=True)
            report=module.transitive_test_candidates(module.callable_test_candidates(delta,tests),runtime)
            rows={r['symbol']:r for r in report['items']}
            self.assertEqual(rows['a::read']['state'],'API_DISPATCH_CANDIDATE')
            self.assertEqual(rows['a::read']['dispatch_candidates'][0]['entry']['registration']['permission_callback'],'allow')
            receipt=rows['a::helper']['dispatch_candidates'][0]
            self.assertEqual(receipt['entry']['kind'],'ABILITY_DISPATCH_CANDIDATE')
            self.assertEqual(receipt['chain'][0]['callee'],'a::helper')
            for name in ('a::wrong','a::duplicate','a::lookup'):
                self.assertEqual(rows[name]['state'],'NO_DIRECT_CALL_DISCOVERED')
            self.assertEqual(report['transitive_analysis']['api_ambiguous_requests'],1)
            self.assertFalse(receipt['assertion_verified'])
            self.assertFalse(report['behavior_coverage_verified'])

    def test_shared_resolver_inheritance_trait_receiver_and_reflection(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args):return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q');git('config','user.name','Test');git('config','user.email','test@example.invalid')
            path='wp-content/plugins/example/dynamic.php'
            f=root/path;f.parent.mkdir(parents=True)
            f.write_text("""<?php trait T {static function work(){return 1;}}
            class Base {static function inherited(){return 1;}}
            class Child extends Base {use T;static function run(){parent::inherited();self::work();$x=new Local();$x->save();}}
            class Local {function save(){return 1;}static function hidden(){return 1;}static function unused(){return 1;}}
            """)
            git('add','.');git('commit','-qm','base');base=git('rev-parse','HEAD')
            f.write_text(f.read_text().replace('return 1','return 2'))
            (root/'tests').mkdir()
            (root/'tests/dynamic.php').write_text("""<?php Child::run();
                (new ReflectionMethod(Local::class,'hidden'))->invoke(null);
                new ReflectionMethod(Local::class,'unused');
                call_user_func([Local::class,'hidden']);""")
            git('add','.');git('commit','-qm','head');head=git('rev-parse','HEAD')
            runtime=module.inventory(root,head,paths=[path])
            delta=module.callable_delta(module.inventory(root,base,paths=[path]),runtime)
            tests=module.inventory(root,head,paths=['tests/dynamic.php'],test_scope=True)
            report=module.transitive_test_candidates(module.callable_test_candidates(delta,tests),runtime)
            rows={r['symbol']:r for r in report['items']}
            for name in ('base::inherited','t::work','local::save','local::hidden'):
                self.assertEqual(rows[name]['state'],'TRANSITIVE_CALL_CANDIDATE',name)
            self.assertEqual(rows['local::unused']['state'],'NO_DIRECT_CALL_DISCOVERED')
            self.assertTrue(any(x['entry']['kind']=='REFLECTION' for x in rows['local::hidden']['transitive_candidates']))
            self.assertFalse(report['behavior_coverage_verified'])

    def test_adaptive_dependency_expansion_reuses_entry_owner_and_transitive_files(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args):return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q');git('config','user.name','Test');git('config','user.email','test@example.invalid')
            prefix='wp-content/plugins/example/'
            paths={name:prefix+name+'.php' for name in ('target','entry','middle','unrelated')}
            bodies={'target':'<?php class Target {static function changed(){return 1;}}',
                    'entry':'<?php class Entry {static function run(){return Middle::go();}}',
                    'middle':'<?php class Middle {static function go(){return Target::changed();}}',
                    'unrelated':'<?php class Other {}'}
            for name,path in paths.items():
                f=root/path;f.parent.mkdir(parents=True,exist_ok=True);f.write_text(bodies[name])
            (root/'tests').mkdir();(root/'tests/entry.php').write_text('<?php Entry::run();')
            git('add','.');git('commit','-qm','base');base=git('rev-parse','HEAD')
            (root/paths['target']).write_text(bodies['target'].replace('return 1','return 2'))
            git('add','.');git('commit','-qm','head');head=git('rev-parse','HEAD')
            cache=root/'cache';scope=[paths['target']]
            runtime=module.inventory(root,head,paths=scope,cache_dir=cache)
            delta=module.callable_delta(module.inventory(root,base,paths=scope,cache_dir=cache),runtime)
            tests=module.inventory(root,head,paths=['tests/entry.php'],test_scope=True,cache_dir=cache)
            def candidates():return module.callable_test_candidates(delta,tests)
            expanded,info=module.expand_callable_dependencies(root,runtime,candidates(),cache_dir=cache,max_files=5)
            self.assertEqual(set(expanded['requested_paths']),{paths['target'],paths['entry'],paths['middle']})
            self.assertEqual(info['added_files'],2)
            self.assertFalse(info['truncated'])
            report=module.transitive_test_candidates(candidates(),expanded)
            self.assertEqual(len(report['items']),1)
            self.assertEqual(report['items'][0]['state'],'TRANSITIVE_CALL_CANDIDATE')
            self.assertEqual([e['callee'] for e in report['items'][0]['transitive_candidates'][0]['chain']],['middle::go','target::changed'])
            self.assertFalse(report['behavior_coverage_verified'])
            _,again=module.expand_callable_dependencies(root,runtime,candidates(),cache_dir=cache,max_files=5)
            self.assertGreaterEqual(again['persistent_cache_hits'],2)
            self.assertGreaterEqual(again['search_index']['search_cache_hits'],2)
            self.assertEqual(again['search_index']['search_cache_misses'],0)
            limited,budget=module.expand_callable_dependencies(root,runtime,candidates(),cache_dir=cache,max_files=2)
            self.assertTrue(budget['truncated'])
            self.assertEqual(len(limited['requested_paths']),2)
            self.assertEqual(module.transitive_test_candidates(candidates(),limited)['items'][0]['state'],'NO_DIRECT_CALL_DISCOVERED')
            from unittest.mock import patch
            with patch.object(module,'search_runtime_definition_candidates',side_effect=subprocess.TimeoutExpired('git grep',60)):
                retained,timeout=module.expand_callable_dependencies(root,runtime,candidates())
            self.assertEqual(retained['requested_paths'],scope)
            self.assertTrue(timeout['truncated'])
            self.assertEqual(timeout['search_failures'][0]['reason'],'TimeoutExpired')
            self.assertEqual(timeout['searched_patterns'],0)


    def test_dependency_search_index_tree_binding_and_invalid_cache(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args):return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q');git('config','user.name','Test');git('config','user.email','test@example.invalid')
            path='wp-content/plugins/example/main.php'
            f=root/path;f.parent.mkdir(parents=True);f.write_text('<?php class Entry {}')
            git('add','.');git('commit','-qm','base');head=git('rev-parse','HEAD')
            patterns=['(class|trait|interface|enum)[[:space:]]+&?[[:space:]]*entry([^A-Za-z0-9_]|$)']
            cache=root/'cache';index=module.DependencySearchIndex(root,head,cache)
            self.assertEqual(index.search(patterns),{path})
            self.assertEqual(index.stats['search_cache_writes'],1)
            (root/'note.txt').write_text('non-runtime change')
            git('add','note.txt');git('commit','-qm','note');next_head=git('rev-parse','HEAD')
            again=module.DependencySearchIndex(root,next_head,cache)
            self.assertEqual(again.search(patterns),{path})
            self.assertEqual(again.stats['search_cache_hits'],1)
            entry=next(again.directory.glob('*.json'));entry.write_text('invalid json')
            self.assertEqual(again.search(patterns),{path})
            self.assertEqual(again.stats['search_cache_invalid'],1)
            f.write_text('<?php class Replacement {}')
            git('add',path);git('commit','-qm','runtime');new_head=git('rev-parse','HEAD')
            changed=module.DependencySearchIndex(root,new_head,cache)
            self.assertEqual(changed.search(patterns),set())
            self.assertEqual(changed.stats['search_cache_hits'],0)
            self.assertEqual(changed.stats['search_cache_misses'],1)
            from unittest.mock import patch
            with patch.object(module,'search_runtime_definition_candidates',side_effect=subprocess.TimeoutExpired('git grep',60)):
                with self.assertRaises(subprocess.TimeoutExpired):
                    changed.search(['function[[:space:]]+missing'])
            self.assertEqual(changed.stats['search_cache_writes'],1)

    def test_incremental_graph_fragments_recheck_negative_and_positive_ownership(self):
        import copy
        with tempfile.TemporaryDirectory() as tmp:
            head='a'*40
            def definition(name):
                return {'operation':'php_method_definition','literal':name}
            def call(caller,target):
                return {'operation':'php_callable_site','call_kind':'METHOD',
                        'caller':caller,'literal':target,'line':3}
            def f(name,blob,observations):
                return {'path':'wp-content/plugins/example/'+name+'.php','blob':blob*40,'observations':observations}
            entry=f('entry','b',[definition('a::entry'),call('a::entry','b::target')])
            other=f('other','c',[definition('c::entry'),call('c::entry','c::entry')])
            target=f('target','d',[definition('b::target')])
            runtime={'contract':'mad4b.architecture.source-inventory.v1','scope':'focused',
                     'source_commit':head,'gaps':[],'files':[entry,other]}
            def report():
                return {'contract':'mad4b.architecture.callable-test-candidates.v1','exact_head_sha':head,
                        'entry_candidates':[{'symbol':'a::entry','test_path':'tests/check.php','test_blob':'e'*40,'line':7}],
                        'items':[{'source_path':target['path'],'source_blob':target['blob'],
                            'symbol':'b::target','change':'TOKEN_CHANGED','state':'NO_DIRECT_CALL_DISCOVERED'}]}
            def evaluate(files):
                rt={**runtime,'files':files}
                cached=module.transitive_test_candidates(report(),rt,cache_dir=tmp)
                fresh=module.transitive_test_candidates(report(),rt)
                self.assertEqual(cached['items'],fresh['items'])
                a=copy.deepcopy(cached['transitive_analysis']);a.pop('graph_cache')
                b=copy.deepcopy(fresh['transitive_analysis']);b.pop('graph_cache')
                self.assertEqual(a,b)
                return cached
            first=evaluate([entry,other])
            self.assertEqual(first['transitive_analysis']['graph_cache']['rebuilt_fragments'],2)
            warm=evaluate([entry,other])
            self.assertEqual(warm['transitive_analysis']['graph_cache']['reused_fragments'],2)
            added=evaluate([entry,other,target])
            self.assertEqual(added['items'][0]['state'],'TRANSITIVE_CALL_CANDIDATE')
            self.assertEqual(added['transitive_analysis']['graph_cache']['invalidated_fragments'],1)
            self.assertEqual(added['transitive_analysis']['graph_cache']['reused_fragments'],1)
            duplicate=f('duplicate','f',[definition('b::target')])
            ambiguous=evaluate([entry,other,target,duplicate])
            self.assertEqual(ambiguous['items'][0]['state'],'OWNER_OR_REMOVAL_REVIEW_REQUIRED')
            self.assertEqual(ambiguous['transitive_analysis']['graph_cache']['invalidated_fragments'],1)
            removed=evaluate([entry,other])
            self.assertEqual(removed['items'][0]['state'],'NO_DIRECT_CALL_DISCOVERED')
            self.assertEqual(removed['transitive_analysis']['graph_cache']['invalidated_fragments'],1)
            for path in (pathlib.Path(tmp)/'callable-graph-v1').glob('*.json'):
                path.write_text('corrupt')
            repaired=evaluate([entry,other])
            self.assertEqual(repaired['transitive_analysis']['graph_cache']['invalid_cache_entries'],2)
            self.assertEqual(repaired['transitive_analysis']['graph_cache']['rebuilt_fragments'],2)

    def test_graph_fragment_invalidation_on_trait_and_parent_changes(self):
        with tempfile.TemporaryDirectory() as tmp:
            head='a'*40
            def file(name,blob,rows):
                return {'path':'wp-content/plugins/example/'+name+'.php','blob':blob*40,'observations':rows}
            def definition(name):
                return {'operation':'php_method_definition','literal':name}
            def site(kind,**fields):
                return {'operation':'php_callable_site','call_kind':kind,**fields}
            entry=file('entry','b',[definition('child::run'),
                site('METHOD',caller='child::run',literal='child::work',line=1)])
            base=file('base','c',[definition('base::work')])
            trait=file('trait','d',[definition('shared::work')])
            parent=file('lineage','e',[site('CLASS_PARENT',**{'class':'child','literal':'base'})])
            def run(lineage):
                runtime={'contract':'mad4b.architecture.source-inventory.v1','scope':'focused',
                    'source_commit':head,'gaps':[],'files':[entry,base,trait,lineage]}
                def report():
                    return {'contract':'mad4b.architecture.callable-test-candidates.v1','exact_head_sha':head,
                        'entry_candidates':[{'symbol':'child::run'}],
                        'items':[{'source_path':f['path'],'source_blob':f['blob'],'symbol':sym,
                                  'change':'TOKEN_CHANGED','state':'NO_DIRECT_CALL_DISCOVERED'}
                                for f,sym in [(base,'base::work'),(trait,'shared::work')]]}
                cached=module.transitive_test_candidates(report(),runtime,cache_dir=tmp)
                fresh=module.transitive_test_candidates(report(),runtime)
                self.assertEqual(cached['items'],fresh['items'])
                return cached
            self.assertEqual(run(parent)['items'][0]['state'],'TRANSITIVE_CALL_CANDIDATE')
            composed=file('lineage','f',parent['observations']+[
                site('CLASS_TRAIT',**{'class':'child','literal':'shared','simple':True})])
            result=run(composed)
            self.assertEqual(result['items'][0]['state'],'NO_DIRECT_CALL_DISCOVERED')
            self.assertEqual(result['items'][1]['state'],'TRANSITIVE_CALL_CANDIDATE')
            self.assertEqual(result['transitive_analysis']['graph_cache']['invalidated_fragments'],1)
            self.assertEqual(result['transitive_analysis']['graph_cache']['reused_fragments'],2)


class RenameFingerprintTest(unittest.TestCase):
    def test_callable_rename_fingerprint_preserves_literals_and_signature(self):
        import json
        tokenizer=pathlib.Path(module.__file__).with_name('architecture_source_tokens.php')
        source=b'<?php function old(int $x): int {return $x+1;} function newer(int $x): int {/* comment */return $x + 1;} function changed(int $x): int {return $x+2;} function other(string $x): int {return $x+1;}'
        rows=json.loads(subprocess.check_output(['php',str(tokenizer)],input=source))['evidence']
        defs={r['literal']:r for r in rows if r['operation']=='php_function_definition'}
        a=defs['old']; b=defs['newer']; key='callable_rename_token_sha256'
        self.assertNotEqual(a['callable_token_sha256'],b['callable_token_sha256'])
        self.assertEqual(a[key],b[key]);self.assertNotEqual(a[key],defs['changed'][key]);self.assertNotEqual(a[key],defs['other'][key])
        from architecture_graph import build_graph
        graph=build_graph({'source_commit':'a'*40,'gaps':[],'files':[{'path':'wp-content/plugins/example/main.php','placement':'wp-content/plugins/example','blob':'b'*40,'observations':rows}]},{'components':[]})
        e=next(e for e in graph['edges'] if e['relation']=='DEFINES_SYMBOL' and e['target']=='php_function:old')
        self.assertEqual(e['evidence'][key],a[key])

    def test_type_fingerprint_keeps_structure_and_parent(self):
        import json
        tokenizer=pathlib.Path(module.__file__).with_name('architecture_source_tokens.php')
        source=b'<?php final class Old extends Base {private int $x=1; public function get():int{return $this->x;}} final class Newer extends Base {private int $x=1; public function get():int{return $this->x;}} final class Changed extends Base {private int $x=2; public function get():int{return $this->x;}} final class Other extends Different {private int $x=1; public function get():int{return $this->x;}} interface Shape {public function area():int;} trait Shared {public function get():int{return 1;}} enum Mode:string {case A="a";}'
        rows=json.loads(subprocess.check_output(['php',str(tokenizer)],input=source))['evidence']
        defs={r['literal']:r for r in rows if r['operation']=='php_class_definition'}
        key='type_rename_token_sha256'
        self.assertEqual(defs['old'][key],defs['newer'][key])
        self.assertNotEqual(defs['old'][key],defs['changed'][key]);self.assertNotEqual(defs['old'][key],defs['other'][key])
        self.assertNotEqual(defs['old']['type_token_sha256'],defs['newer']['type_token_sha256'])
        for name in ('shape','shared','mode'):self.assertIn('type_token_sha256',defs[name])
        from architecture_graph import build_graph
        graph=build_graph({'source_commit':'a'*40,'gaps':[],'files':[{'path':'wp-content/plugins/example/main.php','placement':'wp-content/plugins/example','blob':'b'*40,'observations':rows}]},{'components':[]})
        edge=next(e for e in graph['edges'] if e['relation']=='DEFINES_SYMBOL' and e['target']=='php_class:old')
        self.assertEqual(edge['evidence'][key],defs['old'][key])

if __name__=='__main__': unittest.main()
