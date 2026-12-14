import unittest
from unittest.mock import patch
import optional_wpcli_scheduler as s
class Priority(unittest.TestCase):
    def setUp(self):
        self.rows={'source':{'due':1950},'native_contract':{'due':2500,'retry_after':2050},'self_healing':{'due':1900}}
        self.data={}
    def request(self):
        with patch.object(s,'report_ns',return_value=100):s.request_native_priority(self.data,self.rows,2000)
    def order(self,order,now=2100,stamp=100):
        with patch.object(s,'report_ns',return_value=stamp):return s.native_priority_order(order,self.rows,self.data,now)
    def test_request_preserves_backoff(self):
        self.request()
        self.assertEqual(self.rows['native_contract']['due'],2000)
        self.assertEqual(self.rows['native_contract']['retry_after'],2050)
        self.assertEqual(self.data['native_priority_request']['expires'],2600)
    def test_eligible_first(self):
        self.request()
        self.assertEqual(self.order(['self_healing','native_contract','source']),(['native_contract','self_healing','source'],True))
    def test_no_retry_override(self):
        self.request()
        self.assertEqual(self.order(['source']),(['source'],False))
    def test_starved(self):
        self.request();self.rows['source']['due']=100
        self.assertEqual(self.order(['source','native_contract']),(['source','native_contract'],False))
    def test_success_clears(self):
        self.request();self.assertEqual(self.order(['source','native_contract'],stamp=101),(['source','native_contract'],False))
        self.assertNotIn('native_priority_request',self.data)
    def test_expiry(self):
        self.request();self.assertFalse(self.order(['source','native_contract'],now=2600)[1])
        self.assertNotIn('native_priority_request',self.data)
    def test_repeat_does_not_extend(self):
        self.request()
        with patch.object(s,'report_ns',return_value=100):s.request_native_priority(self.data,self.rows,2200)
        self.assertEqual(self.data['native_priority_request']['expires'],2600)
if __name__=='__main__':unittest.main()
