import importlib.util,json,subprocess,tempfile,time,unittest
from pathlib import Path
from unittest.mock import patch,Mock
spec=importlib.util.spec_from_file_location('candidate',Path(__file__).with_name('original305_readiness_supervisor_v8.CANDIDATE.py'))
s=importlib.util.module_from_spec(spec);spec.loader.exec_module(s)

class RootOwnedFixture:
    """Exercise root-only hold checks on an unprivileged CI runner."""
    def __init__(self, path): self.path=path
    def __fspath__(self): return str(self.path)
    def __getattr__(self, name): return getattr(self.path,name)
    def stat(self):
        from types import SimpleNamespace
        value=self.path.stat()
        return SimpleNamespace(st_uid=0,st_mode=value.st_mode)

class EvidenceCandidate(unittest.TestCase):
    def test_marker_records_exact_safe_detail_without_overwrite(self):
        with tempfile.TemporaryDirectory() as tmp:
            base=Path(tmp);base.chmod(0o700);hold=base/'hold.json'
            with patch.object(s,'BASE',RootOwnedFixture(base)),patch.object(s,'HOLD',hold),patch.object(s.os,'fchown')::
                kwargs=dict(started=int(time.time()),issuer_sha256='a'*64,registry_sha256='b'*64)
                s.sticky_hold('ISSUER_SIGNED_RESULT_UNCONFIRMED',detail_code='ORIGINAL305_SIGNED_POSTWRITE_ROOT_READBACK_UNCONFIRMED',**kwargs)
                raw=hold.read_bytes();v=json.loads(raw)
                self.assertEqual(v['detail_code'],'ORIGINAL305_SIGNED_POSTWRITE_ROOT_READBACK_UNCONFIRMED')
                self.assertEqual(v['issuer_sha256'],'a'*64)
                self.assertFalse(v['automatic_retry_allowed'])
                s.sticky_hold('ISSUER_RESULT_INVALID',**kwargs)
                self.assertEqual(hold.read_bytes(),raw)
    def test_existing_hold_still_blocks(self):
        with patch.object(s,'HOLD') as hold,patch.object(s,'file_read',return_value=b'{}'):
            hold.exists.return_value=True
            runner=Mock()
            _,rc=s.dispatch(runner=runner)
            self.assertEqual(rc,5);runner.assert_not_called()
    def test_ambiguous_result_records_only_safe_detail(self):
        result=subprocess.CompletedProcess([],5,json.dumps({'state':'ORIGINAL_BROKER_WRITE_RESULT_UNCONFIRMED',
                            'error_code':'ORIGINAL305_SIGNED_POSTWRITE_ROOT_READBACK_UNCONFIRMED'}),'')
        with patch.object(s,'HOLD') as h,patch.object(s,'pinned_issuer',return_value=Path('/fixture')),\
             patch.object(s,'file_read',return_value=b'fixture'),patch.object(s,'independent_signed_lease_since',return_value=False),\
             patch.object(s,'time') as clock,patch.object(s,'sticky_hold') as hold:
            h.exists.return_value=False;clock.time.return_value=100
            runner=Mock(return_value=result)
            _,rc=s.dispatch(runner=runner)
            self.assertEqual(rc,5);runner.assert_called_once()
            self.assertEqual(hold.call_args.kwargs['detail_code'],'ORIGINAL305_SIGNED_POSTWRITE_ROOT_READBACK_UNCONFIRMED')
            self.assertEqual(hold.call_args.kwargs['started'],100)
