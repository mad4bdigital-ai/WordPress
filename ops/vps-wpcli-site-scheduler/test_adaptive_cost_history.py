import json
import unittest
from adaptive_completion_observation import PREFIX
from adaptive_cost_history import profiles


def row(invocation='a'*32, **kw):
    event={'contract':'mad4b.adaptive-completion-observation.v1','unit':'sample.service',
           'boot_id':'b'*32,'invocation_id':invocation,'observed_monotonic_ns':100,
           'service_result':'success','cpu_usage_usec':10,'memory_peak_bytes':20,
           'io_total_bytes':30,'cost_verified':False,'dispatch_authorized':False}
    event.update(kw)
    return {'MESSAGE':PREFIX+json.dumps(event),'_SYSTEMD_UNIT':'sample.service',
            '_UID':'0','_BOOT_ID':'b'*32,'_SYSTEMD_INVOCATION_ID':invocation}


class HistoryTests(unittest.TestCase):
    def read(self,rows):return profiles(rows,['sample.service'])
    def test_dedup_and_observed_maxima(self):
        a=row();b=row('c'*32,memory_peak_bytes=40)
        p=self.read([a,a,b])['profiles']['sample.service']
        self.assertEqual(p['unique_invocations'],2)
        self.assertEqual(p['complete_successful_samples'],2)
        self.assertEqual(p['observed_maximum_totals']['memory_peak_bytes'],40)
        self.assertIs(p['cost_verified'],False)
    def test_unknown_and_failed_samples_not_qualified(self):
        p=self.read([row(io_total_bytes=None),row('c'*32,service_result='exit-code')])['profiles']['sample.service']
        self.assertEqual(p['unique_invocations'],2)
        self.assertEqual(p['complete_successful_samples'],0)
        self.assertIsNone(p['observed_maximum_totals']['io_total_bytes'])
    def test_conflicting_invocation_excluded(self):
        r=self.read([row(),row(cpu_usage_usec=99)])
        self.assertEqual(r['conflicting_invocations'],1)
        self.assertEqual(r['profiles']['sample.service']['unique_invocations'],0)
    def test_journal_identity_required(self):
        for field in ('_UID','_SYSTEMD_UNIT','_BOOT_ID','_SYSTEMD_INVOCATION_ID'):
            a=row();a[field]='bad';self.assertEqual(self.read([a])['rejected_records'],1)
    def test_invalid_counter_rejected(self):
        self.assertEqual(self.read([row(cpu_usage_usec=True)])['rejected_records'],1)
    def test_no_history_is_unknown(self):
        r=self.read([]);self.assertFalse(r['dispatch_authorized'])
        self.assertIsNone(r['profiles']['sample.service']['observed_maximum_totals']['cpu_usage_usec'])


if __name__=='__main__':unittest.main()
