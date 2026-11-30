#!/usr/bin/env python3
"""Hermetic source contract guard, not a live deployment or 305/313 attestation."""
import ast
import pathlib
import subprocess
import sys
import unittest

ROOT = pathlib.Path(__file__).resolve().parent
CORE = ROOT / "company-unified-operation-policy.py"
RESOLVER = ROOT / "universal-runtime" / "resolver.py"

class UnifiedPolicySourceTests(unittest.TestCase):
    def test_projection_selftest(self):
        completed = subprocess.run(
            [sys.executable, str(CORE), "selftest"], capture_output=True, text=True,
            timeout=15, check=False)
        self.assertEqual(completed.returncode, 0, completed.stderr)
        self.assertIn('"tests": 10', completed.stdout)

    def test_source_functions_present(self):
        source = RESOLVER.read_text()
        functions = {n.name for n in ast.parse(source).body if isinstance(n, ast.FunctionDef)}
        self.assertTrue({"inspect_registered_release_readback", "inspect_authority",
                         "inventory", "show_status"}.issubset(functions))
        self.assertNotIn('target=="egypt-tour-gates:staging"', source)

    def test_transport_is_not_authorization(self):
        source = RESOLVER.read_text()
        self.assertIn('"native_write_granted_by_observer":False', source)
        self.assertIn('"original_core_operation_authority_separate":True', source)
        projection = CORE.read_text()
        self.assertIn("'native_execution_granted_by_legacy':False", projection)
        self.assertIn("'original_authority':'live_mad4b_company_execution_resolver'", projection)

    def test_no_grant_creating_source_contract(self):
        projection = CORE.read_text()
        self.assertIn("'grants_created':False", projection)
        self.assertIn("'operations_executed':False", projection)
        self.assertIn("'production_mutated':False", projection)


class IndependentProviderProjectionTests(unittest.TestCase):
    def test_unavailable_host_authority_does_not_erase_original_wp_plan(self):
        import importlib.util
        spec=importlib.util.spec_from_file_location('policy',CORE)
        m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
        site={'company':'sample','environment':'production','site_uuid':'a'*8+'-aaaa-aaaa-aaaa-'+'a'*12,'canonical_origin':'https://example.test'}
        site['original_operations']={op:dict(site,state='READY_FOR_EXACT_NATIVE_WRITE',selected_channel='native_company_wordpress_write',execution_allowed=True,remote_write_permitted=True,readback_required=True) for op in m.OPERATIONS}
        plans={'target_count':1,'targets':[site]}
        legacy={'contract':'mad4b.universal-runtime-reconciler.v1','authority_model':'identity_proof_plus_capability_specific_provider_authority','scopes':{}}
        result=m.project(plans,None,legacy)
        row=result['targets'][0]
        self.assertIsNone(row['original_305_native_ssh_active_pair_present'])
        self.assertTrue(row['operations']['plugin.install']['eligible_for_native_wordpress_operation'])
        self.assertFalse(row['operations']['plugin.install']['independent_operation_apply_verified'])
        self.assertFalse(result['grants_created'])
        site['original_operations']['plugin.install']['execution_allowed']=False
        self.assertFalse(m.project(plans,None,legacy)['targets'][0]['operations']['plugin.install']['eligible_for_native_wordpress_operation'])
        with self.assertRaises(RuntimeError):m.project(plans,{'target_count':0,'targets':[]},legacy)


class SubmissionStageProjectionTests(unittest.TestCase):
    def setUp(self):
        import importlib.util
        spec=importlib.util.spec_from_file_location('policy_submission',CORE)
        self.m=importlib.util.module_from_spec(spec);spec.loader.exec_module(self.m)
        self.site={'company':'sample','environment':'staging',
                   'site_uuid':'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
                   'canonical_origin':'https://sample.test'}
        self.plan=dict(self.site,contract='mad4b.company.execution-plan.v1',
            company_id='sample',intent='plugin.install',
            state='READY_FOR_EXACT_NATIVE_JOB_SUBMISSION',
            native_job_submission_ready=True,
            selected_submission_channel='original_native_wpcli_305_312_313',
            submission_blockers=[],execution_blockers=['postcondition_required'],
            execution_allowed=False,remote_write_permitted=False,readback_required=True,
            original_305_313_submission_is_execution_authority=False)

    def test_original_submission_stage_not_general_authority_failure(self):
        result=self.m.operation_decision('plugin.install',self.site,self.plan)
        self.assertEqual(result['state'],'ORIGINAL_JOB_SUBMISSION_PREFLIGHT_READY')
        self.assertTrue(result['original_job_submission_preflight_ready'])
        self.assertFalse(result['eligible_for_native_wordpress_operation'])
        self.assertFalse(result['submission_is_execution_authority'])
        self.assertFalse(result['independent_operation_apply_verified'])
        self.assertEqual(result['execution_blockers'],['postcondition_required'])

    def test_wrong_scope_and_incomplete_submission_remain_pending(self):
        for key,value in [('company_id','other'),('intent','content.write'),
            ('environment','production'),('site_uuid','b'*36),
            ('canonical_origin','https://foreign.test'),('contract','unknown'),
            ('native_job_submission_ready',False),('selected_submission_channel','ssh'),
            ('submission_blockers',['missing_grant']),('readback_required',False),
            ('original_305_313_submission_is_execution_authority',True)]:
            with self.subTest(key=key):
                result=self.m.operation_decision('plugin.install',self.site,dict(self.plan,**{key:value}))
                self.assertFalse(result['original_job_submission_preflight_ready'])
                self.assertFalse(result['eligible_for_native_wordpress_operation'])

    def test_submission_never_promoted_by_missing_flags(self):
        for key in ['submission_blockers','execution_allowed','remote_write_permitted',
                    'original_305_313_submission_is_execution_authority']:
            with self.subTest(key=key):
                p=dict(self.plan);del p[key]
                result=self.m.operation_decision('plugin.install',self.site,p)
                self.assertFalse(result['original_job_submission_preflight_ready'])


if __name__ == "__main__":
    unittest.main()
