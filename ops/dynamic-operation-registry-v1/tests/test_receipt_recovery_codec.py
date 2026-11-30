"""Cross-language fixture; uses only ephemeral keys, never original signers."""
import base64,json,os,subprocess,unittest
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
import registry as r
from test_receipt_recovery_handoff import Handoff

class Codec(unittest.TestCase):
    def test_original_php_codec_matches_python(self):
        fx=Handoff();fx.setUp()
        review=fx.review()
        payload=dict(review['bindings'],contract='mad4b.original313.receipt-only-independent-host-proof.v1',
                     original_312_verified=True,independent_readback_verified=True,production_mutation=False,
                     schema_ddl_performed=False,job_replayed=False,issued_epoch=fx.now,expires_epoch=fx.now+100,
                     nonce='9'*32)
        # A codec fixture, not an eligible job: exercise non-ASCII and
        # Unicode line separators without claiming they are valid IDs.
        key=Ed25519PrivateKey.generate()
        php=Path(__file__).with_name('receipt-recovery-canonical-fixture.php')
        for label in ('fixture','تجربة/é','line\u2028separator\u2029'):
            with self.subTest(label=label):
                payload['grant_id']=label
                raw=r.canonical(payload)
                fixture={'payload':payload,'fixture_public_key':base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode(),
                         'fixture_signature':base64.b64encode(key.sign(raw)).decode()}
                command=json.loads(os.environ.get('MAD4B_FIXTURE_PHP_ARGV','["php"]'))+[str(php)]
                out=json.loads(subprocess.check_output(command,input=json.dumps(fixture).encode(),timeout=20))
                self.assertEqual(out['canonical_sha256'],r.sha(raw))
                self.assertTrue(out['fixture_signature_matches'])
                self.assertTrue(out['changed_payload_rejected'])
                self.assertFalse(out['authorizing'])
                self.assertFalse(out['original_313_certified'])
