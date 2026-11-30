import copy
from pathlib import Path
import sys
import unittest
from unittest.mock import Mock

sys.path.insert(0, str(Path(__file__).resolve().parents[1]/'tools'))
from selected_plugin_source_review import inspect_selected, SourceReviewError


class SelectedSourceTests(unittest.TestCase):
    def setUp(self):
        self.sha = 'a'*40
        self.repo = Path('/fixture/repo')
        self.selection = {'contract':'mad4b.release-source-selection-status.v1',
                          'receipt_integrity_verified':True,'production_deployment_allowed':False,
                          'preflight_status':'NEEDS_RECONCILIATION',
                          'selected_source':{'type':'local_integration','repository':'mad4bdigital-ai/WordPress',
                              'origin_verified':'host_git_ref','reference':'fix/dynamic-fixture',
                              'immutable_git_sha':self.sha}}
        self.read = Mock(return_value=(self.repo,self.selection))
        self.run = Mock(return_value=self.sha)
        self.review = Mock(return_value={'source_commit_sha':self.sha,'release_registered':False,
                                  'installation_authorized':False,'dispatch_performed':False})
    def call(self):
        return inspect_selected('sample-plugin',self.read,self.run,self.review)
    def test_selected_ref_not_hardcoded(self):
        r=self.call()
        self.review.assert_called_once_with(self.repo,'sample-plugin',self.sha)
        self.assertEqual(r['selected_branch'],'fix/dynamic-fixture')
        self.assertFalse(r['release_authorized'])
        self.assertFalse(r['write_authorized'])
    def test_stale_head(self):
        self.run.return_value='b'*40
        with self.assertRaisesRegex(SourceReviewError,'HEAD_CHANGED'):self.call()
        self.review.assert_not_called()
    def test_unselected(self):
        self.selection['receipt_integrity_verified']=False
        with self.assertRaises(SourceReviewError):self.call()
        self.review.assert_not_called()
    def test_external_repo_rejected(self):
        self.selection['selected_source']['repository']='other/repo'
        with self.assertRaises(SourceReviewError):self.call()
    def test_moved_during_review(self):
        self.run.side_effect=[self.sha,'b'*40]
        with self.assertRaisesRegex(SourceReviewError,'HEAD_CHANGED'):self.call()
    def test_selection_changed(self):
        other=copy.deepcopy(self.selection);other['preflight_status']='CHANGED'
        self.read.side_effect=[(self.repo,self.selection),(self.repo,other)]
        with self.assertRaisesRegex(SourceReviewError,'SELECTION_CHANGED'):self.call()
    def test_no_authorization_proxy(self):
        self.review.return_value['installation_authorized']=True
        with self.assertRaises(SourceReviewError):self.call()
    def test_source_mismatch(self):
        self.review.return_value['source_commit_sha']='b'*40
        with self.assertRaises(SourceReviewError):self.call()


class CanonicalRepositoryTests(unittest.TestCase):
    def test_original_reader_identity_required(self):
        import os,tempfile
        from unittest.mock import patch
        import selected_plugin_source_review as s
        if os.geteuid()!=0:
            self.skipTest('root-owned fixture required')
        with tempfile.TemporaryDirectory() as d:
            repo=Path(d)
            with patch.object(s,'canonical_repository',return_value=repo) as original:
                s.verify_repository(repo)
                original.assert_called_once_with()
            with patch.object(s,'canonical_repository',return_value=repo/'different'):
                with self.assertRaisesRegex(SourceReviewError,'REPOSITORY_UNTRUSTED'):
                    s.verify_repository(repo)
            repo.chmod(0o777)
            with patch.object(s,'canonical_repository',return_value=repo) as original:
                with self.assertRaisesRegex(SourceReviewError,'REPOSITORY_UNTRUSTED'):
                    s.verify_repository(repo)
                original.assert_not_called()
            repo.chmod(0o700)
    def test_missing_original_reader_fails_closed(self):
        from unittest.mock import patch
        import selected_plugin_source_review as s
        with patch.object(s,'PREFLIGHT',Path('/nonexistent/source_preflight.py')):
            with self.assertRaises(OSError):
                s.canonical_repository()
