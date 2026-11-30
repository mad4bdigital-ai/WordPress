import base64
import http.client
import os
import sqlite3
import tempfile
import threading
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from issuer import Issuer
from credentials import CredentialStore
from gateway_sidecar import make_server

class SidecarTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.path=os.path.join(self.temp.name,'db.sqlite')
        db=sqlite3.connect(self.path)
        issuer=Issuer(db)
        store=CredentialStore(db)
        key=Ed25519PrivateKey.generate()
        pub=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=issuer.begin(pub)
        sig=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        self.assertTrue(issuer.prove(req['id'],sig))
        self.assertTrue(issuer.approve(req['id'],verified_site_control=True,authorized_reviewer=True))
        self.token=store.issue(req['id'])
        db.close()
        self.server,self.db=make_server(self.path)
        self.thread=threading.Thread(target=self.server.serve_forever,daemon=True)
        self.thread.start()

    def tearDown(self):
        self.server.shutdown()
        self.thread.join()
        self.server.server_close()
        self.db.close()
        self.temp.cleanup()

    def request(self,method='GET',path='/internal/authorize',headers=None):
        connection=http.client.HTTPConnection('127.0.0.1',self.server.server_port,timeout=3)
        connection.request(method,path,headers=headers or {})
        response=connection.getresponse()
        status=response.status
        response.read()
        connection.close()
        return status

    def test_success_and_denials(self):
        headers={'X-Original-Method':'POST','X-Original-URI':'/v1/scrape','Authorization':'Bearer '+self.token}
        self.assertEqual(self.request(headers=headers),204)
        self.assertEqual(self.request(headers=dict(headers,**{'X-Original-URI':'/v1/crawl'})),403)
        self.assertEqual(self.request(headers=dict(headers,**{'Authorization':'Bearer invalid'})),403)
        self.assertEqual(self.request(path='/admin',headers=headers),404)
        self.assertEqual(self.request(method='POST',headers=headers),405)
        self.assertEqual(self.request(),403)

    def test_loopback_only(self):
        self.assertEqual(self.server.server_address[0],'127.0.0.1')

if __name__=='__main__': unittest.main()
