import unittest
from adaptive_resource_observation import number, unit_observations


def sample(**kw):
    d = dict(Id='sample.service', ActiveState='inactive', InvocationID='a'*32,
             CPUAccounting='yes', CPUUsageNSec='4000000000',
             MemoryAccounting='yes', MemoryPeak='4096',
             IOAccounting='yes', IOReadBytes='400', IOWriteBytes='600',
             ExecMainStartTimestampMonotonic='1000000',
             ExecMainExitTimestampMonotonic='3000000')
    d.update(kw)
    return '\n'.join(k+'='+v for k,v in d.items())


class AccountingTests(unittest.TestCase):
    def read(self, **kw):
        return unit_observations(sample(**kw), ['sample.service'])['sample.service']

    def test_invocation_average_not_qualified(self):
        d = self.read()
        self.assertEqual(d['cpu_average_cores'],2)
        self.assertEqual(d['io_average_bytes_per_sec'],500)
        self.assertEqual(d['memory_peak_bytes'],4096)
        self.assertIs(d['cost_verified'],False)

    def test_missing_accounting_is_unknown(self):
        d = self.read(IOAccounting='no', MemoryPeak='[not set]')
        self.assertIsNone(d['io_total_bytes'])
        self.assertIsNone(d['io_average_bytes_per_sec'])
        self.assertIsNone(d['memory_peak_bytes'])

    def test_running_or_unbound_invocation_not_complete(self):
        for kw in ({'ActiveState':'active'},{'InvocationID':'0'*32},
                   {'ExecMainStartTimestampMonotonic':'0'}):
            self.assertIsNone(self.read(**kw)['elapsed_seconds'])

    def test_invalid_counter(self):
        for value in ('[not set]', str(2**64-1), '-1', '', None):
            self.assertIsNone(number(value))

    def test_mismatched_or_duplicate_unit_rejected(self):
        for raw in (sample(Id='different.service'), sample()+'\n\n'+sample(), ''):
            with self.assertRaises(ValueError):
                unit_observations(raw,['sample.service'])


if __name__=='__main__':unittest.main()
