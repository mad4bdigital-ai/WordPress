"""Isolated integration of existing signed registrar and site-binding journals.

Ephemeral fixture keys, synthetic site, private temporary stores only.
No issuer, deployment, live trust migration or production credentials.
"""
import base64
import os
import sys
import tempfile
import unittest
import uuid
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding, PublicFormat

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"ops/native-v3-registrar"))
import registrar as reg
import global_owner as owner
import site_binding_store as bindings

def b64(data):
    return base64.b64encode(data).decode()

def raw(key):
    return key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)

@unittest.skipUnless(os.geteuid()==0,"existing journal requires root-owned fixture store")
class LifecycleIntegration(unittest.TestCase):
    def setUp(self):
        tmp=tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.store=Path(tmp.name)/"registrations"
        self.site_store=Path(tmp.name)/"site"
        for p in (self.store,self.site_store):p.mkdir(mode=0o700)
        self.keys={k:Ed25519PrivateKey.generate() for k in (*reg.ROLES,"owner_stepup")}
        self.pins={k:raw(self.keys[k]) for k in reg.ROLES}
        self.scope="fixture-central:staging"
        self.site={"company_id":"fixture-company","environment":"staging",
                   "site_uuid":str(uuid.uuid4()),"binding_fingerprint":"a"*64}
        self.subject=str(uuid.uuid4())

    def history(self):
        return reg.load_history(self.store,self.pins,self.scope)

    def registration(self,state="ACTIVE"):
        h=self.history()
        d={"contract":reg.CONTRACT,"scope":self.scope,"revision":len(h)+1,
           "prior_sha256":reg.digest(h[-1]) if h else "0"*64,
           "state":state,"expires_epoch":None,
           "role_public_b64":{k:b64(v) for k,v in self.pins.items()},
           "owner_stepup_public_b64":b64(raw(self.keys["owner_stepup"]))}
        roles=self.keys if state=="ACTIVE" else ("original305","original313")
        d["signatures"]={k:b64(self.keys[k].sign(reg.body(d))) for k in roles}
        return d

    def enroll_fixture(self):
        return reg.register(self.store,self.registration(),self.pins,self.scope)

    def binding(self,previous=None):
        h=self.history()
        subject=owner.identity(h[0],h[-1])
        d={"contract":owner.CONTRACT,"global_owner_uuid":subject["global_owner_uuid"],
           "registration_sha256":subject["registration_sha256"],
           "company":self.site["company_id"],"environment":self.site["environment"],
           "site_uuid":self.site["site_uuid"],"binding_fingerprint":self.site["binding_fingerprint"],
           "account_subject_uuid":self.subject,"observed_local_user_id":42,
           "revision":previous["revision"]+1 if previous else 1,
           "prior_sha256":reg.digest(previous) if previous else "0"*64,"state":"ACTIVE"}
        d["signatures"]={"owner":b64(self.keys["owner_stepup"].sign(owner.signed_body(d))),
                         "original313":b64(self.keys["original313"].sign(owner.signed_body(d)))}
        return d

    def test_no_binding_without_registration(self):
        with self.assertRaisesRegex(ValueError,"GLOBAL_OWNER_NOT_ACTIVE"):
            bindings.current_binding(self.site_store,self.history(),self.pins,self.site)

    def test_signed_registration_binding_and_independent_readback(self):
        self.enroll_fixture()
        self.assertIsNone(bindings.current_binding(self.site_store,self.history(),self.pins,self.site))
        d=self.binding()
        bindings.register_binding(self.site_store,d,self.history(),self.pins,self.site)
        b=bindings.current_binding(self.site_store,self.history(),self.pins,self.site)
        self.assertEqual(b,d)
        result=owner.resolve_account(b,[{"site_uuid":self.site["site_uuid"],
                                         "account_subject_uuid":self.subject,"local_user_id":42}])
        self.assertEqual(result["state"],"OWNER_ACCOUNT_BINDING_VERIFIED")
        self.assertFalse(owner.identity(self.history()[0],self.history()[-1])["authorization_conferred"])

    def test_revoked_registration_blocks_existing_site_binding(self):
        self.enroll_fixture()
        bindings.register_binding(self.site_store,self.binding(),self.history(),self.pins,self.site)
        reg.register(self.store,self.registration("REVOKED"),self.pins,self.scope)
        with self.assertRaisesRegex(ValueError,"GLOBAL_OWNER_NOT_ACTIVE"):
            bindings.current_binding(self.site_store,self.history(),self.pins,self.site)

    def test_new_registration_requires_binding_requalification(self):
        self.enroll_fixture()
        d=self.binding()
        bindings.register_binding(self.site_store,d,self.history(),self.pins,self.site)
        self.enroll_fixture()
        with self.assertRaisesRegex(ValueError,"REQUALIFICATION_REQUIRED"):
            bindings.current_binding(self.site_store,self.history(),self.pins,self.site)
        updated=self.binding(d)
        self.assertEqual(bindings.register_binding(self.site_store,updated,self.history(),self.pins,self.site),updated)

    def test_missing_role_never_creates_registration(self):
        d=self.registration()
        del d["signatures"]["original313"]
        with self.assertRaisesRegex(ValueError,"SIGNATURE_SET"):
            reg.register(self.store,d,self.pins,self.scope)
        self.assertEqual(self.history(),[])

    def test_wrong_site_cannot_reuse_signed_binding(self):
        self.enroll_fixture()
        d=self.binding()
        with self.assertRaisesRegex(ValueError,"SCOPE_MISMATCH"):
            bindings.register_binding(self.site_store,d,self.history(),self.pins,
                                      dict(self.site,site_uuid=str(uuid.uuid4())))
        self.assertIsNone(bindings.current_binding(self.site_store,self.history(),self.pins,self.site))
