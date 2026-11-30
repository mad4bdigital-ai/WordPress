"""Source-only evidence integrity. Never import a reviewed runtime or guard."""
import hashlib
import json
from pathlib import Path
import unittest

ROOT=Path(__file__).resolve().parents[1]
REVIEW=ROOT/'review/original-execution-source-20261124'


class OriginalSourceReviewIntegrity(unittest.TestCase):
    def exact(self,path,expected):
        file=ROOT/path
        self.assertTrue(file.is_file(),path)
        self.assertFalse(file.is_symlink(),path)
        self.assertTrue(file.resolve().is_relative_to(ROOT.resolve()),path)
        raw=file.read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),expected,path)
        return raw

    def test_original_observed_and_pinned_source_pairs(self):
        doc=json.loads((REVIEW/'MANIFEST.json').read_text())
        self.assertIs(doc['review_only'],True)
        for flag in ('release_authorized','runtime_modified','source_guard_modified','write_authorized'):
            self.assertIs(doc[flag],False,flag)
        rows=doc['observed_sources']
        self.assertTrue(rows)
        self.assertEqual(len(rows),len({row['component'] for row in rows}))
        for row in rows:
            with self.subTest(component=row['component']):
                self.assertIs(row['native_guard_approval'],False)
                live=self.exact(row['live_review_path'],row['live_sha256'])
                pinned=self.exact(row['pinned_review_path'],row['pinned_sha256'])
                self.assertNotEqual(live,pinned)

    def test_recursive_worker_source_provenance(self):
        paths=sorted(REVIEW.glob('WORKER-*-PROVENANCE.json'))
        self.assertTrue(paths)
        seen=set()
        for path in paths:
            doc=json.loads(path.read_text())
            self.assertIs(doc['review_only'],True)
            self.assertIs(doc['release_authorized'],False)
            self.assertIs(doc['runtime_activation'],False)
            self.assertTrue(doc['dependencies'])
            for row in doc['dependencies']:
                with self.subTest(source=row['path']):
                    self.assertNotIn(row['path'],seen)
                    seen.add(row['path'])
                    self.assertIs(row['runtime_activation'],False)
                    self.assertIs(row['live_exact_match_observed'],True)
                    self.assertRegex(row['source_commit'],r'^[0-9a-f]{40}$')
                    raw=self.exact(row['path'],row['sha256'])
                    compile(raw,row['path'],'exec',dont_inherit=True)
        self.assertTrue(seen)


if __name__=='__main__':
    unittest.main(verbosity=2)
