import base64
import json
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from reviewer_authority import ReviewerAuthority

class ReviewerTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.key=Ed25519PrivateKey.generate()
        pub=self.key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)
        self.auth=ReviewerAuthority(self.db,{'operator':pub},lambda:1000)
        self.claim={'key_id':'operator','enrollment_id':'install-123456789012345','origin':'https://travel.example.com','expires_at':1100,'nonce':'random-once-123456789'}

    def sign(self,claim=None,key=None):
        claim=claim or self.claim
        data=b'mad4b-reviewer-approval-v1:'+json.dumps(claim,sort_keys=True,separators=(',',':')).encode()
        return base64.b64encode((key or self.key).sign(data)).decode()

    def test_valid_once(self):
        sig=self.sign()
        self.assertEqual(self.auth.verify_and_consume(self.claim,sig,self.claim['enrollment_id'],self.claim['origin']),'operator')
        self.assertIsNone(self.auth.verify_and_consume(self.claim,sig,self.claim['enrollment_id'],self.claim['origin']))

    def test_untrusted_signer(self):
        self.assertIsNone(self.auth.verify_and_consume(self.claim,self.sign(key=Ed25519PrivateKey.generate()),self.claim['enrollment_id'],self.claim['origin']))

    def test_scope_mismatch(self):
        self.assertIsNone(self.auth.verify_and_consume(self.claim,self.sign(),'other',self.claim['origin']))
        self.assertIsNone(self.auth.verify_and_consume(self.claim,self.sign(),self.claim['enrollment_id'],'https://other.example.com'))

    def test_expiry(self):
        claim=dict(self.claim,expires_at=999)
        self.assertIsNone(self.auth.verify_and_consume(claim,self.sign(claim),claim['enrollment_id'],claim['origin']))

if __name__=='__main__': unittest.main()
