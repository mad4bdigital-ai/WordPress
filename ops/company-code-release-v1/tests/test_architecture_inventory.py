import importlib.util
import pathlib
import subprocess
import tempfile
import unittest

spec=importlib.util.spec_from_file_location('inventory',pathlib.Path(__file__).resolve().parents[1]/'architecture_inventory.py')
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class InventoryTest(unittest.TestCase):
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

if __name__=='__main__': unittest.main()
