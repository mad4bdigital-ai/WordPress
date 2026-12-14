import unittest
from unittest.mock import patch
import optional_wpcli_scheduler as s
class Coalesce(unittest.TestCase):
    def setUp(self):
        self.order=['source','self_healing','faore']
        self.rows={k:{'due':1900} for k in self.order}
    def choose(self,observed,prior=None):
        with patch.object(s,'shared_observation_epoch',return_value=observed),patch.object(s,'report_ns',return_value=prior):
            return s.prefer_shared_observation(self.order,self.rows,2000)
    def test_fresh_due(self):
        self.assertEqual(self.choose(1950),(['self_healing','source','faore'],True))
    def test_expiring(self):
        self.assertEqual(self.choose(1840),(self.order,False))
    def test_old_generation(self):
        self.assertEqual(self.choose(1950,1960*10**9),(self.order,False))
    def test_starved_not_displaced(self):
        self.rows['source']['due']=100
        self.assertEqual(self.choose(1950),(self.order,False))
    def test_not_eligible(self):
        self.order=['source','faore']
        self.assertEqual(self.choose(1950),(self.order,False))
    def test_no_context(self):
        self.assertEqual(self.choose(None),(self.order,False))
if __name__=='__main__':unittest.main()
