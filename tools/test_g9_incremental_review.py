import unittest
import subprocess
import tempfile
from pathlib import Path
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
        with patch.object(g,"history_candidates",return_value={"b"*40:"a"*40}),patch.object(g,"candidate_sizes",return_value={"b"*40:len(old)}),patch.object(g,"blob",return_value=(old,"b"*40)) as read:
            self.assertEqual(g.baseline(".","c"*40,"fixture",{"sha256":g.sha(old),"bytes":len(old)},{}),("a"*40,old))
            self.assertEqual(g.baseline(".","c"*40,"fixture",{"sha256":g.sha(old),"bytes":0},{}),(None,None))
            self.assertEqual(read.call_count,1)
        with patch.object(g,"history_candidates",return_value={"b"*40:"a"*40}),patch.object(g,"candidate_sizes",return_value={"b"*40:len(old)}),patch.object(g,"blob",return_value=(old,"d"*40)):
            self.assertEqual(g.baseline(".","c"*40,"fixture",{"sha256":g.sha(old),"bytes":len(old)},{}),(None,None))

    def test_real_merge_hidden_history_and_unreachable_object(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            def git(*args):
                return subprocess.check_output(["git","-C",tmp,*args],stderr=subprocess.DEVNULL).decode().strip()
            git("init","-b","main")
            git("config","user.email","fixture@example.invalid")
            git("config","user.name","Review Fixture")
            p=root/"fixture.php"
            initial=b"initial fixture content, longer than twenty bytes"
            hidden=b"archived branch-only content, longer than twenty bytes"
            unrelated=b"unreachable fixture content, longer than twenty bytes"
            p.write_bytes(initial);git("add","fixture.php");git("commit","-m","base")
            git("checkout","-b","side")
            p.write_bytes(hidden);git("commit","-am","archived side")
            expected=git("rev-parse","HEAD")
            git("checkout","main")
            git("merge","-s","ours","--no-ff","side","-m","merge without side content")
            head=git("rev-parse","HEAD")
            self.assertNotIn(expected,git("log","--format=%H",head,"--","fixture.php").splitlines())
            candidates=g.history_candidates(root,head,"fixture.php")
            self.assertIn(expected,candidates.values())
            found,data=g.baseline(root,head,"fixture.php",{"sha256":g.sha(hidden),"bytes":len(hidden)},{})
            self.assertEqual((found,data),(expected,hidden))
            git("checkout","-b","unreachable")
            p.write_bytes(unrelated);git("commit","-am","unreachable from selected head")
            self.assertEqual(g.baseline(root,head,"fixture.php",{"sha256":g.sha(unrelated),"bytes":len(unrelated)},{}),(None,None))

    def test_size_prefilter_and_unique_candidates(self):
        a,b,c="a"*40,"b"*40,"c"*40
        p="fixture.php"
        raw=(a+"\n\n:100644 100644 "+c+" "+b+" M\t"+p+"\n"+c+"\n\n:100644 100644 "+a+" "+b+" M\t"+p+"\n").encode()
        with patch.object(g,"git",return_value=raw):
            self.assertEqual(g.history_candidates(".","d"*40,p),{b:a})
        with patch.object(g,"history_candidates",return_value={b:a}),patch.object(g,"candidate_sizes",return_value={b:40}),patch.object(g,"blob") as read:
            self.assertEqual(g.baseline(".","d"*40,p,{"sha256":"e"*64,"bytes":50},{}),(None,None))
            read.assert_not_called()

    def test_shared_history_index_reuse(self):
        old=b"archived fixture content longer than twenty bytes"
        cache={}
        with patch.object(g,"history_candidates",return_value={"b"*40:"a"*40}) as history,patch.object(g,"candidate_sizes",return_value={"b"*40:len(old)}) as sizes,patch.object(g,"blob",return_value=(old,"b"*40)):
            for _ in range(2):
                self.assertEqual(g.baseline(".","c"*40,"fixture",{"sha256":g.sha(old),"bytes":len(old)},{},cache),("a"*40,old))
            history.assert_called_once()
            sizes.assert_called_once()

    def test_local_blob_metadata_shared_without_fetch(self):
        a,b,c="a"*40,"b"*40,"c"*40
        raw=(a+" blob 25\n"+b+" blob 40\n"+c+" commit 200\n").encode()
        cache={}
        with patch.object(g,"git",return_value=raw) as read:
            self.assertEqual(g.candidate_sizes(".",{a:"x",c:"y"},cache),{a:25})
            self.assertEqual(g.candidate_sizes(".",{b:"z"},cache),{b:40})
            read.assert_called_once_with(".","cat-file","--batch-all-objects","--unordered",
                "--batch-check=%(objectname) %(objecttype) %(objectsize)")

    def test_missing_objects_do_not_claim_complete_negative_lookup(self):
        with patch.object(g,"history_candidates",return_value={"b"*40:"a"*40}),patch.object(g,"candidate_sizes",return_value={}),patch.object(g,"blob") as read:
            with self.assertRaises(g.HistoricalObjectsUnavailable):
                g.baseline(".","c"*40,"fixture",{"sha256":"d"*64,"bytes":40},{})
            read.assert_not_called()

    def test_one_timed_out_file_retains_other_evidence(self):
        import json
        a=g.BASE+"/mad4b-site-control-plane.php"
        b=g.BASE+"/tests/example.php"
        old=b"archived fixture data longer than twenty bytes"
        new=b"current fixture data longer than twenty bytes"
        def record(path):return {"path":path,"bytes":len(old),"sha256":g.sha(old)}
        doc={"contract":"mad4b.competitive-g6-delivery.v1","authorizing":False,
             "code_paths":[record(a)],"test_paths":[record(b)],"spec_paths":[],"workflow_paths":[]}
        def read(repo,commit,path,cache):
            return (json.dumps(doc).encode(),"a"*40) if path.endswith("-delivery.json") else ((new if path==a else old),"b"*40)
        with patch.object(g,"git",side_effect=[b"commit",b""]),patch.object(g,"blob",side_effect=read),patch.object(g,"baseline",side_effect=subprocess.TimeoutExpired("git",15)):
            report=g.review(".","c"*40,family="g6")
        self.assertEqual(report["counts"],{"HISTORICAL_LOOKUP_INCOMPLETE":1,"EXACT_MATCH":1})
        self.assertTrue(report["independent_review_required"])
        self.assertFalse(report["release_certified"])
        self.assertFalse(report["original_gate_result_changed"])

    def test_family_review_shares_cache_and_never_reuses_gate_verdict(self):
        seen=[]
        def fixture(repo,commit,*,family,cache,history_cache):
            seen.append((cache,history_cache))
            if family=="g8":raise ValueError("fixture")
            return {"contract":family,"authorizing":False}
        with patch.object(g,"review",side_effect=fixture):
            r=g.family_review(".","a"*40)
        self.assertEqual(set(r["families"]),{"g6","g8","g9"})
        self.assertTrue(all(x[0] is seen[0][0] and x[1] is seen[0][1] for x in seen))
        self.assertEqual(r["families"]["g8"]["state"],"OBSERVATION_UNAVAILABLE")
        self.assertFalse(r["mandatory_gate_reuse_authorized"])
