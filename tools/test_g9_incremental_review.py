import unittest
from unittest.mock import patch
import g9_incremental_review as g

class ReviewTests(unittest.TestCase):
    def test_exact_additive_pair_only(self):
        p=g.BASE+"/tests/fixture.php"
        a=b"old\nnext\n"
        b=b'old\n          php -l "$PLUGIN/tests/fixture.php"\n          php "$PLUGIN/tests/fixture.php"\nnext\n'
        self.assertEqual(g.workflow_delta(a,b,{p}),("ADDITIVE_TEST_COMMANDS_REVIEW_REQUIRED",[p]))
        for modified in (b.replace(b"old",b"removed"),b.replace(b"php -l",b"echo"),b.replace(b"fixture.php",b"other.php")):
            self.assertEqual(g.workflow_delta(a,modified,{p})[0],"WORKFLOW_CONTROL_REVIEW_REQUIRED")
    def test_baseline_exact_sha_and_size(self):
        old=b"original fixture bytes"
        with patch.object(g,"git",return_value=b"a"*40+b"\n"),patch.object(g,"blob",return_value=(old,"b"*40)):
            self.assertEqual(g.baseline(".","c"*40,"fixture",{"sha256":g.sha(old),"bytes":len(old)},{}),("a"*40,old))
            self.assertEqual(g.baseline(".","c"*40,"fixture",{"sha256":g.sha(old),"bytes":0},{}),(None,None))

    def test_family_review_shares_cache_and_never_reuses_gate_verdict(self):
        seen=[]
        def fixture(repo,commit,*,family,cache):
            seen.append(cache)
            if family=="g8":raise ValueError("fixture")
            return {"contract":family,"authorizing":False}
        with patch.object(g,"review",side_effect=fixture):
            r=g.family_review(".","a"*40)
        self.assertEqual(set(r["families"]),{"g6","g8","g9"})
        self.assertTrue(all(x is seen[0] for x in seen))
        self.assertEqual(r["families"]["g8"]["state"],"OBSERVATION_UNAVAILABLE")
        self.assertFalse(r["mandatory_gate_reuse_authorized"])
