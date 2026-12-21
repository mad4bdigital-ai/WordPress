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
        # The reviewed historical transition is exact; later functional
        # bootstrap changes must not be mistaken for a version-only release.
        self.assertEqual(version_fields(reviewed)[0].group(1),b'0.4.139')
    def test_unified_closure_numeric_release_identity(self):
        data=SOURCE.read_bytes()
        version=version_fields(data)[0].group(1)
        self.assertGreaterEqual(tuple(map(int,version.split(b'.'))),(0,4,143))
        # Preserve the exact historical 0.4.142 source identity separately.
        # Later functionality cannot be asserted to be version-only.
        historical=subprocess.check_output(['git','cat-file','blob',
            '3d0cb4b16510f182f539aa2eb44eef37b6aee9b3'],cwd=ROOT)
        self.assertEqual(blob(historical),'3d0cb4b16510f182f539aa2eb44eef37b6aee9b3')
        self.assertEqual(version_fields(historical)[0].group(1),b'0.4.142')
        self.assertEqual(len(version_fields(data)),2)
        self.assertIn(b'release='+version+b'\n',
                      (SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
        self.assertIn(b'Current plugin version: **'+version+b'**.',
                      (SOURCE.parent/'README.md').read_bytes())
        cache=ROOT/'wp-content/plugins/mad4b-cache-lifecycle'
        header=re.search(rb'(?m)^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)$',
                         (cache/'mad4b-cache-lifecycle.php').read_bytes())
        runtime=re.search(rb"const VERSION='([0-9]+\.[0-9]+\.[0-9]+)';",
                          (cache/'includes/runtime.php').read_bytes())
        self.assertIsNotNone(header)
        self.assertIsNotNone(runtime)
        self.assertEqual(header.group(1),runtime.group(1))
        self.assertGreaterEqual(tuple(map(int,header.group(1).split(b'.'))),(1,0,18))
    def test_release_150_preserves_reviewed_149_bootstrap(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, replace_version, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','46ff26a23c9b11ee1506ab792bda91d25f41c7d8'],cwd=ROOT)
        current=SOURCE.read_bytes()
        self.assertEqual(git_blob(prior),'46ff26a23c9b11ee1506ab792bda91d25f41c7d8')
        candidate=replace_version(prior,b'0.4.150')
        self.assertEqual(git_blob(candidate),'fe8d678abcd0a0de7b76e88f7e180e20c3611155')
        self.assertTrue(version_only_forward(prior,candidate))
        # The exact historical successor is preserved; a later executable
        # change is not implicitly certified by this test.
        if version_fields(current)[0].group(1)==b'0.4.150':
            self.assertEqual(current,candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// extra'))
        self.assertFalse(version_only_forward(prior,prior))

    def test_release_153_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','64c5bfe746a27388f74117bbca56edc83ffe37fe'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.153')
        self.assertEqual(git_blob(candidate),'14899e9dee3adf84924f7c309e535da9933034f4')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.153':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// unrelated'))

    def test_release_154_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior_sha = '14899e9dee3adf84924f7c309e535da9933034f4'
        prior = subprocess.check_output(['git', 'cat-file', 'blob', prior_sha], cwd=ROOT)
        self.assertEqual(git_blob(prior), prior_sha)
        candidate = replace_version(prior, b'0.4.154')
        self.assertEqual(git_blob(candidate), 'f69036e953a5a18be854fd4aaf2a88d1e72b1585')
        self.assertTrue(version_only_forward(prior, candidate))
        current = SOURCE.read_bytes()
        if version_fields(current)[0].group(1) == b'0.4.154':
            self.assertEqual(current, candidate)
        self.assertFalse(version_only_forward(prior, candidate + b'// executable drift'))
        self.assertFalse(version_only_forward(candidate, prior))
        self.assertFalse(version_only_forward(prior, replace_version(prior, b'0.4.153')))

    def test_release_155_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','f69036e953a5a18be854fd4aaf2a88d1e72b1585'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.155')
        self.assertEqual(git_blob(candidate),'3b88cce31e8247008af5a000d4bd7616ecc5c628')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.155':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_156_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','3b88cce31e8247008af5a000d4bd7616ecc5c628'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.156')
        self.assertEqual(git_blob(candidate),'27e28d13d28320278f309aac1a7a6515a8f9d416')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.156':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_157_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','27e28d13d28320278f309aac1a7a6515a8f9d416'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.157')
        self.assertEqual(git_blob(candidate),'6fb47327b4faa705ba97892d605da035c658a731')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.157':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_158_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','6fb47327b4faa705ba97892d605da035c658a731'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.158')
        self.assertEqual(git_blob(candidate),'2e47b1f837eac37302a7524eff8d853d04675ce2')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.158':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_159_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','2e47b1f837eac37302a7524eff8d853d04675ce2'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.159')
        self.assertEqual(git_blob(candidate),'d2f39b00030200aad4eaa063e9443962165f3328')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.159':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_160_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','d2f39b00030200aad4eaa063e9443962165f3328'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.160')
        self.assertEqual(git_blob(candidate),'f356cfdf79e5d07fd80022e0a3e49451fdb0c548')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.160':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_161_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','f356cfdf79e5d07fd80022e0a3e49451fdb0c548'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.161')
        self.assertEqual(git_blob(candidate),'4a8d431982012704c7ba5464de225422cffa043e')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.161':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_162_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','4a8d431982012704c7ba5464de225422cffa043e'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.162')
        self.assertEqual(git_blob(candidate),'8e20d2037810c8aa346f79911eaddeb24a7d62d6')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.162':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_163_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','8e20d2037810c8aa346f79911eaddeb24a7d62d6'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.163')
        self.assertEqual(git_blob(candidate),'35f6fbadf8ebce528372fe63a7b53382e4497fc3')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.163':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_164_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','35f6fbadf8ebce528372fe63a7b53382e4497fc3'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.164')
        self.assertEqual(git_blob(candidate),'cb642f2cf670dff6027c00b2b235e3cd68b85825')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.164':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_165_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','cb642f2cf670dff6027c00b2b235e3cd68b85825'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.165')
        self.assertEqual(git_blob(candidate),'2de55f412c7b482ec1b704394fb56f6f0973233d')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.165':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_166_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','2de55f412c7b482ec1b704394fb56f6f0973233d'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.166')
        self.assertEqual(git_blob(candidate),'d0f28a4ddb69be9a08ea07a6073af10523da69f5')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.166':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_167_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','d0f28a4ddb69be9a08ea07a6073af10523da69f5'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.167')
        self.assertEqual(git_blob(candidate),'9c1242475ae98558f00e3e809afb3563a9fbe948')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.167':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_168_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','9c1242475ae98558f00e3e809afb3563a9fbe948'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.168')
        self.assertEqual(git_blob(candidate),'057683fb4dbbbb058bdc5f8935d1f529b575a129')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.168':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_169_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','057683fb4dbbbb058bdc5f8935d1f529b575a129'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.169')
        self.assertEqual(git_blob(candidate),'da0a28627384c8f8cca42ab42ee29bc409abaed3')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.169':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_170_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','da0a28627384c8f8cca42ab42ee29bc409abaed3'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.170')
        self.assertEqual(git_blob(candidate),'905e233e587bf3fdad85c203d807e0bc8453b28b')
        self.assertTrue(version_only_forward(prior,candidate))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.170':
            self.assertEqual(SOURCE.read_bytes(),candidate)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_171_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','905e233e587bf3fdad85c203d807e0bc8453b28b'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.171')
        self.assertEqual(git_blob(candidate),'cdbff2d9e58cee9a22b165f6ae1a293099a3323d')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.170'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.171':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.171\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.171**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        self.assertFalse(version_only_forward(prior,candidate.replace(b'Version: 0.4.171',b'Version: 0.4.172')))

    def test_release_172_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','cdbff2d9e58cee9a22b165f6ae1a293099a3323d'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.172')
        self.assertEqual(git_blob(candidate),'0086305638eea7146ed3b1c6d2fd06ea5a99d612')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.171'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.172':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.172\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.172**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        self.assertFalse(version_only_forward(prior,candidate.replace(b'Version: 0.4.172',b'Version: 0.4.173')))

    def test_release_173_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','0086305638eea7146ed3b1c6d2fd06ea5a99d612'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.173')
        self.assertEqual(git_blob(candidate),'8cbbebee5eb0ad877966be7dd1e0d1622362406e')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.172'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.173':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.173\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.173**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        self.assertFalse(version_only_forward(prior,candidate.replace(b'Version: 0.4.173',b'Version: 0.4.174')))

    def test_release_174_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','8cbbebee5eb0ad877966be7dd1e0d1622362406e'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.174')
        self.assertEqual(git_blob(candidate),'61150376da6e98f346d5041be2643e03f7070861')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.173'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.174':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.174\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.174**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        self.assertFalse(version_only_forward(prior,candidate.replace(b'Version: 0.4.174',b'Version: 0.4.175')))

    def test_release_175_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','61150376da6e98f346d5041be2643e03f7070861'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.175')
        self.assertEqual(git_blob(candidate),'515c5ec3594d300dee8fde8195b269e4d4f81fa3')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.174'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.175':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.175\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.175**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        self.assertFalse(version_only_forward(prior,candidate.replace(b'Version: 0.4.175',b'Version: 0.4.176')))

    def test_release_177_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','e6707078b8e90ae222eb9526e062d2864029b056'],cwd=ROOT)
        self.assertEqual(git_blob(prior),'e6707078b8e90ae222eb9526e062d2864029b056')
        candidate=replace_version(prior,b'0.4.177')
        self.assertEqual(git_blob(candidate),'815cedf3429a627c9ed0b954b1cf1b5a7103c6c0')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.176'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.177':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.177\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.177**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_178_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','815cedf3429a627c9ed0b954b1cf1b5a7103c6c0'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.178')
        self.assertEqual(git_blob(prior),'815cedf3429a627c9ed0b954b1cf1b5a7103c6c0')
        self.assertEqual(git_blob(candidate),'b06e285715a418cb5e2e628ec9f1b4c69b94b9d5')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.177'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.178':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.178\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.178**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_179_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','b06e285715a418cb5e2e628ec9f1b4c69b94b9d5'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.179')
        self.assertEqual(git_blob(prior),'b06e285715a418cb5e2e628ec9f1b4c69b94b9d5')
        self.assertEqual(git_blob(candidate),'2546f1f31af77c564923fc5090c1f7d760d46645')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.178'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.179':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.179\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.179**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_180_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','2546f1f31af77c564923fc5090c1f7d760d46645'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.180')
        self.assertEqual(git_blob(candidate),'ad61e4aba9ae5aea09edaa39aaf7aad330f2aca7')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.179'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.180':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.180\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.180**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_181_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','ad61e4aba9ae5aea09edaa39aaf7aad330f2aca7'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.181')
        self.assertEqual(git_blob(candidate),'1c007193cfa31faab2e52e1734158dcf82d88851')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.180'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.181':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.181\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.181**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_182_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','1c007193cfa31faab2e52e1734158dcf82d88851'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.182')
        self.assertEqual(git_blob(candidate),'0fcbae6f90196925b18b241de087c68c288b7561')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.181'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.182':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.182\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.182**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_183_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','0fcbae6f90196925b18b241de087c68c288b7561'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.183')
        self.assertEqual(git_blob(candidate),'2933d94e5ad08e7ce3607e4528dbe8d5b82da4d5')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.182'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.183':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.183\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.183**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_185_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','ff0e0886cfca0880a4be74058b414fb6ac265a00'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.185')
        self.assertEqual(git_blob(candidate),'3d8c4bd2d6b01c67e946d1a50904a696dd0e1283')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.184'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.185':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.185\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.185**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_186_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward, git_blob
        prior=subprocess.check_output(['git','cat-file','blob','3d8c4bd2d6b01c67e946d1a50904a696dd0e1283'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.186')
        self.assertEqual(git_blob(candidate),'56d6d7f19c26b7045beb51bbf1d653f3dab2daee')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.185'),prior)
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.186':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.186\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.186**.',(SOURCE.parent/'README.md').read_bytes())
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))

    def test_release_187_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward
        prior=subprocess.check_output(['git','cat-file','blob','56d6d7f19c26b7045beb51bbf1d653f3dab2daee'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.187')
        self.assertEqual(blob(candidate),'4475a8eb055a111a29dfcc5a76908efd9d1ed401')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.186'),prior)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.187':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.187\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.187**.',(SOURCE.parent/'README.md').read_bytes())

    def test_release_188_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward
        prior=subprocess.check_output(['git','cat-file','blob','4475a8eb055a111a29dfcc5a76908efd9d1ed401'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.188')
        self.assertEqual(blob(candidate),'f29c3311795210172d6ef8461f643f42b6244509')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.187'),prior)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.188':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.188\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.188**.',(SOURCE.parent/'README.md').read_bytes())

    def test_release_189_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward
        prior=subprocess.check_output(['git','cat-file','blob','f29c3311795210172d6ef8461f643f42b6244509'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.189')
        self.assertEqual(blob(candidate),'a571753bd6fef0b10f019a5a6644e913126912ac')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.188'),prior)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.189':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.189\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.189**.',(SOURCE.parent/'README.md').read_bytes())

    def test_release_190_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward
        prior=subprocess.check_output(['git','cat-file','blob','a571753bd6fef0b10f019a5a6644e913126912ac'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.190')
        self.assertEqual(blob(candidate),'b903083bb24f580ff7043ce4eccb90848c4af6d5')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.189'),prior)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.190':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.190\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.190**.',(SOURCE.parent/'README.md').read_bytes())

    def test_release_191_reviewed_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward
        prior=subprocess.check_output(['git','cat-file','blob','b903083bb24f580ff7043ce4eccb90848c4af6d5'],cwd=ROOT)
        candidate=replace_version(prior,b'0.4.191')
        self.assertEqual(blob(candidate),'77e53fb3a6dd873272cc7d8f225e818ed9aabacc')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.190'),prior)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.191':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.191\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.191**.',(SOURCE.parent/'README.md').read_bytes())
            self.assertEqual(blob((SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes()),'5bc855894d10dc1ad435b3916ad2abce26ee9b17')
            self.assertEqual(blob((SOURCE.parent/'README.md').read_bytes()),'eca292174c25923bf78eb6efa5852dd72b3d619f')

    def test_release_196_numeric_successor(self):
        import sys
        sys.path.insert(0, str(ROOT/'tools'))
        from reviewed_version_equivalence import version_only_forward
        prior_sha='5e5c0cefb73f9ceb2e1c0ab4feb087b9cfd0997b'
        prior=subprocess.check_output(['git','cat-file','blob',prior_sha],cwd=ROOT)
        self.assertEqual(blob(prior),prior_sha)
        candidate=replace_version(prior,b'0.4.196')
        self.assertEqual(blob(candidate),'089754f0597d20d24207cb46d5808d7e6e176111')
        self.assertTrue(version_only_forward(prior,candidate))
        self.assertEqual(replace_version(candidate,b'0.4.195'),prior)
        self.assertFalse(version_only_forward(prior,candidate+b'// executable drift'))
        self.assertFalse(version_only_forward(candidate,prior))
        if version_fields(SOURCE.read_bytes())[0].group(1)==b'0.4.196':
            self.assertEqual(SOURCE.read_bytes(),candidate)
            self.assertIn(b'release=0.4.196\n',(SOURCE.parent/'MAD4B-RUNTIME-BUILD.txt').read_bytes())
            self.assertIn(b'Current plugin version: **0.4.196**.',(SOURCE.parent/'README.md').read_bytes())

    def test_unrelated_mutation_not_version_only(self):
        data=SOURCE.read_bytes()+b'\n// unreviewed addition\n'
        self.assertNotEqual(blob(replace_version(data,b'0.4.139')),CURRENT)
        self.assertNotEqual(replace_version(data,b'0.4.139'),reviewed_current())
    def test_missing_or_inconsistent_version_rejected(self):
        data=SOURCE.read_bytes()
        match=version_fields(data)[1]
        start,end=match.span(1)
        with self.assertRaises(ValueError):
            replace_version(data[:start]+b'0.0.0'+data[end:],b'0.4.131')
    def test_duplicate_version_rejected(self):
        with self.assertRaises(ValueError):
            replace_version(SOURCE.read_bytes()+b'\n * Version: 0.4.139\n',b'0.4.131')

    def test_release_markers_match_bootstrap(self):
        version = version_fields(SOURCE.read_bytes())[1].group(1)
        self.assertIn(b'release=' + version, (SOURCE.parent / 'MAD4B-RUNTIME-BUILD.txt').read_bytes().splitlines())
        self.assertIn(b'Current plugin version: **' + version + b'**.', (SOURCE.parent / 'README.md').read_bytes().splitlines())

if __name__=='__main__':unittest.main()
