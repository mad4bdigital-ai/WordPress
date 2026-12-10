import importlib.util
import unittest
from pathlib import Path
from unittest.mock import patch
from io import BytesIO
from urllib.error import HTTPError

p=Path(__file__).resolve().parents[1]/'tools/central_mu_targeted_http_smoke.py'
spec=importlib.util.spec_from_file_location('http_smoke',p)
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)

class FakeResponse:
    status=200
    url='https://example.test/'
    headers={'Content-Type':'text/html; charset=UTF-8'}
    def __enter__(self):return self
    def __exit__(self,*a):return False
    def read(self,n):return b'x'*600

class Tests(unittest.TestCase):
    def test_payment_only_expected_404(self):
        def fetch(req,timeout):
            if req.full_url.endswith(('/cart/','/checkout/')):
                raise HTTPError(req.full_url,404,'Not Found',{'Content-Type':'text/html'},BytesIO(b'x'*600))
            return FakeResponse()
        with patch.object(mod.urllib.request,'urlopen',side_effect=fetch):
            self.assertTrue(mod.run('https://example.test',commerce_mode='payment_only')['pass'])
            self.assertFalse(mod.run('https://example.test',commerce_mode='standard')['pass'])

if __name__=='__main__':unittest.main()
