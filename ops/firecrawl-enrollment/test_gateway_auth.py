import base64
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from issuer import Issuer
from credentials import CredentialStore
from gateway_auth import GatewayAuthorizer

class GatewayAuthTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.now=1000
        self.issuer=Issuer(self.db,lambda:self.now)
        self.store=CredentialStore(self.db,lambda:self.now)
        key=Ed25519PrivateKey.generate()
        pub=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=self.issuer.begin(pub)
        sig=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        self.assertTrue(self.issuer.prove(req['id'],sig))
        self.assertTrue(self.issuer.approve(req['id'],verified_site_control=True,authorized_reviewer=True))
        self.id=req['id']
        self.token=self.store.issue(self.id)
        self.gateway=GatewayAuthorizer(self.db,lambda:self.now)

    def test_valid_scrape(self):
        self.assertEqual(self.gateway.authorize('POST','/v1/scrape','Bearer '+self.token),self.id)

    def test_no_other_paths_or_methods(self):
        for method,path in [('GET','/v1/scrape'),('POST','/v1/crawl'),('POST','/v1/scrape?url=x'),('POST','/admin')]:
            self.assertIsNone(self.gateway.authorize(method,path,'Bearer '+self.token))

    def test_missing_or_malformed_auth(self):
        for header in (None,'Basic '+self.token,'Bearer invalid','Bearer '+self.token+'x','Bearer  '+self.token):
            self.assertIsNone(self.gateway.authorize('POST','/v1/scrape',header))

    def test_rotation_and_revocation(self):
        new=self.store.rotate(self.id)
        self.assertIsNone(self.gateway.authorize('POST','/v1/scrape','Bearer '+self.token))
        self.assertEqual(self.gateway.authorize('POST','/v1/scrape','Bearer '+new),self.id)
        self.assertTrue(self.issuer.revoke(self.id))
        self.assertIsNone(self.gateway.authorize('POST','/v1/scrape','Bearer '+new))

    def test_expiration(self):
        self.now+=86400
        self.assertIsNone(self.gateway.authorize('POST','/v1/scrape','Bearer '+self.token))

if __name__=='__main__': unittest.main()
