import socket
import unittest
from https_verifier import public_addresses, fetch_site_evidence
from site_control import evidence_value

ID='a'*24
KEY=b'k'*32

class FakeResponse:
    def __init__(self, status=200, data=b'', headers=None):
        self.status, self.data, self.headers = status, data, headers or {}
    def getheader(self, key): return self.headers.get(key)
    def read(self, limit): return self.data[:limit]

class FakeConnection:
    response=None
    seen=[]
    def __init__(self, host, ip): self.seen.append((host,ip))
    def request(self, method, path, headers):
        self.seen.append((method,path,headers['Host']))
    def getresponse(self): return self.response
    def close(self): pass

def resolver(*args, **kwargs): return [(socket.AF_INET,socket.SOCK_STREAM,6,'',('8.8.8.8',443))]

class VerifyTests(unittest.TestCase):
    def setUp(self): FakeConnection.seen=[]
    def test_dns_mixed_private_denied(self):
        def mixed(*args, **kwargs): return resolver()+[(socket.AF_INET,socket.SOCK_STREAM,6,'',('127.0.0.1',443))]
        with self.assertRaises(ValueError): public_addresses('travel.example.com', mixed)
    def test_dns_non_global_denied(self):
        for ip in ('10.0.0.1','169.254.169.254','192.168.1.1','::1','2001:db8::1'):
            with self.subTest(ip=ip), self.assertRaises(ValueError):
                public_addresses('travel.example.com',lambda *args,**kwargs:[(0,0,0,'',(ip,443))])
    def test_exact_proof_and_pinned_address(self):
        FakeConnection.response=FakeResponse(data=evidence_value(ID,KEY).encode())
        self.assertTrue(fetch_site_evidence('https://travel.example.com',ID,KEY,resolver=resolver,connection_factory=FakeConnection))
        self.assertEqual(FakeConnection.seen[0],('travel.example.com','8.8.8.8'))
    def test_redirect_and_oversize_denied(self):
        for response in (FakeResponse(status=302),FakeResponse(data=b'a'*300),FakeResponse(headers={'Content-Encoding':'gzip'})):
            FakeConnection.response=response
            self.assertFalse(fetch_site_evidence('https://travel.example.com',ID,KEY,resolver=resolver,connection_factory=FakeConnection))

if __name__=='__main__': unittest.main()
