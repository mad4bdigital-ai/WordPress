import sys
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]/'tools'))
import generic_plugin_source_review as source


class ReviewBoundsTests(unittest.TestCase):
    def fake_git(self, count):
        prefix='wp-content/plugins/sample-plugin/'
        entry=b'<?php\n/*\n * Plugin Name: Sample Plugin\n * Version: 1.2.7\n*/\n'
        rows=[('100644 blob '+'a'*40+'\t'+prefix+'sample-plugin.php').encode()]
        rows.extend(('100644 blob '+'a'*40+'\t'+prefix+f'part{i}.txt').encode() for i in range(count-1))
        def run(repo,*args):
            if args[0]=='ls-tree':return b'\0'.join(rows)+b'\0'
            if args[:2]==('cat-file','-t'):return b'commit'
            if args[:2]==('cat-file','-s'):return str(len(entry)).encode()
            if args[:2]==('cat-file','blob'):return entry
            raise AssertionError(args)
        return run

    def test_large_source_read_only_review(self):
        with patch.object(source,'git_bytes',side_effect=self.fake_git(2113)):
            r=source.review('/fixture','sample-plugin','b'*40)
        self.assertEqual(r['file_count'],2113)
        self.assertFalse(r['installation_authorized'])
        self.assertFalse(r['release_certified'])

    def test_build_limit_unchanged(self):
        with patch.object(source,'git_bytes',side_effect=self.fake_git(769)):
            with self.assertRaisesRegex(source.SourceReviewError,'SOURCE_TREE_EMPTY_OR_OVERSIZE'):
                source.build_candidate('/fixture','sample-plugin','b'*40)

    def test_review_bound_still_enforced(self):
        with patch.object(source,'git_bytes',side_effect=self.fake_git(4097)):
            with self.assertRaisesRegex(source.SourceReviewError,'SOURCE_TREE_EMPTY_OR_OVERSIZE'):
                source.review('/fixture','sample-plugin','b'*40)
