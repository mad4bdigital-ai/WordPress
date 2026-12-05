import json
import subprocess
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from native_dependency_contract_gate import profile, classify, verify_review_tests, fixture_diagnostics

def extract(source):
    return json.loads(subprocess.check_output(
        ["php", str(ROOT/"architecture_source_tokens.php")],
        input=source.encode(), timeout=20))["evidence"]

def packet(source, path="wp-content/plugins/example/native.php"):
    return {"profiles": profile(path, "a"*40, extract(source))}

class DependencyGateTests(unittest.TestCase):
    def test_actor_and_native_mutation(self):
        p = packet("<?php function bind($id){ if(!current_user_can('edit_post',$id)) return; wp_set_object_terms($id,[1],'season'); }")
        r = classify({"profiles":[]}, p, {}, set())
        self.assertEqual(len(r), 1)
        self.assertIn("actor_context", r[0]["classes"])
        self.assertEqual(r[0]["state"], "new_dependency_review_required")
        self.assertFalse(r[0]["runtime_certified"])

    def test_translation_configuration_and_storage(self):
        p = packet("<?php function migrate($id,$key){ $s=get_option('icl_sitepress_settings'); $t=apply_filters('wpml_object_id',$id,'season'); update_post_meta($id,$key,$t); }")
        q = next(x for x in p["profiles"] if x["caller"] == "migrate")
        self.assertTrue({"translation","configuration","field_storage"} <= set(q["classes"]))
        self.assertTrue(any(d["resource"] is None for d in q["dependencies"] if d["class"]=="field_storage"))
        self.assertEqual(classify({"profiles":[]},p,{},set())[0]["state"],"new_dependency_review_required")

    def test_reads_and_comments_are_not_mutation_candidates(self):
        p = packet("<?php function read(){ /* current_user_can('edit_post',1); */ return get_option('x'); }")
        self.assertFalse(classify({"profiles":[]},p,{},set()))
        self.assertFalse(any("actor_context" in x["classes"] for x in p["profiles"]))

    def test_historical_scope_and_changed_callable(self):
        a = packet("<?php function f($id){ if(current_user_can('edit_post',$id)) update_post_meta($id,'x',1); }")
        b = packet("<?php function f($id){ if(current_user_can('edit_post',$id)) update_post_meta($id,'x',2); }")
        self.assertEqual(classify(a,a,{},set())[0]["state"],"historical_dependency_review")
        self.assertEqual(classify(a,b,{},set())[0]["state"],"new_dependency_review_required")

    def test_review_requires_existing_test_and_stays_non_authorizing(self):
        p = packet("<?php function f($id){ if(current_user_can('edit_post',$id)) update_post_meta($id,'x',1); }")
        a = {"profiles":[]}
        sig = classify(a,p,{},set())[0]["signature"]
        test = "tests/native.php"
        review = {sig:{"scope":"web_only","reason":"Admin request only; independent web denial test.", "tests":[test]}}
        self.assertEqual(classify(a,p,review,set())[0]["state"],"new_dependency_review_required")
        r = classify(a,p,review,{test})[0]
        self.assertEqual(r["state"],"declared_review_evidence")
        self.assertFalse(r["runtime_certified"])

    def test_test_source_not_admitted_as_runtime(self):
        p = packet("<?php function f($id){ if(current_user_can('edit_post',$id)) update_post_meta($id,'x',1); }",
                   "wp-content/plugins/example/tests/fixture.php")
        self.assertFalse(classify({"profiles":[]},p,{},set()))

    def test_diagnostics_preserve_failure_without_raw_secrets(self):
        d = fixture_diagnostics(b"secret-token", b"PHP Parse error: unexpected token", 255, 0.125)
        self.assertEqual(d["classification"], "SYNTAX_ERROR")
        self.assertEqual(d["duration_ms"], 125)
        self.assertEqual(d["stdout"]["bytes"], 12)
        self.assertNotIn("secret-token", json.dumps(d))
        self.assertEqual(fixture_diagnostics(None, b"partial", None, 1, "TIMEOUT")["classification"], "TIMEOUT")

    def test_declared_fixture_execution_is_required(self):
        from tempfile import TemporaryDirectory
        from types import SimpleNamespace
        with TemporaryDirectory() as temp:
            root = Path(temp)
            subprocess.check_call(["git","init","-q",str(root)])
            (root/"tests").mkdir()
            f=root/"tests"/"native.php"
            f.write_text("<?php exit(0);")
            subprocess.check_call(["git","-C",str(root),"add","."])
            subprocess.check_call(["git","-C",str(root),"-c","user.name=fixture","-c","user.email=fixture@example.invalid","commit","-qm","fixture"])
            head=subprocess.check_output(["git","-C",str(root),"rev-parse","HEAD"]).decode().strip()
            reviews={"example":{"tests":["tests/native.php"]}}
            def rows():
                return [{"signature":"example","state":"declared_review_evidence"}]
            r=rows()
            verify_review_tests(root,head,r,reviews,lambda *a,**k:SimpleNamespace(returncode=1))
            self.assertEqual(r[0]["state"],"review_fixture_failed")
            r=rows()
            verify_review_tests(root,head,r,reviews)
            self.assertEqual(r[0]["state"],"review_fixture_passed")
            f.write_text("<?php exit(1);")
            r=rows()
            verify_review_tests(root,head,r,reviews)
            self.assertEqual(r[0]["state"],"review_fixture_failed")

if __name__ == "__main__":
    unittest.main()
