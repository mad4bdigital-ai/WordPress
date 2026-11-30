"""No live authority, claim, reservation, or dispatch in these tests."""
import unittest
from unittest import mock
import worker_adapter as w
import registry as r
OP='company.code.release.receipt.reconcile'

class ReceiptOnlyGenericBoundary(unittest.TestCase):
    def test_indexed_recovery_never_preclaims_through_generic_lane(self):
        index=mock.Mock()
        with mock.patch.object(w,'indexed_plans',return_value={'a'*64:{'operation':OP,'plan':{}}}), \
             mock.patch.object(w.registry,'load_provider_hook') as hook:
            self.assertFalse(w.provider_preclaim(index,None,'b'*32,'a'*64))
            hook.assert_not_called()
            index.resolve.assert_not_called()

    def test_already_claimed_recovery_never_reserves_or_dispatches(self):
        with mock.patch.object(w.os,'geteuid',return_value=0), \
             mock.patch.object(w,'INSTALLED_REGISTRY',mock.Mock()), \
             mock.patch.object(w,'INSTALLED_PLANS',mock.Mock()), \
             mock.patch.object(w.registry,'Registry'), \
             mock.patch.object(w,'select',return_value={'operation_id':OP}), \
             mock.patch.object(w.admission,'fresh_original_312') as authority, \
             mock.patch.object(w.os,'open') as reserve, \
             mock.patch.object(w.subprocess,'run') as dispatch:
            with self.assertRaisesRegex(r.RegistryDenied,'RECEIPT_ONLY_SPECIALIZED_EXECUTOR_NOT_ENROLLED'):
                w.execute_claimed({}, {})
            authority.assert_not_called()
            reserve.assert_not_called()
            dispatch.assert_not_called()

    def test_other_provider_still_uses_original_preclaim_hook(self):
        op='fixture.future.operation'
        index=mock.Mock()
        with mock.patch.object(w,'indexed_plans',return_value={'a'*64:{'operation':op,'plan':{}}}), \
             mock.patch.object(w.registry,'load_provider_hook') as hook:
            hook.return_value.return_value={'contract':'mad4b.original306.dynamic-provider-preclaim.v1',
                'state':'REGISTERED_PROVIDER_ORIGINAL_305_EXACT_SIGNED_PRECLAIM',
                'operation_id':op,'job_id':'b'*32,'command_sha256':'a'*64,
                'original_313_finalizer_enrolled':True,'provider_release_grant_verified':True,
                'new_grant_issued':False,'new_job_issued':False,'original_313_certified':False}
            self.assertTrue(w.provider_preclaim(index,None,'b'*32,'a'*64))
            hook.assert_called_once()
