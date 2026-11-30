import base64
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from issuer import Issuer
from credentials import CredentialStore
from credential_claim import CredentialClaim

class ClaimTests(unittest.TestCase):
    def setUp(self):
        self.now=1000
        self.db=sqlite3.connect(':memory:')
        self.issuer=Issuer(self.db,lambda:self.now)
        self.store=CredentialStore(self.db,lambda:self.now)
        self.claims=CredentialClaim(self.db,lambda:self.now)
        self.key=Ed25519PrivateKey.generate()
        pub=base64.b64encode(self.key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=self.issuer.begin(pub)
        sig=base64.b64encode(self.key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        self.assertTrue(self.issuer.prove(req['id'],sig))
        self.eid=req['id']

    def sign(self,challenge,key=None):
        key=key or self.key
        return base64.b64encode(key.sign(('mad4b-credential-claim-v1:'+self.eid+':'+challenge).encode())).decode()

    def test_only_approved_installation_can_claim_once(self):
        self.assertIsNone(self.claims.begin(self.eid))
        self.assertTrue(self.issuer.approve(self.eid,verified_site_control=True,authorized_reviewer=True))
        challenge=self.claims.begin(self.eid)
        self.assertIsNotNone(challenge)
        self.assertIsNone(self.claims.begin(self.eid))
        self.assertIsNone(self.claims.claim(self.eid,self.sign(challenge,Ed25519PrivateKey.generate())))
        token=self.claims.claim(self.eid,self.sign(challenge))
        self.assertTrue(self.store.check(token,self.eid))
        self.assertIsNone(self.claims.claim(self.eid,self.sign(challenge)))

    def test_malformed_base64_is_rejected(self):
        self.issuer.approve(self.eid,verified_site_control=True,authorized_reviewer=True)
        self.assertTrue(self.claims.begin(self.eid))
        self.assertIsNone(self.claims.claim(self.eid,"!!!!"))

    def test_expired_claim_and_revocation(self):
        self.issuer.approve(self.eid,verified_site_control=True,authorized_reviewer=True)
        challenge=self.claims.begin(self.eid)
        self.now+=181
        self.assertIsNone(self.claims.claim(self.eid,self.sign(challenge)))
        challenge=self.claims.begin(self.eid)
        self.assertTrue(self.issuer.revoke(self.eid))
        self.assertIsNone(self.claims.claim(self.eid,self.sign(challenge)))

    def test_failed_insert_rolls_back_claim_consumption(self):
        self.issuer.approve(self.eid,verified_site_control=True,authorized_reviewer=True)
        challenge=self.claims.begin(self.eid)
        self.db.execute("CREATE TRIGGER fail_issue BEFORE INSERT ON scoped_credentials BEGIN SELECT RAISE(ABORT,'fail'); END")
        with self.assertRaises(sqlite3.IntegrityError):
            self.claims.claim(self.eid,self.sign(challenge))
        self.db.execute('DROP TRIGGER fail_issue')
        token=self.claims.claim(self.eid,self.sign(challenge))
        self.assertTrue(self.store.check(token,self.eid))
