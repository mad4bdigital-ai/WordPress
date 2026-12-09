#!/usr/bin/env python3
"""Synthetic verifier tests; no network access or signing credentials."""
import base64
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools/dfsb-neutral'))
import verify_release_evidence as v


class ConsumerTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.source, self.signer, self.version = 'a'*40, 'b'*40, '0.4.99'
        self.name = v.PLUGIN + '-' + self.version + '.zip'
        (self.root / self.name).write_bytes(b'fixture')
        for name in ('first-build.json', 'release-boundary.json', 'attestation-bundle.json'):
            (self.root / name).write_text('{}')
        self.sha = v.digest(b'fixture')
        self.record = {'archive_sha256': self.sha, 'authority': v.BOUNDARY, 'authorizing': False}
        self.statement = {'subject': [{'name': self.name, 'digest': {'sha256': self.sha}}],
                          'predicate': {'runDetails': {'metadata': {'invocationId':
                          'https://github.com/mad4bdigital-ai/WordPress/actions/runs/1/attempts/1'}}}}

    def sync_bundle(self):
        (self.root / 'attestation-bundle.json').write_text(json.dumps({'dsseEnvelope': {
            'payload': base64.b64encode(json.dumps(self.statement).encode()).decode()}}))

    def invoke(self):
        self.sync_bundle()
        return v.verify_archive(self.root, self.source, self.version, 1, 2, self.signer)

    def response(self):
        return subprocess.CompletedProcess([], 0, json.dumps([
            {'verificationResult': {'statement': self.statement}}]), '')

    def test_fresh_checks(self):
        with patch.object(v.subprocess, 'run', return_value=self.response()) as run, patch.object(v, 'derive', return_value=(self.record, {})):
            result = self.invoke()
        self.assertTrue(result['verified'])
        self.assertFalse(result['authorizing'])
        self.assertEqual(run.call_count, 2)
        for args in run.call_args_list:
            self.assertIn('--deny-self-hosted-runners', args.args[0])
            self.assertIn(self.signer, args.args[0])
            self.assertIn(v.WORKFLOW, args.args[0])
            self.assertTrue(args.kwargs['check'])

    def test_failed_attestation(self):
        with patch.object(v.subprocess, 'run', side_effect=subprocess.CalledProcessError(1, ['gh'])), patch.object(v, 'derive') as derive:
            with self.assertRaises(subprocess.CalledProcessError):
                self.invoke()
            derive.assert_not_called()

    def test_wrong_run(self):
        self.statement['predicate']['runDetails']['metadata']['invocationId'] = 'https://github.com/mad4bdigital-ai/WordPress/actions/runs/9/attempts/1'
        with patch.object(v.subprocess, 'run', return_value=self.response()), patch.object(v, 'derive') as derive:
            with self.assertRaises(ValueError):
                self.invoke()
            derive.assert_not_called()

    def test_wrong_subject(self):
        self.statement['subject'][0]['digest']['sha256'] = '0'*64
        with patch.object(v.subprocess, 'run', return_value=self.response()), patch.object(v, 'derive') as derive:
            with self.assertRaises(ValueError):
                self.invoke()
            derive.assert_not_called()

    def test_missing_bundle(self):
        (self.root / 'attestation-bundle.json').unlink()
        with patch.object(v.subprocess, 'run') as run:
            with self.assertRaises(ValueError):
                v.verify_archive(self.root, self.source, self.version, 1, 2, self.signer)
            run.assert_not_called()

    def test_different_statement_same_subject(self):
        self.sync_bundle()
        self.statement['predicate']['runDetails']['metadata']['invocationId'] = 'https://github.com/mad4bdigital-ai/WordPress/actions/runs/1/attempts/2'
        with patch.object(v.subprocess, 'run', return_value=self.response()), patch.object(v, 'derive') as derive:
            with self.assertRaises(ValueError):
                v.verify_archive(self.root, self.source, self.version, 1, 2, self.signer)
            derive.assert_not_called()


if __name__ == '__main__':
    unittest.main()
