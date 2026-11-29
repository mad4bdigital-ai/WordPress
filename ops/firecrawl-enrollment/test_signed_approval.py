import base64
import json
import sqlite3
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from issuer import Issuer
from reviewer_authority import ReviewerAuthority
from approval_workflow import ApprovalWorkflow

class SignedApprovalTests(unittest.TestCase):
    def test_signed_reviewer_plus_site_proof(self):
        db=sqlite3.connect(':memory:')
        issuer=Issuer(db)
        install=Ed25519PrivateKey.generate()
        pub=base64.b64encode(install.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=issuer.begin(pub)
        sig=base64.b64encode(install.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        self.assertTrue(issuer.prove(req['id'],sig))
        reviewer=Ed25519PrivateKey.generate()
        reviewer_pub=reviewer.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)
        authority=ReviewerAuthority(db,{'ops':reviewer_pub})
        fetches=[]
        def verifier(origin,eid,key):
            fetches.append(origin)
            return origin=='https://travel.example.com'
        workflow=ApprovalWorkflow(issuer,verifier=verifier,reviewer_authority=authority)
        import time
        assertion={'key_id':'ops','enrollment_id':req['id'],'origin':'https://travel.example.com','expires_at':int(time.time())+100,'nonce':'single-use-123456789'}
        payload=b'mad4b-reviewer-approval-v1:'+json.dumps(assertion,sort_keys=True,separators=(',',':')).encode()
        signed=base64.b64encode(reviewer.sign(payload)).decode()
        self.assertFalse(workflow.approve_signed(req['id'],'https://other.example.com',assertion,signed))
        self.assertFalse(workflow.approve_signed(req['id'],'https://travel.example.com',assertion,'bad-signature'))
        self.assertEqual(fetches,[])
        db.execute("CREATE TRIGGER fail_approval BEFORE INSERT ON enrollment_approvals BEGIN SELECT RAISE(ABORT,'fixture failure'); END")
        self.assertFalse(workflow.approve_signed(req['id'],'https://travel.example.com',assertion,signed))
        self.assertEqual(db.execute('SELECT COUNT(*) FROM reviewer_assertions').fetchone()[0],0)
        self.assertEqual(issuer.status(req['id']),'VERIFIED_PENDING_APPROVAL')
        db.execute('DROP TRIGGER fail_approval')
        self.assertTrue(workflow.approve_signed(req['id'],'https://travel.example.com',assertion,signed))
        self.assertEqual(workflow.approved_origin(req['id']),'https://travel.example.com')
        self.assertFalse(workflow.approve_signed(req['id'],'https://travel.example.com',assertion,signed))

if __name__=='__main__': unittest.main()
