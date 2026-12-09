#!/usr/bin/env python3
"""Synthetic evidence tests; never issue real approval or a runtime grant."""
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
import zipfile

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location(
    'release_evidence', ROOT / 'tools/dfsb-neutral/derive_release_evidence.py')
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)


class ReleaseEvidenceTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.source = 'a' * 40
        self.version = '0.4.99'
        self.package = self.root / (m.PLUGIN + '-' + self.version + '.zip')
        self.identity = {'contract': 'etg.dfsb.embedded-build-identity.v1',
                         'git_sha': self.source, 'tree_sha': 'b' * 40,
                         'plugin_version': self.version}
        self.payload = b'fixture only'
        self.manifest = {'contract': 'etg.dfsb.installed-content-manifest.v1',
                         'algorithm': 'sha256', 'files': {'fixture.php': m.digest(self.payload)}}
        self.write_package()

    def write_json(self, name, value):
        (self.root / name).write_text(json.dumps(value))

    def write_package(self, extra=None, payload=None):
        with zipfile.ZipFile(self.package, 'w') as z:
            z.writestr(m.PLUGIN + '/fixture.php', self.payload if payload is None else payload)
            z.writestr(m.PLUGIN + '/build-identity.json', json.dumps(self.identity))
            z.writestr(m.PLUGIN + '/installed-content-manifest.json', json.dumps(self.manifest))
            if extra:
                z.writestr(extra, 'unexpected')
        sha = m.digest(self.package.read_bytes())
        self.write_json('first-build.json', {'status': 'PASS', 'release_review': True,
            'certified': False, 'source_sha': self.source, 'version': self.version,
            'zip_sha256': sha, 'root_tree_sha': self.identity['tree_sha'], 'files': 1})
        self.write_json('release-boundary.json', m.BOUNDARY)
        self.write_json('attestation-bundle.json', {'fixture': True})
        report = [{'verificationResult': {'statement': {'subject': [{'digest': {'sha256': sha}}]}}}]
        for name in ('bundle-verification.json', 'github-verification.json'):
            self.write_json(name, report)

    def derive(self):
        return m.derive(self.root, self.source, self.version, 1, 2)

    def test_matching(self):
        record, receipt = self.derive()
        self.assertFalse(record['authorizing'])
        self.assertEqual(record['authority'], m.BOUNDARY)
        self.assertEqual(receipt['package_sha256'], m.digest(self.package.read_bytes()))

    def test_wrong_source(self):
        self.identity['git_sha'] = 'c' * 40
        self.write_package()
        with self.assertRaises(ValueError):
            self.derive()

    def test_wrong_subject(self):
        self.write_json('github-verification.json', [])
        with self.assertRaises(ValueError):
            self.derive()

    def test_authority_claim_rejected(self):
        self.write_json('release-boundary.json', dict(m.BOUNDARY, provider_certified=True))
        with self.assertRaises(ValueError):
            self.derive()

    def test_extra_entry_rejected(self):
        self.write_package(extra=m.PLUGIN + '/extra.php')
        with self.assertRaises(ValueError):
            self.derive()

    def test_tampered_file_rejected(self):
        self.write_package(payload=b'changed')
        with self.assertRaises(ValueError):
            self.derive()

    def test_traversal_rejected(self):
        self.write_package(extra=m.PLUGIN + '/../escape')
        with self.assertRaises(ValueError):
            self.derive()


if __name__ == '__main__':
    unittest.main()
