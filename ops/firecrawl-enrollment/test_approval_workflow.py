import base64
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding, PublicFormat
from approval_workflow import ApprovalWorkflow
from credentials import CredentialStore
from issuer import Issuer

class ApprovalTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.issuer=Issuer(self.db)
        key=Ed25519PrivateKey.generate()
        pub=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=self.issuer.begin(pub)
        self.id=req['id']
        sig=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        self.assertTrue(self.issuer.prove(self.id,sig))
        self.calls=[]
        def verifier(origin,eid,key):
            self.calls.append((origin,eid,key))
            return self.verified
        self.verified=True
        self.workflow=ApprovalWorkflow(self.issuer,verifier=verifier)
        self.tokens=CredentialStore(self.db)

    def test_no_reviewer_denied(self):
        with self.assertRaises(PermissionError):
            self.workflow.approve(self.id,'https://travel.example.com',reviewer_identity='admin')
        self.assertFalse(self.calls)

    def test_bad_site_evidence_denied(self):
        self.verified=False
        self.assertFalse(self.workflow.approve(self.id,'https://travel.example.com',reviewer_identity='admin',reviewer_authenticated=True))
        self.assertEqual(self.issuer.status(self.id),'VERIFIED_PENDING_APPROVAL')
        with self.assertRaises(PermissionError): self.tokens.issue(self.id)

    def test_approved_origin_and_credential(self):
        self.assertTrue(self.workflow.approve(self.id,'https://travel.example.com',reviewer_identity='admin',reviewer_authenticated=True))
        self.assertEqual(self.workflow.approved_origin(self.id),'https://travel.example.com')
        token=self.tokens.issue(self.id)
        self.assertTrue(self.tokens.check(token,self.id))
        self.assertFalse(self.workflow.approve(self.id,'https://other.example.com',reviewer_identity='admin',reviewer_authenticated=True))

    def test_invalid_origin_rejected_before_fetch(self):
        with self.assertRaises(ValueError):
            self.workflow.approve(self.id,'https://127.0.0.1',reviewer_identity='admin',reviewer_authenticated=True)
        self.assertFalse(self.calls)

if __name__=='__main__': unittest.main()
