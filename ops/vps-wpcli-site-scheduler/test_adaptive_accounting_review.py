import unittest
from adaptive_accounting_review import review


def observation(**kw):
    row = {'load_state':'loaded', 'unit_type':'oneshot',
           'accounting_enabled':{'cpu':True,'memory':True,'io':False},
           'cpu_time_ns':20,'memory_peak_bytes':None,'io_total_bytes':None}
    row.update(kw)
    return {'contract':'mad4b.adaptive-resource-observation.v1',
            'observed_at':100,'dispatch_authorized':False,
            'optional_units':{'sample.service':row}}


class AccountingReviewTests(unittest.TestCase):
    def test_distinguish_config_from_available_counter(self):
        r = review(observation())
        self.assertEqual(r['configured'], {'cpu':1,'memory':1,'io':0})
        self.assertEqual(r['counters_available'], {'cpu':1,'memory':0,'io':0})
        self.assertEqual(r['unavailable_measurements'], {'sample.service':['memory']})
        self.assertEqual(r['candidate_dropins']['sample.service']['content'], '[Service]\nIOAccounting=yes\n')

    def test_no_configuration_change_if_enabled(self):
        r = review(observation(accounting_enabled={'cpu':True,'memory':True,'io':True}))
        self.assertEqual(r['candidate_dropins'],{})
        self.assertEqual(r['unavailable_measurements']['sample.service'],['memory','io'])

    def test_unknown_unit_or_accounting_never_proposed(self):
        for kw in ({'load_state':'not-found'}, {'unit_type':'simple'},
                   {'accounting_enabled':{'cpu':True,'memory':True,'io':None}}):
            r=review(observation(**kw));self.assertFalse(r['candidate_dropins'])
            self.assertIn('sample.service',r['unreviewable_units'])

    def test_no_authority(self):
        r=review(observation());self.assertIs(r['dispatch_authorized'],False)
        self.assertIs(r['configuration_applied'],False)

    def test_invalid_identity_rejected(self):
        d=observation();d['optional_units']['../unsafe.service']=d['optional_units'].pop('sample.service')
        with self.assertRaises(ValueError):review(d)

    def test_bad_contract_rejected(self):
        d=observation();d['dispatch_authorized']=True
        with self.assertRaises(ValueError):review(d)


if __name__=='__main__':unittest.main()
