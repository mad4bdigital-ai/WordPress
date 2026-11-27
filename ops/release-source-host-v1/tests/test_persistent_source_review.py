import json,sys,tempfile,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import test_incremental_source_review as fixture
import persistent_source_review as cache
import source_preflight as pre

class PersistentTests(unittest.TestCase):
    git=fixture.IncrementalReviewTests.git
    write=fixture.IncrementalReviewTests.write
    commit=fixture.IncrementalReviewTests.commit
    def setUp(self):
        fixture.IncrementalReviewTests.setUp(self)
        self.ref=self.git('branch','--show-current')
        self.reports=self.repo.parent/(self.repo.name+'-reports')
        self.reports.mkdir(mode=0o700)
        import shutil
        self.addCleanup(shutil.rmtree,self.reports)
        self.config={'repo':str(self.repo),'reports_dir':str(self.reports)}
    def observe(self,head,now=100):
        return cache.observe(self.config,self.policy,self.ref,head,'toursdev',now)
    def test_restart_reuses_hashes(self):
        first=self.observe(self.base)
        self.write('wp-content/plugins/mad4b-site-control-plane/a.php','new')
        second=self.observe(self.commit(),101)
        self.assertEqual(first['cache_state'],'COLD')
        self.assertEqual((second['cache_state'],second['blobs_hashed'],second['blobs_reused']),('RESTORED',1,1))
        self.assertFalse(second['authorizing']);self.assertTrue(second['full_preflight_required'])
    def test_unchanged_commit_does_not_rewrite_or_extend_cache(self):
        from unittest.mock import patch
        first=self.observe(self.base)
        path=self.reports/'incremental-review-cache/toursdev.json'
        original=path.read_bytes()
        with patch.object(cache,'save',wraps=cache.save) as save:
            second=self.observe(self.base,101)
            save.assert_not_called()
        self.assertEqual((second['cache_state'],second['blobs_hashed'],second['changed_physical_paths']),('RESTORED',0,0))
        self.assertEqual(first['raw_git_inventory_sha256'],second['raw_git_inventory_sha256'])
        self.assertEqual(path.read_bytes(),original)
        self.assertEqual(second['observed_at'],101)
        self.assertFalse(second['authorizing'])
        self.assertTrue(second['full_preflight_required'])
        expired=self.observe(self.base,100+cache.MAX_AGE+1)
        self.assertEqual(expired['cache_state'],'REBUILT_EXPIRED')
        self.assertGreater(expired['blobs_hashed'],0)
    def test_corrupt_cache_rebuilt(self):
        self.observe(self.base)
        (self.reports/'incremental-review-cache/toursdev.json').write_text('bad')
        self.assertEqual(self.observe(self.base)['cache_state'],'REBUILT_INVALID')
    def test_expired_cache_rebuilt(self):
        self.observe(self.base)
        self.assertEqual(self.observe(self.base,100+cache.MAX_AGE+1)['cache_state'],'REBUILT_EXPIRED')
    def test_completed_snapshot_reused_after_branch_advances(self):
        from unittest.mock import patch
        original=cache.ReviewSession.observe
        def advance(session,sha):
            result=original(session,sha)
            self.write('wp-content/plugins/mad4b-site-control-plane/a.php','new')
            self.next_head=self.commit()
            return result
        with patch.object(cache.ReviewSession,'observe',advance):
            with self.assertRaisesRegex(pre.Blocked,'review_head_moved'):
                self.observe(self.base)
        path=self.reports/'incremental-review-cache/toursdev.json'
        self.assertEqual(json.loads(path.read_text())['body']['commit'],self.base)
        result=self.observe(self.next_head,101)
        self.assertEqual((result['cache_state'],result['blobs_hashed'],result['blobs_reused']),('RESTORED',1,1))
        self.assertEqual(result['commit'],self.next_head)
        self.assertFalse(result['authorizing'])
        self.assertTrue(result['full_preflight_required'])
    def test_pinned_comparison_has_separate_cache_and_survives_branch_advance(self):
        from unittest.mock import patch
        self.observe(self.base)
        original=cache.ReviewSession.observe
        def advance(session,sha):
            result=original(session,sha)
            self.write('wp-content/plugins/mad4b-site-control-plane/a.php','new')
            self.commit()
            return result
        ref=self.ref+'@'+self.base
        with patch.object(cache.ReviewSession,'observe',advance):
            row=cache.observe(self.config,self.policy,ref,self.base,'toursdev',101)
        self.assertEqual(row['commit'],self.base)
        self.assertFalse(row['authorizing'])
        self.assertTrue(row['full_preflight_required'])
        directory=self.reports/'incremental-review-cache'
        self.assertEqual(json.loads((directory/'toursdev.json').read_text())['body']['commit'],self.base)
        self.assertEqual(json.loads((directory/'toursdev-pinned.json').read_text())['body']['commit'],self.base)
        second=cache.observe(self.config,self.policy,ref,self.base,'toursdev',102)
        self.assertEqual((second['cache_state'],second['blobs_hashed']),('RESTORED',0))
    def test_wrong_head_rejected(self):
        with self.assertRaises(pre.Blocked):self.observe('a'*40)
    def test_symlink_cache_rebuilt(self):
        self.observe(self.base); p=self.reports/'incremental-review-cache/toursdev.json'
        p.unlink();p.symlink_to(self.repo/'not-cache')
        self.assertEqual(self.observe(self.base)['cache_state'],'REBUILT_INVALID')
        self.assertFalse(p.is_symlink())

class WorkerProjectionTests(unittest.TestCase):
    def test_request_bound_projection(self):
        from unittest.mock import patch
        import host_worker as w
        expected={'authorizing':False,'full_preflight_required':True}
        with patch('persistent_source_review.observe',return_value=expected.copy()) as m:
            result=w.incremental_observation('toursdev',{}, {'reference':'fix/actual'},'request','a'*40)
        self.assertEqual(result['request_sha'],'request')
        self.assertFalse(result['authorizing'])
        self.assertEqual(m.call_args.args[2:],('fix/actual','a'*40,'toursdev'))
