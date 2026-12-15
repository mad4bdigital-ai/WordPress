import unittest
from adaptive_hook_review import review, NAME


def raw(**kw):
    d=dict(Id='sample.service',LoadState='loaded',Type='oneshot',User='root',
           DynamicUser='no',StandardOutput='journal',NeedDaemonReload='no',IOAccounting='no',
           FragmentPath='/etc/systemd/system/sample.service',
           DropInPaths='/etc/systemd/system/sample.service.d/98-completion.conf')
    d.update(kw)
    return '\n'.join(k+'='+v for k,v in d.items())


class HookReviewTests(unittest.TestCase):
    def read(self,**kw):return review(raw(**kw),['sample.service'],lambda _: 'a'*64)
    def test_additive_only_and_exact_preimages(self):
        r=self.read();c=r['candidates']['sample.service']
        self.assertEqual(len(c['unit_files_sha256']),2)
        self.assertIn('IOAccounting=yes',c['content'])
        self.assertIn('ExecStopPost=-/usr/bin/python3',c['content'])
        self.assertNotIn('ExecStopPost=\n',c['content'])
        self.assertNotIn('ExecStart=',c['content'])
        self.assertFalse(r['configuration_applied']);self.assertFalse(r['dispatch_authorized'])
    def test_existing_io_preserved(self):
        self.assertNotIn('IOAccounting=',self.read(IOAccounting='yes')['candidates']['sample.service']['content'])
    def test_unsafe_or_drifted_config_deferred(self):
        for kw in ({'User':'other'},{'NeedDaemonReload':'yes'},{'StandardOutput':'null'},
                   {'DropInPaths':'/etc/systemd/system/sample.service.d/'+NAME},
                   {'FragmentPath':''},{'DynamicUser':'yes'}):
            self.assertFalse(self.read(**kw)['candidates'])
    def test_missing_or_duplicate_identity(self):
        for value in ('',raw()+'\n\n'+raw(),raw(Id='other.service')):
            with self.assertRaises(ValueError):review(value,['sample.service'],lambda _: 'a'*64)
    def test_unreadable_preimage_defers(self):
        def fail(_):raise OSError('missing')
        self.assertFalse(review(raw(),['sample.service'],fail)['candidates'])


if __name__=='__main__':unittest.main()
