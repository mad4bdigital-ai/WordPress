import json, unittest
from unittest.mock import patch
from types import SimpleNamespace
import optional_wpcli_scheduler as s
class Child(unittest.TestCase):
    def check(self,code,state,selected,ages):
        d={'contract':'mad4b.reconcile-child-evidence-refresh.v1','state':state,
           'selected':selected,'jobs_created':0,'writes_to_tenant':False,
           'source_proof_ages_seconds':ages}
        with patch.object(s.subprocess,'run',return_value=SimpleNamespace(returncode=code,stdout=json.dumps(d))):
            return s.child_refresh_needed()
    def test_fresh(self):
        self.assertIs(self.check(1,'ALL_CHILDREN_RECENT',None,dict(semantic=1,readiness=2,lifecycle=3)),False)
    def test_not_fresh(self):
        self.assertIs(self.check(0,'REFRESH_NEEDED','semantic',dict(semantic=600,readiness=1,lifecycle=2)),True)
    def test_invalid_noop(self):
        self.assertIsNone(self.check(1,'ALL_CHILDREN_RECENT',None,dict(semantic=600,readiness=1,lifecycle=2)))
    def test_failed_probe(self):
        self.assertIsNone(self.check(2,'FAIL_CLOSED',None,{}))
    def test_registered(self):
        self.assertEqual(s.PERIODS['child_evidence'],197)
        self.assertEqual(s.TASKS['child_evidence'][0],'mad4b-company-child-evidence-refresh.service')
if __name__=='__main__':unittest.main()
