import base64
import http.client
import json
import os
import tempfile
import threading
import unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding, PublicFormat
from http_api import make_server, BoundedRequestGate, MAX_REQUESTS_PER_WINDOW

class ApiTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.server, self.db = make_server(os.path.join(self.temp.name,'enroll.sqlite3'))
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.thread.start()
        self.key = Ed25519PrivateKey.generate()

    def tearDown(self):
        self.server.shutdown()
        self.thread.join()
        self.server.server_close()
        self.db.close()
        self.temp.cleanup()

    def request(self, method, path, payload=None):
        connection = http.client.HTTPConnection('127.0.0.1', self.server.server_port, timeout=3)
        connection.request(method, path, body=json.dumps(payload).encode() if payload is not None else None,
                           headers={'Content-Type':'application/json'})
        response = connection.getresponse()
        result = response.status, json.loads(response.read())
        connection.close()
        return result

    def begin(self):
        pub=self.key.public_key().public_bytes(Encoding.Raw, PublicFormat.Raw)
        return self.request('POST','/v1/consumer-enrollments', {'public_key':base64.b64encode(pub).decode()})

    def test_unregistered_installation_challenge(self):
        status, result = self.begin()
        self.assertEqual(status,202)
        self.assertEqual(result['state'],'CHALLENGED')
        signature = self.key.sign(('mad4b-enroll-v1:'+result['id']+':'+result['challenge']).encode())
        status, proof = self.request('POST','/v1/consumer-enrollments/'+result['id']+'/prove', {'signature':base64.b64encode(signature).decode()})
        self.assertEqual((status,proof['state']),(202,'VERIFIED_PENDING_APPROVAL'))
        self.assertEqual(self.request('POST','/v1/consumer-enrollments/'+result['id']+'/prove', {'signature':base64.b64encode(signature).decode()})[0],403)

    def test_no_public_approval_or_issuance(self):
        self.assertEqual(self.request('POST','/v1/consumer-enrollments/abc/approve',{})[0],404)
        self.assertEqual(self.request('POST','/v1/credentials',{})[0],404)
        self.assertEqual(self.request('GET','/v1/consumer-enrollments/abc')[0],404)

    def test_rate_gate_bounded(self):
        now = [100.0]
        gate = BoundedRequestGate(lambda: now[0])
        for _ in range(MAX_REQUESTS_PER_WINDOW):
            self.assertTrue(gate.allow())
        self.assertFalse(gate.allow())
        now[0] += 60
        self.assertTrue(gate.allow())

    def test_query_string_rejected(self):
        self.assertEqual(self.request('POST','/v1/consumer-enrollments?debug=true', {'public_key':'bad'})[0],400)

    def test_reject_bad_payload(self):
        self.assertEqual(self.request('POST','/v1/consumer-enrollments', {'public_key':'bad'})[0],400)

if __name__=='__main__': unittest.main()
