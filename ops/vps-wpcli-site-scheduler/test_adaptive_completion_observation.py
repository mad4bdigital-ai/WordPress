import tempfile
import unittest
from pathlib import Path
from adaptive_completion_observation import capture, cgroup_path, parse_io


class CompletionTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.unit = 'sample.service'
        self.raw = '0::/background.slice/sample.service'
        self.group = self.root/'background.slice'/self.unit
        self.group.mkdir(parents=True)
        (self.group/'cpu.stat').write_text('usage_usec 12345\nuser_usec 123')
        (self.group/'memory.peak').write_text('1000')
        (self.group/'io.stat').write_text('8:0 rbytes=10 wbytes=20\n8:1 rbytes=30 wbytes=40')

    def read(self, **kw):
        args = dict(unit=self.unit, invocation='a'*32, boot='b'*32, raw_group=self.raw,
                    group_root=self.root, allowed=[self.unit], result='success')
        args.update(kw)
        return capture(**args)

    def test_reads_all_counters(self):
        d=self.read()
        self.assertEqual((d['cpu_usage_usec'],d['memory_peak_bytes'],d['io_total_bytes']),(12345,1000,100))
        self.assertIs(d['dispatch_authorized'],False)
        self.assertIs(d['cost_verified'],False)

    def test_missing_or_empty_is_unknown(self):
        (self.group/'memory.peak').unlink()
        (self.group/'io.stat').write_text('')
        d=self.read()
        self.assertIsNone(d['memory_peak_bytes'])
        self.assertIsNone(d['io_total_bytes'])

    def test_wrong_identity_rejected(self):
        for kw in ({'allowed':[]},{'invocation':'0'*32},{'boot':'invalid'},
                   {'raw_group':'0::/another.service'},{'raw_group':'0::/../sample.service'}):
            with self.assertRaises(ValueError):self.read(**kw)

    def test_failure_kept_as_evidence(self):
        self.assertEqual(self.read(result='exit-code')['service_result'],'exit-code')

    def test_io_invalid_device_or_counter(self):
        for raw in ('', 'bad rbytes=1 wbytes=2','8:0 rbytes=1',
                    '8:0 rbytes=1 wbytes=2\n8:0 rbytes=1 wbytes=2','8:0 rbytes=-1 wbytes=2'):
            self.assertIsNone(parse_io(raw))

    def test_multiple_cgroups_rejected(self):
        with self.assertRaises(ValueError):cgroup_path(self.raw+'\n'+self.raw,self.unit)


if __name__=='__main__':unittest.main()
