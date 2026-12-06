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

    def test_valid_grant_uses_isolated_helper_and_exact_approval(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);job='a'*32;digest='b'*64
            helper=root/'grant.py';helper.write_text('# mock helper\n')
            grants=root/'grants';grants.mkdir();(grants/(job+'.json')).write_text('{}')
            plans=root/'plans';plans.mkdir();release=root/'release';release.mkdir()
            run=Mock(return_value=types.SimpleNamespace(returncode=0,
                stdout=json.dumps({'approved':True})))
            grant=isolated('dynamic_release_grant_ready',{
                'HEX32':re.compile('^[a-f0-9]{32}$'),'re':re,'ROOT':root,
                'DYNAMIC_RELEASE_GRANTS':grants,'DYNAMIC_RELEASE_PLANS':release,
                'DYNAMIC_GRANT_HELPER':helper,'DYNAMIC_REGISTRY_ROOT':root,
                'DYNAMIC_SWAP_LOCK':root/'lock','DYNAMIC_PLAN_STORE':plans,
                'subprocess':types.SimpleNamespace(run=run),'sys':sys,'json':json})
            self.assertTrue(grant(job,digest))
            run.assert_called_once()
            self.assertEqual(run.call_args.args[0][-2:],[job,digest])
            self.assertEqual(run.call_args.args[0][1:3],['-I','-B'])
            run.reset_mock()
            run.return_value=types.SimpleNamespace(returncode=0,stdout=json.dumps({'approved':True,'extra':1}))
            self.assertFalse(grant(job,digest))
            run.assert_called_once()

    def test_valid_execution_returns_only_uncertified_pending_result(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);job='a'*32
            helper=root/'executor.py';helper.write_text('# mock helper\n')
            row={'state':'HOST_EXECUTED_PENDING_INDEPENDENT_ORIGINAL_313',
                 'original_313_certified':False,'job_id':job}
            run=Mock(return_value=types.SimpleNamespace(returncode=0,stdout=json.dumps(row)))
            execute=isolated('dynamic_execute_original_claimed',{
                'HEX32':re.compile('^[a-f0-9]{32}$'),
                'DYNAMIC_EXECUTION_HELPER':helper,'DYNAMIC_REGISTRY_ROOT':root,
                'DYNAMIC_SWAP_LOCK':root/'lock',
                'cli_json':lambda *a,**kw:{'job':{'job_id':job},'claim':{'job_id':job}},
                'subprocess':types.SimpleNamespace(run=run),'sys':sys,'json':json})
            self.assertEqual(execute(job,1),row)
            self.assertEqual(json.loads(run.call_args.kwargs['input'])['job']['origin'],None)
            run.reset_mock()
            run.return_value=types.SimpleNamespace(returncode=0,stdout=json.dumps({**row,'original_313_certified':True}))
            with self.assertRaisesRegex(RuntimeError,'UNCERTAIN_RECONCILE_RECEIPT'):
                execute(job,1)
            run.assert_called_once()

    def test_grant_helper_failure_and_timeout_fail_closed(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);job='a'*32;digest='b'*64
            helper=root/'grant.py';helper.write_text('# helper\n')
            grants=root/'grants';grants.mkdir();(grants/(job+'.json')).write_text('{}')
            run=Mock(return_value=types.SimpleNamespace(returncode=2,stdout=''))
            grant=isolated('dynamic_release_grant_ready',{
                'HEX32':re.compile('^[a-f0-9]{32}$'),'re':re,'ROOT':root,
                'DYNAMIC_RELEASE_GRANTS':grants,'DYNAMIC_RELEASE_PLANS':root,
                'DYNAMIC_GRANT_HELPER':helper,'DYNAMIC_REGISTRY_ROOT':root,
                'DYNAMIC_SWAP_LOCK':root/'lock','DYNAMIC_PLAN_STORE':root,
                'subprocess':types.SimpleNamespace(run=run),'sys':sys,'json':json,
                'safe_capability_error':lambda e:type(e).__name__})
            self.assertFalse(grant(job,digest))
            self.assertEqual(run.call_count,1)
            self.assertEqual(run.call_args.kwargs['timeout'],30)
            run.reset_mock()
            run.side_effect=TimeoutError('simulated helper timeout')
            self.assertFalse(grant(job,digest))
            run.assert_called_once()

    def test_malformed_execution_output_requires_receipt_reconciliation(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);job='a'*32
            helper=root/'executor.py';helper.write_text('# mock helper\n')
            run=Mock()
            execute=isolated('dynamic_execute_original_claimed',{
                'HEX32':re.compile('^[a-f0-9]{32}$'),
                'DYNAMIC_EXECUTION_HELPER':helper,'DYNAMIC_REGISTRY_ROOT':root,
                'DYNAMIC_SWAP_LOCK':root/'lock',
                'cli_json':lambda *a,**kw:{'job':{'job_id':job},'claim':{'job_id':job}},
                'subprocess':types.SimpleNamespace(run=run),'sys':sys,'json':json})
            for output in ('not-json','[]','{}'):
                with self.subTest(output=output):
                    run.reset_mock()
                    run.return_value=types.SimpleNamespace(returncode=0,stdout=output)
                    with self.assertRaisesRegex(RuntimeError,'UNCERTAIN_RECONCILE_RECEIPT'):
                        execute(job,1)
                    run.assert_called_once()

    def test_execution_timeout_propagates_without_retry(self):
        with tempfile.TemporaryDirectory() as td:
            root=Path(td);job='a'*32
            helper=root/'executor.py';helper.write_text('# helper\n')
            run=Mock(side_effect=__import__('subprocess').TimeoutExpired('helper',320))
            execute=isolated('dynamic_execute_original_claimed',{
                'HEX32':re.compile('^[a-f0-9]{32}$'),
                'DYNAMIC_EXECUTION_HELPER':helper,'DYNAMIC_REGISTRY_ROOT':root,
                'DYNAMIC_SWAP_LOCK':root/'lock',
                'cli_json':lambda *a,**kw:{'job':{'job_id':job},'claim':{'job_id':job}},
                'subprocess':types.SimpleNamespace(run=run,TimeoutExpired=__import__('subprocess').TimeoutExpired),'sys':sys,'json':json})
            with self.assertRaisesRegex(RuntimeError,'UNCERTAIN_RECONCILE_RECEIPT'):execute(job,1)
            run.assert_called_once()
            self.assertEqual(run.call_args.kwargs['timeout'],320)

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
