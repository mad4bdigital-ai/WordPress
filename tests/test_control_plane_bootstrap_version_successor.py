"""Exact, non-authorizing regression for the reviewed bootstrap version successor."""
import hashlib
import re
import unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
SOURCE=ROOT/'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php'
PRIOR='acd6462bfbdd8c723e22160d5dd6e2618b5ba1c6'
CURRENT='e152070f7e08d8af6c2042c67c4ae4bdc458cb50'

def blob(data):
    return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()

def reconstruct(data):
    header=re.compile(rb'(?m)^ \* Version: (0\.4\.139)$')
    constant=re.compile(rb"(?m)^define\( 'MAD4B_SCP_VERSION', '(0\.4\.139)' \);$")
    for pattern in (header,constant):
        matches=list(pattern.finditer(data))
        if len(matches)!=1:
            raise ValueError('version declaration missing or ambiguous')
        start,end=matches[0].span(1)
        data=data[:start]+b'0.4.131'+data[end:]
    return data

class BootstrapVersionSuccessor(unittest.TestCase):
    def test_exact_reviewed_successor(self):
        data=SOURCE.read_bytes()
        self.assertEqual(blob(data),CURRENT)
        self.assertEqual(blob(reconstruct(data)),PRIOR)
    def test_unrelated_mutation_not_version_only(self):
        data=SOURCE.read_bytes()+b'\n// unreviewed addition\n'
        self.assertNotEqual(blob(reconstruct(data)),PRIOR)
    def test_missing_or_inconsistent_version_rejected(self):
        data=SOURCE.read_bytes().replace(b"define( 'MAD4B_SCP_VERSION', '0.4.139' );",b"define( 'MAD4B_SCP_VERSION', '0.4.138' );")
        with self.assertRaises(ValueError):
            reconstruct(data)
    def test_duplicate_version_rejected(self):
        with self.assertRaises(ValueError):
            reconstruct(SOURCE.read_bytes()+b'\n * Version: 0.4.139\n')

if __name__=='__main__':unittest.main()
