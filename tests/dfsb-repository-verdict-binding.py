#!/usr/bin/env python3
"""Repository verdict binding regression; all data is synthetic."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools/dfsb-neutral'))
from bind_repository_verdict import bind, sha
from build_candidate import render_package


class BindingTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.slug = 'dynamic-filter-seo-bridge'
        src = self.root / 'wp-content/plugins' / self.slug
        src.mkdir(parents=True)
        main = b"<?php\n/**\n * Version: 0.4.20\n */\ndefine( 'DFSB_VERSION', '0.4.20' );\n"
        name = self.slug + '.php'
        (src/name).write_bytes(main)
        self.git('init','-q')
        self.git('add','.')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture')
        self.head = self.git('rev-parse','HEAD').decode().strip()
        self.tree = self.git('rev-parse','HEAD^{tree}').decode().strip()
        self.package = self.root / (self.slug+'-0.4.20.zip')
        data, _ = render_package({name:main},self.head,self.tree,release_review=True)
        self.package.write_bytes(data)
        self.verdict = self.root/'verdict.json'
        self.row = {'contract':'mad4b.repository-release-verdict.v1',
                    'source_commit_sha':self.head,
                    'owner_attestation_required_for_exact_head':False,
                    'repository_release_ready':True,
                    'repository_merge_gate_ready':True,
                    'repository_governance_ready':True,
                    'production_authorized':False,
                    'critical_check_count':1,
                    'critical_checks':{'fixture':{'status':'completed','conclusion':'success'}}}

    def git(self,*args):
        return subprocess.check_output(['git','-C',str(self.root),*args])

    def invoke(self,version='0.4.20'):
        self.verdict.write_text(json.dumps(self.row))
        return bind(self.root,self.package,self.verdict,self.head,version,1)

    def test_exact(self):
        result=self.invoke()
        self.assertEqual(result['archive_sha256'],sha(self.package.read_bytes()))
        self.assertEqual(result['repository_verdict_sha256'],sha(self.verdict.read_bytes()))
        self.assertFalse(result['authorizing'])
        self.assertTrue(result['review_only'])

    def test_wrong_source(self):
        self.row['source_commit_sha']='0'*40
        with self.assertRaises(ValueError):self.invoke()

    def test_unready(self):
        self.row['repository_release_ready']=False
        with self.assertRaises(ValueError):self.invoke()

    def test_pr_verdict(self):
        self.row['owner_attestation_required_for_exact_head']=True
        with self.assertRaises(ValueError):self.invoke()

    def test_failed_check(self):
        self.row['critical_checks']['fixture']['conclusion']='failure'
        with self.assertRaises(ValueError):self.invoke()

    def test_version(self):
        with self.assertRaises(ValueError):self.invoke('0.4.21')


class WorkflowScopeTests(unittest.TestCase):
    def test_push_uses_immutable_before(self):
        workflow = (Path(__file__).resolve().parents[1] / '.github/workflows/mad4b-release-verdict.yml').read_text()
        job = workflow.split('  attest-first-party-dfsb:', 1)[1]
        self.assertIn('PUSH_BASE_SHA: ${{ github.event.before }}', job)
        self.assertIn('git merge-base --is-ancestor "$PUSH_BASE_SHA" "$SOURCE_SHA"', job)
        self.assertIn('git diff --name-only "$PUSH_BASE_SHA" "$SOURCE_SHA"', job)
        self.assertNotIn('git diff --name-only "$BASE_SHA" "$SOURCE_SHA"', job)
        self.assertIn("github.event_name == 'push' && github.ref == 'refs/heads/master' && needs.verdict.result == 'success'", job)


if __name__ == '__main__':
    unittest.main()
