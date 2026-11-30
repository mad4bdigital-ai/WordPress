"""Optional Docker integration test, explicitly invoked; never touches live gateway."""
import base64
import http.client
import json
import time
import os
import socket
import sqlite3
import subprocess
import tempfile
import threading
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from issuer import Issuer
from credentials import CredentialStore
from reviewer_authority import ReviewerAuthority
from approval_workflow import ApprovalWorkflow
from gateway_unix import make_unix_server
from nginx_candidate import render_candidate
from http_api import make_server as make_enrollment_server

@unittest.skipUnless(os.environ.get('MAD4B_TEST_NGINX_RUNTIME')=='1','explicit opt-in Docker integration')
class NginxRuntimeTest(unittest.TestCase):
    def test_auth_paths(self):
        with tempfile.TemporaryDirectory(prefix='mad4b-nginx-test-',dir='/tmp') as work:
            os.chmod(work,0o755)
            dbpath=os.path.join(work,'issuer.db')
            db=sqlite3.connect(dbpath)
            issuer=Issuer(db)
            store=CredentialStore(db)
            enrollment_server,enrollment_db=make_enrollment_server(dbpath)
            enrollment_thread=threading.Thread(target=enrollment_server.serve_forever,daemon=True)
            enrollment_thread.start()
            key=Ed25519PrivateKey.generate()
            pub=base64.b64encode(key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()
            def enrollment_post(path, payload):
                conn=http.client.HTTPConnection('127.0.0.1',enrollment_server.server_port,timeout=3)
                conn.request('POST',path,body=json.dumps(payload).encode(),headers={'Content-Type':'application/json'})
                resp=conn.getresponse()
                status=resp.status
                result=json.loads(resp.read())
                conn.close()
                return status,result
            status,req=enrollment_post('/v1/consumer-enrollments',{'public_key':pub})
            self.assertEqual(status,202)
            signature=base64.b64encode(key.sign(('mad4b-enroll-v1:'+req['id']+':'+req['challenge']).encode())).decode()
            status,proof=enrollment_post('/v1/consumer-enrollments/'+req['id']+'/prove',{'signature':signature})
            self.assertEqual((status,proof['state']),(202,'VERIFIED_PENDING_APPROVAL'))
            reviewer=Ed25519PrivateKey.generate()
            authority=ReviewerAuthority(db,{'ops':reviewer.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)})
            origin='https://wordpress-fixture.example.com'
            workflow=ApprovalWorkflow(issuer,verifier=lambda site,eid,pubkey: site==origin and eid==req['id'] and pubkey==key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw),reviewer_authority=authority)
            assertion={'key_id':'ops','enrollment_id':req['id'],'origin':origin,'expires_at':int(time.time())+120,'nonce':'nginx-fixture-approval-001'}
            payload=b'mad4b-reviewer-approval-v1:'+json.dumps(assertion,sort_keys=True,separators=(',',':')).encode()
            signed=base64.b64encode(reviewer.sign(payload)).decode()
            self.assertTrue(workflow.approve_signed(req['id'],origin,assertion,signed))
            self.assertEqual(workflow.approved_origin(req['id']),origin)
            token=store.issue(req['id'])
            sock=os.path.join(work,'authorize.sock')
            sidecar,sidecar_db=make_unix_server(dbpath,sock,socket_gid=101)
            thread=threading.Thread(target=sidecar.serve_forever,daemon=True)
            thread.start()
            name='mad4b-auth-integration-'+str(os.getpid())
            # Dedicated mock upstream, never connected to production Firecrawl.
            conf='''events {}\nhttp {\n server { listen 8081; location / { return 200 "mock-upstream"; } }\n server { listen 8080;\n'''+render_candidate('/shared/authorize.sock').replace('proxy_pass http://api:3002;','proxy_pass http://127.0.0.1:8081;')+'''\n location / { return 404; }\n }\n}\n'''
            with open(os.path.join(work,'nginx.conf'),'w') as out:out.write(conf)
            # Fixture-only Basic credentials, no production secret material.
            with open(os.path.join(work,'htpasswd'),'w') as out:out.write('fixture:'+subprocess.check_output(['openssl','passwd','-apr1','-stdin'],input=b'fixturepass',text=False).decode().strip()+'\n')
            try:
                subprocess.run(['docker','run','--rm','-d','--name',name,'-p','127.0.0.1::8080',
                    '-v',work+':/shared:ro','-v',os.path.join(work,'nginx.conf')+':/etc/nginx/nginx.conf:ro',
                    '-v',os.path.join(work,'htpasswd')+':/etc/nginx/auth/.htpasswd:ro',
                    'nginx:1.28-alpine'],check=True,capture_output=True,text=True)
                port=subprocess.check_output(['docker','port',name,'8080/tcp'],text=True).strip().rsplit(':',1)[-1]
                for _ in range(30):
                    try:
                        conn=http.client.HTTPConnection('127.0.0.1',int(port),timeout=2)
                        conn.request('POST','/v1/scrape',headers={'Authorization':'Bearer '+token})
                        resp=conn.getresponse();status=resp.status;resp.read();conn.close()
                        break
                    except OSError:time.sleep(.1)
                self.assertEqual(status,200)
                def request(method,authorization=None):
                    conn=http.client.HTTPConnection('127.0.0.1',int(port),timeout=2)
                    conn.request(method,'/v1/scrape',headers={'Authorization':authorization} if authorization else {})
                    resp=conn.getresponse();code=resp.status;resp.read();conn.close();return code
                self.assertIn(request('POST'),(401,403))
                basic='Basic '+base64.b64encode(b'fixture:fixturepass').decode()
                self.assertEqual(request('POST',basic),200)
                self.assertNotEqual(request('GET','Bearer '+token),200)
                self.assertNotEqual(request('POST','Bearer invalid'),200)
                self.assertTrue(issuer.revoke(req['id']))
                self.assertNotEqual(request('POST','Bearer '+token),200)
                sidecar.shutdown();thread.join();sidecar.server_close()
                self.assertNotEqual(request('POST','Bearer '+token),200)
                self.assertEqual(request('POST',basic),200)
            finally:
                subprocess.run(['docker','rm','-f',name],capture_output=True)
                if thread.is_alive():sidecar.shutdown();thread.join()
                sidecar.server_close();sidecar_db.close()
                enrollment_server.shutdown();enrollment_thread.join();enrollment_server.server_close();enrollment_db.close()
                db.close()
