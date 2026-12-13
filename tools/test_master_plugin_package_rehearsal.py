import hashlib,io,unittest,zipfile
from master_plugin_package_rehearsal import rehearse

class Rehearsal(unittest.TestCase):
    def archive(self, members):
        b=io.BytesIO()
        with zipfile.ZipFile(b,'w') as z:
            for name,data in members:z.writestr(name,data)
        raw=b.getvalue()
        return raw,hashlib.sha256(raw).hexdigest()

    def run_fixture(self,members,**kw):
        raw,sha=self.archive(members)
        return rehearse(raw,'fixture-plugin',sha,lint=False,**kw)

    def test_exact_restore(self):
        r=self.run_fixture([('fixture-plugin/main.php',b'<?php'),('fixture-plugin/sub/a.txt',b'payload')])
        self.assertEqual(r['files_verified'],2)
        self.assertTrue(r['fixture_restore_verified'])
        self.assertFalse(r['wordpress_paths_touched'])
        self.assertFalse(r['live_install_verified'])

    def test_archive_digest(self):
        raw,_=self.archive([('fixture-plugin/main.php',b'<?php')])
        with self.assertRaisesRegex(ValueError,'ARCHIVE_DIGEST_MISMATCH'):
            rehearse(raw,'fixture-plugin','0'*64,lint=False)

    def test_unsafe_path(self):
        for name in ['fixture-plugin/../outside','/fixture-plugin/a','other-plugin/a','fixture-plugin/a\\b']:
            with self.subTest(name=name),self.assertRaisesRegex(ValueError,'UNSAFE_PACKAGE_MEMBER'):
                self.run_fixture([(name,b'payload')])

    def test_symlink(self):
        item=zipfile.ZipInfo('fixture-plugin/link')
        item.create_system=3;item.external_attr=0o120777<<16
        with self.assertRaisesRegex(ValueError,'UNSAFE_PACKAGE_MEMBER'):
            self.run_fixture([(item,b'/tmp/outside')])

    def test_rollback_on_error(self):
        with self.assertRaisesRegex(RuntimeError,'INJECTED_POST_REPLACE_FAILURE'):
            self.run_fixture([('fixture-plugin/main.php',b'<?php')],simulate_failure=True)

if __name__=='__main__':unittest.main()
