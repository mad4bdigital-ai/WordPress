import importlib.util,json,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
import original305_hold_evidence as e


class RootOwnedFixture:
    """Exercise root-only hold checks on an unprivileged CI runner."""
    def __init__(self, path): self.path=path
    def __fspath__(self): return str(self.path)
    def __getattr__(self, name): return getattr(self.path,name)
    def stat(self):
        from types import SimpleNamespace
        value=self.path.stat()
        return SimpleNamespace(st_uid=0,st_mode=value.st_mode)

class HoldEvidence(unittest.TestCase):
    def setUp(self):
        self.doc={'contract':e.PREFIX+'7','state':'AMBIGUOUS_SIGNED_WRITE_HOLD',
                  'reason_code':'ISSUER_SIGNED_RESULT_UNCONFIRMED','automatic_retry_allowed':False}
    def go(self):return e.describe(json.dumps(self.doc).encode(),'a'*64)
    def enrich(self):
        self.doc.update(contract=e.PREFIX+'8',attempt_started_epoch=100,observed_epoch=110,
                        issuer_sha256='b'*64,registry_sha256='a'*64,
                        detail_code='ORIGINAL305_SIGNED_POSTWRITE_ROOT_READBACK_UNCONFIRMED',
                        exact_attempt_nonce_available=False)
    def test_legacy_formats(self):
        for v in ('1','7'):
            self.doc['contract']=e.PREFIX+v
            r=self.go()
            self.assertIsNone(r['attempt_evidence'])
            self.assertFalse(r['incident_closed'])
    def test_v8_fields_observed_not_authority(self):
        self.enrich();r=self.go()
        self.assertTrue(r['attempt_evidence']['recorded_registry_matches_current'])
        self.assertFalse(r['attempt_evidence']['recorded_issuer_independently_verified'])
        self.assertFalse(r['attempt_signature_verified'])
        self.assertFalse(r['automatic_retry_allowed'])
    def test_historical_registry_drift_is_visible(self):
        self.enrich();self.doc['registry_sha256']='c'*64
        self.assertFalse(self.go()['attempt_evidence']['recorded_registry_matches_current'])
    def test_clock_step_is_visible(self):
        self.enrich();self.doc['observed_epoch']=90
        self.assertFalse(self.go()['attempt_evidence']['clock_order_consistent'])
    def test_malformed_fields_rejected(self):
        self.enrich()
        for k,v in [('issuer_sha256','bad'),('observed_epoch',True),('detail_code','arbitrary text'),
                    ('exact_attempt_nonce_available',True),('automatic_retry_allowed',True)]:
            with self.subTest(k=k):
                before=self.doc[k];self.doc[k]=v
                with self.assertRaises(ValueError):self.go()
                self.doc[k]=before
    def test_duplicate_fields_rejected(self):
        with self.assertRaisesRegex(ValueError,'DUPLICATE_HOLD_FIELD'):
            e.describe(b'{"contract":"a","contract":"b"}','a'*64)
    def test_extra_grant_fields_rejected(self):
        self.doc['host_release_authorized']=True
        with self.assertRaises(ValueError):self.go()
    def test_v8_marker_written_on_clock_step(self):
        spec=importlib.util.spec_from_file_location('candidate',Path(__file__).with_name('original305_readiness_supervisor_v8.CANDIDATE.py'))
        s=importlib.util.module_from_spec(spec);spec.loader.exec_module(s)
        with tempfile.TemporaryDirectory() as tmp:
            base=Path(tmp);base.chmod(0o700);hold=base/'hold.json'
            with patch.object(s,'BASE',base),patch.object(s,'HOLD',hold),\
                 patch.object(s,'BASE',RootOwnedFixture(base)),patch.object(s.os,'fchown'):,patch.object(s.time,'time',return_value=90):
                s.sticky_hold('ISSUER_RESULT_INVALID',started=100,issuer_sha256='b'*64,registry_sha256='a'*64)
                self.assertFalse(e.describe(hold.read_bytes(),'a'*64)['attempt_evidence']['clock_order_consistent'])
    def test_readback_drift_fails_closed(self):
        raw=json.dumps(self.doc).encode();index=b'index'
        obs={'legacy_hold_present':True,'legacy_hold_sha256':e.digest(raw),
             **{k:False for k in ('signer_invoked','wordpress_changed','hold_cleared','host_release_authorized')}}
        with patch.object(e,'root_read',side_effect=[raw,index,b'changed']),patch.object(e.triage,'check',return_value=obs):
            with self.assertRaisesRegex(ValueError,'CHANGED_OR_UNVERIFIED'):e.observe()
