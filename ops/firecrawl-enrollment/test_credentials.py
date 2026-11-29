import base64
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding, PublicFormat
from credentials import CredentialStore
from issuer import Issuer

class CredentialTests(unittest.TestCase):
    def setUp(self):
        self.now=1000
        self.db=sqlite3.connect(':memory:')
        self.issuer=Issuer(self.db,lambda:self.now)
        self.store=CredentialStore(self.db,lambda:self.now)
        self.ids=[]
        for _ in range(2):
            key=Ed25519PrivateKey.generate()
            public=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
            request=self.issuer.begin(public)
            signature=base64.b64encode(key.sign(('mad4b-enroll-v1:'+request['id']+':'+request['challenge']).encode())).decode()
            self.assertTrue(self.issuer.prove(request['id'],signature))
            self.ids.append(request['id'])

    def test_no_issuance_before_approval(self):
        with self.assertRaises(PermissionError): self.store.issue(self.ids[0])

    def test_scope_and_installation_isolation(self):
        self.issuer.approve(self.ids[0],verified_site_control=True,authorized_reviewer=True)
        token=self.store.issue(self.ids[0])
        self.assertTrue(self.store.check(token,self.ids[0]))
        self.assertFalse(self.store.check(token,self.ids[1]))
        self.assertFalse(self.store.check(token,self.ids[0],'wordpress.write'))
        with self.assertRaises(ValueError): self.store.issue(self.ids[0],'wordpress.write')

    def test_expiry(self):
        self.issuer.approve(self.ids[0],verified_site_control=True,authorized_reviewer=True)
        token=self.store.issue(self.ids[0])
        self.now+=86400
        self.assertFalse(self.store.check(token,self.ids[0]))

    def test_rotate_and_revoke(self):
        self.issuer.approve(self.ids[0],verified_site_control=True,authorized_reviewer=True)
        first=self.store.issue(self.ids[0])
        second=self.store.rotate(self.ids[0])
        self.assertNotEqual(first,second)
        self.assertFalse(self.store.check(first,self.ids[0]))
        self.assertTrue(self.store.check(second,self.ids[0]))
        self.assertEqual(self.store.revoke(self.ids[0]),1)
        self.assertFalse(self.store.check(second,self.ids[0]))

    def test_failed_rotation_keeps_existing_credential(self):
        self.issuer.approve(self.ids[0],verified_site_control=True,authorized_reviewer=True)
        first=self.store.issue(self.ids[0])
        self.db.execute("CREATE TRIGGER reject_rotation BEFORE INSERT ON scoped_credentials BEGIN SELECT RAISE(ABORT, 'simulated failure'); END")
        with self.assertRaises(sqlite3.IntegrityError):
            self.store.rotate(self.ids[0])
        self.assertTrue(self.store.check(first,self.ids[0]))

if __name__=='__main__': unittest.main()
