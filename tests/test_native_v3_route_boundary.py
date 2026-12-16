import contextlib, io, json, sys, unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ops/native-v3-registrar'))
import root_intake as r
import owner_site_runtime as runtime
class RouteBoundary(unittest.TestCase):
    def test_retired_device_prepare_not_exposed(self):
        with patch.object(sys,'argv',['root_intake','prepare']),patch.object(r,'firstparty_pins') as pins,contextlib.redirect_stderr(io.StringIO()):
            with self.assertRaises(SystemExit) as e:r.main()
            self.assertEqual(e.exception.code,2)
            pins.assert_not_called()
    def test_legacy_device_cli_cannot_generate_or_request_key(self):
        import owner_signer_enrollment as old
        for action in ('init','export-proof','sign-registration'):
            out=io.StringIO()
            with patch.object(sys,'argv',['owner_signer_enrollment',action]),patch.object(old,'getpass') as prompt,patch.object(old,'write_new') as write,patch.object(old.Ed25519PrivateKey,'generate') as key,contextlib.redirect_stdout(out):
                with self.assertRaises(SystemExit) as e:old.main()
                self.assertEqual(e.exception.code,3)
                prompt.assert_not_called();write.assert_not_called();key.assert_not_called()
            row=json.loads(out.getvalue())
            self.assertEqual(row['state'],'OWNER_DEVICE_ENROLLMENT_RETIRED')
            self.assertFalse(row['authorization_conferred'])
            self.assertFalse(row['tenant_grants_created'])
    def test_qualification_independent_of_owner_enrollment(self):
        uuid='49c562d1-8f2f-456f-b454-26816c6ba4cb'
        target='sample-company:production'
        out=io.StringIO()
        with patch.object(sys,'argv',['root_intake','qualify-site','--target',target,'--site-uuid',uuid]),patch.object(r,'firstparty_pins',return_value={}),patch.object(r,'load_history',return_value=[]),patch.object(r,'destination',return_value={'provider':'fixture','binding_fingerprint':'a'*64}),patch.object(r,'register') as register,patch.object(r,'register_binding') as bind,contextlib.redirect_stdout(out):
            r.main()
            register.assert_not_called();bind.assert_not_called()
        row=json.loads(out.getvalue())
        self.assertEqual(row['state'],'SITE_ROUTE_VERIFIED')
        self.assertFalse(row['owner_account_binding_verified'])
        self.assertFalse(row['authorization_conferred'])
        self.assertFalse(row['wordpress_changed'])
    def test_root_blob_rejects_nonprivate(self):
        import tempfile,os
        with tempfile.TemporaryDirectory() as d:
            p=Path(d)/'fixture';p.write_text('{}');p.chmod(0o644)
            with self.assertRaisesRegex(Exception,'FIRSTPARTY_ROOT_SOURCE_NOT_PRIVATE'):r.root_blob(p)
    def test_bootstrap_prepare_distinguishes_missing_and_nonprivate_proof(self):
        import tempfile
        with tempfile.TemporaryDirectory() as d:
            intake=Path(d)/'provider-registration.json'
            proof=intake.parent/'owner-device-proof.json'
            with patch.object(sys,'argv',['root_intake','bootstrap-prepare']),patch.object(r,'firstparty_pins',return_value={}),patch.object(r,'load_history',return_value=[]),patch.object(r,'INTAKE',intake),patch.object(r,'prepare_owner_registration') as prepare,patch.object(r,'register') as register:
                with self.assertRaisesRegex(ValueError,'OWNER_DEVICE_PROOF_MISSING'):
                    r.main()
                proof.write_text('{}');proof.chmod(0o644)
                with self.assertRaisesRegex(ValueError,'FIRSTPARTY_ROOT_SOURCE_NOT_PRIVATE'):
                    r.main()
                prepare.assert_not_called();register.assert_not_called()
    def test_adaptive_read_adapter_exact_destination(self):
        from types import SimpleNamespace
        from unittest.mock import Mock
        uuid='49c562d1-8f2f-456f-b454-26816c6ba4cb'
        target='sample-company:production'
        dest={'site_uuid':uuid,'company_id':'sample-company','environment':'production'}
        fake=SimpleNamespace(enable_adaptive_timing=Mock(),plan=Mock(return_value={'destination':dest}))
        with patch.dict(sys.modules,{'resolver':fake}),patch.object(sys,'path',list(sys.path)):
            self.assertEqual(runtime.destination(target,uuid),dest)
            fake.enable_adaptive_timing.assert_called_once()
            fake.plan.assert_called_once_with(target,'site.code.atomic.install',site_uuid=uuid)
            fake.plan.return_value={'destination':dict(dest,environment='staging')}
            with self.assertRaisesRegex(Exception,'OWNER_SITE_SCOPE_MISMATCH'):runtime.destination(target,uuid)
    def test_bootstrap_handoff_reuses_local_request_without_authority(self):
        uuid='e5e64bca-ed62-48d2-b2b3-dff693cd702a'
        dest={'company_id':'tours-central','environment':'staging','site_uuid':uuid,'canonical_origin':'https://tours.dev.mad4b.com','binding_fingerprint':'a'*64}
        request={'contract':'mad4b.central-bootstrap-request.v1','operation':'owner.identity.enroll','company':'mad4b-central','environment':'staging','site_uuid':uuid,'request_id':'1bd4c09666041a6ed01f03805cbf3a4812ad5c468aae496750f6926791618904'}
        observed={'origin':dest['canonical_origin'],'environment':'staging','site_uuid':uuid,'request':request}
        owner={'state':'OWNER_NOT_REGISTERED'}
        result=r.bootstrap_handoff(dest,observed,owner,None,{},False)
        self.assertEqual(result['state'],'LOCAL_REQUEST_OBSERVED_ISSUER_RESPONSE_REQUIRED')
        self.assertFalse(result['repeat_local_request_required'])
        for key in ('authorization_conferred','issuer_delivery_performed','issuer_receipt_verified','registration_written','job_dispatched'):
            self.assertFalse(result[key])
        with self.assertRaisesRegex(ValueError,'LOCAL_REQUEST_MISMATCH'):
            r.bootstrap_handoff(dest,dict(observed,request=dict(request,request_id='b'*64)),owner,None,{},False)
        with self.assertRaisesRegex(ValueError,'SITE_MISMATCH'):
            r.bootstrap_handoff(dest,dict(observed,environment='production'),owner,None,{},False)
        with self.assertRaisesRegex(ValueError,'ACTIVE_GENESIS_REQUIRED'):
            r.bootstrap_handoff(dest,observed,owner,None,{},True,{})
        out=io.StringIO()
        with patch.object(sys,'argv',['root_intake','bootstrap-handoff']),patch.object(r,'firstparty_pins',return_value={}),patch.object(r,'load_history',return_value=[]),patch.object(r,'destination',return_value=dest),patch.object(r,'bootstrap_request_readback',return_value=observed),patch.object(r,'INTAKE',Path('/nonexistent-fixture-intake')),patch.object(r,'register') as register,contextlib.redirect_stdout(out):
            r.main();register.assert_not_called()
        self.assertEqual(json.loads(out.getvalue())['request_id'],request['request_id'])
    def test_persistent_remote_catalog_and_verification_boundary(self):
        target='sample-company:production'
        uuid='49c562d1-8f2f-456f-b454-26816c6ba4cb'
        dest={'company_id':'sample-company','environment':'production','site_uuid':uuid,'binding_fingerprint':'a'*64}
        out=io.StringIO()
        with patch.object(sys,'argv',['root_intake','intent-catalog']),patch.object(r,'firstparty_pins',return_value={}),patch.object(r,'load_history',return_value=[]),contextlib.redirect_stdout(out):
            r.main()
        catalog=json.loads(out.getvalue())
        self.assertEqual(len(catalog['persistent_registration']),2)
        for item in catalog['persistent_registration']:
            self.assertFalse(item['authorization_conferred'])
            self.assertFalse(item['standing_grant_verified'])
        for operation in ('authority.persistent.activate','authority.persistent.revoke'):
            argv=['root_intake','verify-intent','--target',target,'--site-uuid',uuid,
                  '--operation',operation,'--review-digest','b'*64,'--receipt-sha256','c'*64]
            with patch.object(sys,'argv',argv),patch.object(r,'firstparty_pins',return_value={}),patch.object(r,'load_history',return_value=[]),patch.object(r,'destination',return_value=dest),patch.object(r,'original_intent_readback') as readback,patch.object(r,'register_binding') as register:
                with self.assertRaisesRegex(ValueError,'CENTRAL_DELEGATION_RECEIPT_PROVIDER_UNAVAILABLE'):
                    r.main()
                readback.assert_not_called()
                register.assert_not_called()
if __name__=='__main__':unittest.main()
