"""Source-only provider transition: never an installed registry or grant."""
import hashlib
import json
import unittest
import subprocess
from pathlib import Path

OPS = Path(__file__).resolve().parents[1] / 'ops'
ROOT = OPS / 'dynamic-operation-registry-v1'
SOURCE_COMMIT = '05a76ebd95c40ffa152835fcf98dd7e28b3c0ac2'

def pinned_candidate_bytes(path):
    return subprocess.check_output(['git', '-C', str(OPS.parent), 'show', SOURCE_COMMIT + ':ops/' + path])
REL = 'providers/company.code.release/'

def sha(raw):
    return hashlib.sha256(raw).hexdigest()

class CompanyReleaseCandidateV13(unittest.TestCase):
    def test_candidate_is_bounded_and_not_enrolled(self):
        receipt = json.loads((ROOT / (REL + 'source-transition-v12-v13.CANDIDATE.json')).read_bytes())
        old_raw = (ROOT / (REL + 'manifest.json')).read_bytes()
        candidate_raw = (ROOT / (REL + 'manifest.v13.CANDIDATE.json')).read_bytes()
        old, candidate = json.loads(old_raw), json.loads(candidate_raw)
        self.assertEqual((old['version'], candidate['version']), (12, 13))
        self.assertEqual(receipt['previous_manifest_sha256'], sha(old_raw))
        self.assertEqual(receipt['candidate_manifest_sha256'], sha(candidate_raw))
        self.assertEqual(receipt['previous_version'], 12)
        self.assertEqual(receipt['candidate_version'], 13)
        for key in ('operation_id', 'provider', 'plan_contract', 'handler', 'verifier', 'command', 'evidence_schema', 'evidence'):
            self.assertEqual(old[key], candidate[key], key)
        before = {row['path']: row['sha256'] for row in old['dependencies']}
        after = {row['path']: row['sha256'] for row in candidate['dependencies']}
        self.assertEqual(set(before), set(after))
        self.assertEqual(set(receipt['changed_dependencies']), {k for k in before if before[k] != after[k]})
        for row in [candidate['handler'], candidate['verifier'], candidate['evidence'], *candidate['dependencies']]:
            self.assertEqual(row['sha256'], sha(pinned_candidate_bytes(row['path'])), row['path'])
        for key in ('authorizing', 'registry_changed', 'installed_by_first_party', 'production_mutated'):
            self.assertFalse(receipt[key], key)
        self.assertTrue(receipt['source_only'])
        self.assertTrue(receipt['independent_enrollment_required'])
        preview = json.loads((ROOT / 'index.preview-NOT-ENROLLED.json').read_bytes())
        self.assertFalse(preview['installed_by_first_party'])
        self.assertTrue(preview['source_preview_only'])
        self.assertFalse(preview['production_mutated'])
        self.assertEqual(preview['providers'], [{
            'manifest': 'dynamic-operation-registry-v1/' + REL + 'manifest.v13.CANDIDATE.json',
            'sha256': sha(candidate_raw),
        }])

if __name__ == '__main__':
    unittest.main()
