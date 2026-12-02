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

if __name__=='__main__': unittest.main()
