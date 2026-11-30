"""Hermetic negative boundary checks on the exact observed Worker source.

Load only the preclaim function AST, never the archived module or its main.
No installed registry, credentials, WP-CLI, or real job records are used.
"""
import ast
import hashlib
import json
from pathlib import Path
import re
import sys
import tempfile
import types
import unittest
from unittest import mock

ROOT=Path(__file__).resolve().parents[1]
REVIEW=ROOT/'review/original-execution-source-20261124'


class ObservedWorkerPreclaimBoundary(unittest.TestCase):
    def setUp(self):
        manifest=json.loads((REVIEW/'MANIFEST.json').read_text())
        row=next(x for x in manifest['observed_sources']
                 if x['component']=='313_worker_preclaim')
        raw=(ROOT/row['live_review_path']).read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),row['live_sha256'])
        node=next(n for n in ast.parse(raw).body if isinstance(n,ast.FunctionDef)
                  and n.name=='dynamic_release_grant_ready')
        tmp=tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root=Path(tmp.name)
        self.job='a'*32
        self.digest='b'*64
        self.index=mock.Mock()
        self.adapter=types.ModuleType('worker_adapter')
        self.adapter.indexed_plans=mock.Mock(return_value={})
        self.provider=mock.Mock(return_value=(self.index,None,None))
        self.legacy=mock.Mock(return_value=False)
        self.scope={'ROOT':self.root,'DYNAMIC_PLAN_STORE':self.root/'plans',
                    'HEX32':re.compile('^[a-f0-9]{32}$'),'re':re,'sys':sys,
                    'dynamic_provider_registry':self.provider,
                    'company_code_release_grant_ready_legacy':self.legacy,
                    'safe_capability_error':lambda exc:type(exc).__name__}
        exec(compile(ast.Module(body=[node],type_ignores=[]),
                     'observed-preclaim-only','exec'),self.scope)
        self.check=self.scope[node.name]
        patch=mock.patch.dict(sys.modules,{'worker_adapter':self.adapter})
        patch.start()
        self.addCleanup(patch.stop)

    def test_invalid_reference_denied_before_registry(self):
        self.assertFalse(self.check('invalid',self.digest))
        self.assertFalse(self.check(self.job,'invalid'))
        self.provider.assert_not_called()

    def test_reserved_or_receipted_job_denied_before_registry(self):
        for directory,suffix in [('reserved','.reserved'),('receipts','.json')]:
            with self.subTest(directory=directory):
                path=self.root/directory/(self.job+suffix)
                path.parent.mkdir()
                path.write_text('fixture only')
                self.assertFalse(self.check(self.job,self.digest))
                path.unlink()
        self.provider.assert_not_called()

    def test_missing_registry_or_plan_denied(self):
        self.provider.return_value=None
        self.assertFalse(self.check(self.job,self.digest))
        self.adapter.indexed_plans.assert_not_called()
        self.provider.return_value=(self.index,None,None)
        self.assertFalse(self.check(self.job,self.digest))
        self.index.resolve.assert_not_called()

    def test_non_generic_operations_never_fall_back_to_legacy(self):
        for operation in ('company.code.release.receipt.reconcile',
                          'company.host-authority.anchor.issue',
                          'company.host-authority.anchor.revoke',
                          'host.source.release','database.backup.capture',
                          'fixture.future.operation'):
            with self.subTest(operation=operation):
                self.adapter.indexed_plans.return_value={
                    self.digest:{'operation':operation,'plan':{}}}
                self.assertFalse(self.check(self.job,self.digest))
        self.legacy.assert_not_called()
        self.index.resolve.assert_not_called()

    def test_existing_code_release_still_requires_its_original_check(self):
        self.adapter.indexed_plans.return_value={
            self.digest:{'operation':'company.code.release','plan':{}}}
        self.assertFalse(self.check(self.job,self.digest))
        self.legacy.assert_called_once_with(self.job,self.digest)

    def test_missing_license_source_pin_denied(self):
        self.adapter.indexed_plans.return_value={
            self.digest:{'operation':'plugin.license.activate','plan':{}}}
        self.index.resolve.return_value={'dependencies':[]}
        self.assertFalse(self.check(self.job,self.digest))
        self.legacy.assert_not_called()


if __name__=='__main__':
    unittest.main(verbosity=2)
