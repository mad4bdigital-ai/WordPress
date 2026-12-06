"""Isolated negative behavior of the actual fenced candidate functions."""
import ast
import json
from pathlib import Path
import re
import sys
import tempfile
import types
import unittest
from unittest.mock import Mock

SOURCE=Path(__file__).resolve().parents[1]/'integrations'/'claimed-job-worker-private-v5-hostreadiness.py'


def isolated(name,env):
    tree=ast.parse(SOURCE.read_bytes())
    fn=next(n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name==name)
    namespace=dict(env)
    exec(compile(ast.Module(body=[fn],type_ignores=[]),str(SOURCE),'exec'),namespace)
    return namespace[name]


class FencedWorkerBehaviorTests(unittest.TestCase):
    def test_invalid_grant_identity_never_invokes_subprocess(self):
        run=Mock(side_effect=AssertionError('subprocess must not run'))
        grant=isolated('dynamic_release_grant_ready',{
            'HEX32':re.compile('^[a-f0-9]{32}$'),'re':re,
            'subprocess':types.SimpleNamespace(run=run)})
        self.assertFalse(grant('invalid','a'*64))
        self.assertFalse(grant('a'*32,'invalid'))
        run.assert_not_called()

    def test_invalid_claim_identity_never_reads_original(self):
        read=Mock(side_effect=AssertionError('original read must not run'))
        execute=isolated('dynamic_execute_original_claimed',{
            'HEX32':re.compile('^[a-f0-9]{32}$'),'cli_json':read})
        with self.assertRaisesRegex(RuntimeError,'DYNAMIC_JOB_ID_INVALID'):
            execute('invalid',1)
        read.assert_not_called()

    def test_missing_claim_rejects_before_execution_helper(self):
        with tempfile.TemporaryDirectory() as td:
            helper=Path(td)/'helper.py';helper.write_text('# mock helper\n')
            run=Mock(side_effect=AssertionError('execution helper must not run'))
            execute=isolated('dynamic_execute_original_claimed',{
                'HEX32':re.compile('^[a-f0-9]{32}$'),
                'DYNAMIC_EXECUTION_HELPER':helper,
                'cli_json':lambda *a,**kw:{'job':{},'claim':{}},
                'subprocess':types.SimpleNamespace(run=run)})
            with self.assertRaisesRegex(RuntimeError,'DYNAMIC_ORIGINAL_CLAIM_SCOPE_MISMATCH'):
                execute('a'*32,1)
            run.assert_not_called()

    def test_execution_helper_uncertainty_never_retries(self):
        with tempfile.TemporaryDirectory() as td:
            helper=Path(td)/'helper.py';helper.write_text('# mock helper\n')
            job='a'*32
            run=Mock(return_value=types.SimpleNamespace(returncode=1,stdout=''))
            execute=isolated('dynamic_execute_original_claimed',{
                'HEX32':re.compile('^[a-f0-9]{32}$'),
                'DYNAMIC_EXECUTION_HELPER':helper,
                'DYNAMIC_REGISTRY_ROOT':Path(td),'DYNAMIC_SWAP_LOCK':Path(td)/'lock',
                'cli_json':lambda *a,**kw:{'job':{'job_id':job},'claim':{'job_id':job}},
                'subprocess':types.SimpleNamespace(run=run),
                'sys':sys,'json':json})
            with self.assertRaisesRegex(RuntimeError,'UNCERTAIN_RECONCILE_RECEIPT'):
                execute(job,1)
            run.assert_called_once()
            self.assertEqual(run.call_args.kwargs['timeout'],320)
            self.assertIn('-B',run.call_args.args[0])


if __name__=='__main__':unittest.main()
