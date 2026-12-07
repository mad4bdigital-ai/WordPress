"""Exact, non-authorizing regression for the reviewed bootstrap version successor."""
import hashlib
import re
import subprocess
import unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
SOURCE=ROOT/'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php'
PRIOR='acd6462bfbdd8c723e22160d5dd6e2618b5ba1c6'
CURRENT='e152070f7e08d8af6c2042c67c4ae4bdc458cb50'

def blob(data):
    return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()

def version_fields(data):
    patterns=(re.compile(rb'(?m)^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)$'),
              re.compile(rb"(?m)^define\( 'MAD4B_SCP_VERSION', '([0-9]+\.[0-9]+\.[0-9]+)' \);$"))
    matches=[list(p.finditer(data)) for p in patterns]
    if any(len(m)!=1 for m in matches) or matches[0][0].group(1)!=matches[1][0].group(1):
        raise ValueError('version declaration missing, inconsistent or ambiguous')
    return [m[0] for m in matches]

def replace_version(data, target):
    matches=version_fields(data)
    for match in reversed(matches):
        start,end=match.span(1)
        data=data[:start]+target+data[end:]
    return data

def reviewed_current():
    return subprocess.check_output(['git','cat-file','blob',CURRENT],cwd=ROOT)

class BootstrapVersionSuccessor(unittest.TestCase):
    def test_exact_reviewed_successor(self):
        reviewed=reviewed_current()
        self.assertEqual(blob(reviewed),CURRENT)
        self.assertEqual(blob(replace_version(reviewed,b'0.4.131')),PRIOR)
        data=SOURCE.read_bytes()
        version=version_fields(data)[0].group(1)
        self.assertGreaterEqual(tuple(map(int,version.split(b'.'))),(0,4,139))
        self.assertEqual(replace_version(data,b'0.4.139'),reviewed)
    def test_current_0143_exact_version_only_successor(self):
        data=SOURCE.read_bytes()
        self.assertEqual(blob(data),'bec87ece8e8699317ed61a1f09622e4a488e35a5')
        self.assertEqual(version_fields(data)[0].group(1),b'0.4.143')
        self.assertEqual(blob(replace_version(data,b'0.4.142')),'3d0cb4b16510f182f539aa2eb44eef37b6aee9b3')
        self.assertEqual(replace_version(data,b'0.4.142'),subprocess.check_output(
            ['git','cat-file','blob','3d0cb4b16510f182f539aa2eb44eef37b6aee9b3'],cwd=ROOT))

    def test_unrelated_mutation_not_version_only(self):
        data=SOURCE.read_bytes()+b'\n// unreviewed addition\n'
        self.assertNotEqual(blob(replace_version(data,b'0.4.139')),CURRENT)
    def test_missing_or_inconsistent_version_rejected(self):
        data=SOURCE.read_bytes()
        match=version_fields(data)[1]
        start,end=match.span(1)
        with self.assertRaises(ValueError):
            replace_version(data[:start]+b'0.0.0'+data[end:],b'0.4.131')
    def test_duplicate_version_rejected(self):
        with self.assertRaises(ValueError):
            replace_version(SOURCE.read_bytes()+b'\n * Version: 0.4.139\n',b'0.4.131')

if __name__=='__main__':unittest.main()
