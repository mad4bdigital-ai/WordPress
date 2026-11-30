"""Source-only hook acceptance using a disposable registry and mocked authorities."""
import base64,json,shutil,tempfile,unittest
from pathlib import Path
from unittest import mock
import registry as r
import worker_adapter as w
ROOT=Path(__file__).resolve().parents[1]
OP='company.code.release.receipt.reconcile'
class ReadbackHook(unittest.TestCase):
    def test_candidate_pins_and_loader(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            m=json.loads((ROOT/'providers'/OP/'manifest.v2.CANDIDATE.json').read_text())
            for item in [m['handler'],m['verifier'],m['evidence'],*m['dependencies'],*m['hooks'].values()]:
                rel=item['path']; source=ROOT/rel.removeprefix('dynamic-operation-registry-v1/')
                p=root/rel;p.parent.mkdir(parents=True,exist_ok=True)
                shutil.copyfile(source,p);p.chmod(0o600)
            p=root/'manifest.json';p.write_text(json.dumps(m));p.chmod(0o600)
            pindex=root/'index.json';pindex.write_text(json.dumps({'contract':r.INDEX_CONTRACT,
                'installed_by_first_party':True,'independent_verifier_public_key_b64':base64.b64encode(b'a'*32).decode(),
                'providers':[{'manifest':'manifest.json','sha256':r.sha(p.read_bytes())}]}));pindex.chmod(0o600)
            idx=r.Registry(root)
            fn=r.load_provider_hook(idx,OP,'receipt_only_readback')
            self.assertTrue(callable(fn))
            self.assertFalse(idx.resolve(OP)['execution_enabled'])
            with self.assertRaisesRegex(r.RegistryDenied,'RECOVERY_CURRENT_312_REVIEW_REQUIRED'):
                fn(idx,{'operation_id':OP,'plan_sha256':'b'*64},{'plan_sha256':'b'*64})
            hook=root/m['hooks']['receipt_only_readback']['path']
            hook.write_text(hook.read_text()+'\n# drift\n')
            with self.assertRaisesRegex(r.RegistryDenied,'HOOK_SOURCE_DRIFT'):
                r.load_provider_hook(idx,OP,'receipt_only_readback')
    def test_review_requires_original_312_and_rejects_certification(self):
        candidate={'operation_id':OP,'job_id':'a'*32,'plan_sha256':'b'*64,'command_sha256':'c'*64}
        plan={'plan_sha256':'b'*64,'original_job_id':'d'*32}
        result={'contract':'mad4b.original306.receipt-only-evidence.v1','state':'RECEIPT_ONLY_POSTIMAGE_VERIFIED_PENDING_ORIGINAL_313',
            'job_id':candidate['job_id'],'plan_sha256':plan['plan_sha256'],'original_job_id':plan['original_job_id'],
            'original_313_certified':False,'production_mutation':False,'job_replayed':False,'authorizing':False,'reservation_created':False}
        with mock.patch.object(w,'select',return_value=candidate),mock.patch.object(w,'indexed_plans',return_value={'c'*64:{'plan':plan}}),mock.patch.object(w.registry,'load_provider_hook') as loader, mock.patch.object(w.admission,'fresh_original_312') as fresh,mock.patch.object(w.admission,'verify_claimed_312') as verified,mock.patch.object(w.os,'open') as reserve,mock.patch.object(w.subprocess,'run') as dispatch:
            hook=loader.return_value;hook.return_value=result
            verified.side_effect=r.RegistryDenied('ORIGINAL_312_DENIED')
            with self.assertRaisesRegex(r.RegistryDenied,'ORIGINAL_312_DENIED'):
                w.review_receipt_only_claimed(None,None,{}, {})
            hook.assert_not_called()
            verified.side_effect=None;verified.return_value={'verified_fixture':True}
            self.assertEqual(w.review_receipt_only_claimed(None,None,{}, {}),result)
            hook.return_value=dict(result,original_313_certified=True)
            with self.assertRaisesRegex(r.RegistryDenied,'RECEIPT_ONLY_HOOK_RESULT_INVALID'):
                w.review_receipt_only_claimed(None,None,{}, {})
            reserve.assert_not_called();dispatch.assert_not_called()
