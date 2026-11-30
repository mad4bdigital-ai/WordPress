import base64
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from issuer import Issuer
from credentials import CredentialStore

class RevocationTests(unittest.TestCase):
    def test_revocation_denies_existing_and_future_credentials(self):
        db=sqlite3.connect(':memory:')
        issuer=Issuer(db)
        store=CredentialStore(db)
        key=Ed25519PrivateKey.generate()
        public=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=issuer.begin(public)
        signature=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        self.assertTrue(issuer.prove(req['id'],signature))
        self.assertTrue(issuer.approve(req['id'],verified_site_control=True,authorized_reviewer=True))
        token=store.issue(req['id'])
        self.assertTrue(store.check(token,req['id']))
        self.assertTrue(issuer.revoke(req['id']))
        self.assertFalse(store.check(token,req['id']))
        self.assertFalse(issuer.revoke(req['id']))
        with self.assertRaises(PermissionError): store.issue(req['id'])
        self.assertEqual(issuer.begin(public)['state'],'REVOKED')

    def test_revoke_without_credential_store(self):
        db=sqlite3.connect(':memory:')
        issuer=Issuer(db)
        key=Ed25519PrivateKey.generate()
        public=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=issuer.begin(public)
        signature=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        self.assertTrue(issuer.prove(req['id'],signature))
        self.assertTrue(issuer.approve(req['id'],verified_site_control=True,authorized_reviewer=True))
        self.assertTrue(issuer.revoke(req['id']))
        self.assertEqual(issuer.status(req['id']),'REVOKED')

if __name__=='__main__': unittest.main()
