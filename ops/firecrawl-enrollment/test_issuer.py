import base64
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding, PublicFormat
from issuer import Issuer

def b64(data): return base64.b64encode(data).decode()

class EnrollmentTests(unittest.TestCase):
    def setUp(self):
        self.now = 1000
        self.issuer = Issuer(sqlite3.connect(':memory:'), lambda: self.now)
        self.key = Ed25519PrivateKey.generate()
        self.pub = b64(self.key.public_key().public_bytes(Encoding.Raw, PublicFormat.Raw))
        self.request = self.issuer.begin(self.pub)

    def sign(self, request=None, key=None):
        request = request or self.request
        return b64((key or self.key).sign(('mad4b-enroll-v1:'+request['id']+':'+request['challenge']).encode()))

    def test_valid_proof_requires_approval(self):
        self.assertTrue(self.issuer.prove(self.request['id'], self.sign()))
        self.assertEqual(self.issuer.status(self.request['id']), 'VERIFIED_PENDING_APPROVAL')
        self.assertFalse(self.issuer.approve(self.request['id']))
        self.assertFalse(self.issuer.approve(self.request['id'], verified_site_control=True))
        self.assertTrue(self.issuer.approve(self.request['id'], verified_site_control=True, authorized_reviewer=True))

    def test_replay_denied(self):
        signature = self.sign()
        self.assertTrue(self.issuer.prove(self.request['id'], signature))
        self.assertFalse(self.issuer.prove(self.request['id'], signature))

    def test_expired_denied(self):
        self.now += 300
        self.assertFalse(self.issuer.prove(self.request['id'], self.sign()))

    def test_other_key_denied(self):
        self.assertFalse(self.issuer.prove(self.request['id'], self.sign(key=Ed25519PrivateKey.generate())))

    def test_invalid_public_key(self):
        with self.assertRaises(ValueError): self.issuer.begin(b64(b'bad'))

    def test_repeat_pending_is_idempotent(self):
        self.assertTrue(self.issuer.prove(self.request['id'], self.sign()))
        duplicate = self.issuer.begin(self.pub)
        self.assertEqual(duplicate['id'], self.request['id'])
        self.assertIsNone(duplicate['challenge'])

    def test_duplicate_challenge_is_not_reissued_immediately(self):
        duplicate = self.issuer.begin(self.pub)
        self.assertEqual(duplicate['id'], self.request['id'])
        self.assertIsNone(duplicate['challenge'])
        self.now += 31
        refreshed = self.issuer.begin(self.pub)
        self.assertIsNotNone(refreshed['challenge'])
        self.assertNotEqual(refreshed['challenge'], self.request['challenge'])

    def test_cross_installation_signature_denied(self):
        other = Ed25519PrivateKey.generate()
        req = self.issuer.begin(b64(other.public_key().public_bytes(Encoding.Raw, PublicFormat.Raw)))
        self.assertFalse(self.issuer.prove(req['id'], self.sign(req)))

if __name__ == '__main__': unittest.main()
