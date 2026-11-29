"""Loopback-only claim delivery tests, no external listener."""
import base64
import http.client
import json
import os
import tempfile
import threading
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from http_api import make_server
from credentials import CredentialStore

class HTTPClaimTests(unittest.TestCase):
    def test_disabled_by_default(self):
        with tempfile.TemporaryDirectory() as tmp:
            server,db=make_server(os.path.join(tmp,'state.db'))
            self.assertIsNone(server.RequestHandlerClass.claims)
            server.server_close();db.close()

    def test_approved_installation_claim_and_replay_rejection(self):
        with tempfile.TemporaryDirectory() as tmp:
            server,db=make_server(os.path.join(tmp,'state.db'),enable_credential_claim=True)
            thread=threading.Thread(target=server.serve_forever,daemon=True)
            thread.start()
            def post(path,data):
                conn=http.client.HTTPConnection('127.0.0.1',server.server_port,timeout=3)
                conn.request('POST',path,json.dumps(data),{'Content-Type':'application/json'})
                response=conn.getresponse()
                status=response.status
                payload=json.loads(response.read())
                conn.close()
                return status,payload
            try:
                key=Ed25519PrivateKey.generate()
                pub=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
                status,req=post('/v1/consumer-enrollments',{'public_key':pub})
                self.assertEqual(status,202)
                signature=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
                self.assertEqual(post('/v1/consumer-enrollments/'+req['id']+'/prove',{'signature':signature})[0],202)
                base='/v1/consumer-enrollments/'+req['id']
                self.assertEqual(post(base+'/credential-challenge',{})[0],403)
                self.assertTrue(server.RequestHandlerClass.issuer.approve(req['id'],verified_site_control=True,authorized_reviewer=True))
                status,challenge=post(base+'/credential-challenge',{})
                self.assertEqual(status,202)
                self.assertEqual(post(base+'/credential-challenge',{})[0],403)
                wrong=base64.b64encode(Ed25519PrivateKey.generate().sign(('mad4b-credential-claim-v1:'+req['id']+':'+challenge['challenge']).encode())).decode()
                self.assertEqual(post(base+'/credential-claim',{'signature':wrong})[0],403)
                signed=base64.b64encode(key.sign(('mad4b-credential-claim-v1:'+req['id']+':'+challenge['challenge']).encode())).decode()
                status,result=post(base+'/credential-claim',{'signature':signed})
                self.assertEqual(status,200)
                self.assertTrue(CredentialStore(db).check(result['access_token'],req['id']))
                self.assertEqual(post(base+'/credential-claim',{'signature':signed})[0],403)
                self.assertEqual(post(base+'/credential-claim?debug=1',{'signature':signed})[0],400)
            finally:
                server.shutdown();thread.join();server.server_close();db.close()
