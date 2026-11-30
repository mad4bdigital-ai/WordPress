import base64
import http.client
import os
import socket
import sqlite3
import tempfile
import threading
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from issuer import Issuer
from credentials import CredentialStore
from gateway_unix import make_unix_server

class UnixHTTPConnection(http.client.HTTPConnection):
    def __init__(self,path):
        super().__init__('localhost',timeout=3)
        self.socket_path=path
    def connect(self):
        self.sock=socket.socket(socket.AF_UNIX,socket.SOCK_STREAM)
        self.sock.settimeout(3)
        self.sock.connect(self.socket_path)

class UnixSidecarTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.dbpath=os.path.join(self.temp.name,'db.sqlite')
        db=sqlite3.connect(self.dbpath)
        issuer=Issuer(db)
        store=CredentialStore(db)
        key=Ed25519PrivateKey.generate()
        pub=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
        req=issuer.begin(pub)
        sig=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
        issuer.prove(req['id'],sig)
        issuer.approve(req['id'],verified_site_control=True,authorized_reviewer=True)
        self.token=store.issue(req['id'])
        db.close()
        self.sockpath=os.path.join(self.temp.name,'auth.sock')
        self.server,self.db=make_unix_server(self.dbpath,self.sockpath)
        self.thread=threading.Thread(target=self.server.serve_forever,daemon=True)
        self.thread.start()

    def tearDown(self):
        self.server.shutdown()
        self.thread.join()
        self.server.server_close()
        self.db.close()
        self.temp.cleanup()

    def test_socket_auth_and_permissions(self):
        self.assertEqual(os.stat(self.sockpath).st_mode & 0o777,0o600)
        conn=UnixHTTPConnection(self.sockpath)
        conn.request('GET','/internal/authorize',headers={
            'X-Original-Method':'POST','X-Original-URI':'/v1/scrape',
            'Authorization':'Bearer '+self.token})
        response=conn.getresponse()
        self.assertEqual(response.status,204)
        response.read()
        conn.close()

    def test_socket_existing_path_not_removed(self):
        with self.assertRaises(FileExistsError):
            make_unix_server(self.dbpath,self.sockpath)

if __name__=='__main__': unittest.main()
