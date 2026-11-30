"""Observer-only boundary tests; original provider is never replaced."""
import importlib.util,json,tempfile,unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch,Mock
ROOT=Path(__file__).resolve().parents[1]
def load(name,rel):
    spec=importlib.util.spec_from_file_location(name,ROOT/rel)
    mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod);return mod
a=load('historical_observer','scripts/audit_original313_signed_historical_code_release.py')
e=load('release_evidence','ops/central-execution-coordinator/company-reconcile/company-operation-release-evidence-v1.py')
class NativeDenied(Exception):pass
class Boundary(unittest.TestCase):
    def test_native_refusal_not_replaced_by_source_readback(self):
        plan={'contract':'fixture-plan','plan_sha256':'a'*64}
        original=SimpleNamespace(PLAN_CONTRACT='fixture-plan',Denied=NativeDenied,
            trusted_config=Mock(return_value={}),confirm_plan=Mock(side_effect=NativeDenied('CAPABILITY_OWNER_STATE_DRIFT')))
        with patch.object(a,'load_module',return_value=original),patch.object(a,'file_json',return_value=plan),patch.object(a,'observe_canonical_plan_source',return_value={'source_objects_verified':True,'authorizing':False}):
            with self.assertRaisesRegex(a.Denied,'CAPABILITY_OWNER_STATE_DRIFT'):
                a.evaluate(job='b'*32,plan_sha='a'*64,plan_file=Path('/fixture'),grant_file=Path('/fixture'),receipt_file=Path('/fixture'),reservation_file=Path('/fixture'),finish_file=Path('/fixture'))
        original.confirm_plan.assert_called_once_with(plan,{},expect_preimage=False)
    def test_canonical_source_refusal_stops_native_verifier(self):
        plan={'contract':'fixture-plan','plan_sha256':'a'*64}
        original=SimpleNamespace(PLAN_CONTRACT='fixture-plan',trusted_config=Mock(return_value={}),confirm_plan=Mock())
        with patch.object(a,'load_module',return_value=original),patch.object(a,'file_json',return_value=plan),patch.object(a,'observe_canonical_plan_source',side_effect=a.Denied('CANONICAL_PLAN_SOURCE_UNVERIFIED')):
            with self.assertRaisesRegex(a.Denied,'CANONICAL_PLAN_SOURCE_UNVERIFIED'):
                a.evaluate(job='b'*32,plan_sha='a'*64,plan_file=Path('/fixture'),grant_file=Path('/fixture'),receipt_file=Path('/fixture'),reservation_file=Path('/fixture'),finish_file=Path('/fixture'))
        original.confirm_plan.assert_not_called()
    def test_latest_source_proof_does_not_certify_job(self):
        with tempfile.TemporaryDirectory() as d:
            path=Path(d)/('a'*64+'.json')
            plan={'company':e.COMPANY,'environment':e.ENV,'site_uuid':e.UUID}
            path.write_text(json.dumps(plan));path.chmod(0o600)
            proof={'source_objects_verified':True,'authorizing':False,'grant_verified':False,'release_certified':False}
            with patch.object(e,'PLANS',Path(d)),patch.object(e,'observe_canonical_plan_source',return_value=proof),patch.object(e,'exact_certified',side_effect=e.Unverified('SIGNED_APPLY_JOB_NOT_FOUND')):
                out=e.current()
            self.assertEqual(out['reason'],'SIGNED_APPLY_JOB_NOT_FOUND')
            self.assertEqual(out['canonical_source_observation'],proof)
            self.assertFalse(out['certified']);self.assertFalse(out['general_write_certified'])
    def test_source_error_never_becomes_certification(self):
        with tempfile.TemporaryDirectory() as d:
            path=Path(d)/('a'*64+'.json')
            path.write_text(json.dumps({'company':e.COMPANY,'environment':e.ENV,'site_uuid':e.UUID}));path.chmod(0o600)
            with patch.object(e,'PLANS',Path(d)),patch.object(e,'observe_canonical_plan_source',side_effect=e.Unverified('CANONICAL_PLAN_SOURCE_UNVERIFIED')),patch.object(e,'exact_certified') as native:
                result=e.current()
            native.assert_not_called();self.assertFalse(result['certified'])
            self.assertEqual(result['reason'],'CANONICAL_PLAN_SOURCE_UNVERIFIED')
if __name__=='__main__':unittest.main()
