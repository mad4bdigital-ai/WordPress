#!/usr/bin/env python3
import tempfile
from pathlib import Path
import subprocess
import unittest
from ci_qualification_identity import observe as identity
from ci_dependency_observation import observe as dependencies
from ci_qualification_plan import plan

W=".github/workflows/a.yml"
V=".github/workflows/b.yml"

class Tests(unittest.TestCase):
    def setUp(self):
        t=tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        self.root=Path(t.name)
        self.git("init","-q")
        self.git("config","user.name","Fixture")
        self.git("config","user.email","fixture@example.invalid")
        self.write(W,"run: python3 tools/a.py\n")
        self.write(V,"run: python3 tools/b.py\n")
        self.write("tools/a.py","import helper\n")
        self.write("tools/helper.py","x=1\n")
        self.write("tools/b.py","x=2\n")
        self.a=self.commit()
    def git(self,*args):
        return subprocess.check_output(["git","-C",str(self.root),*args]).decode().strip()
    def write(self,p,s):
        path=self.root/p
        path.parent.mkdir(parents=True,exist_ok=True)
        path.write_text(s)
    def commit(self):
        self.git("add","-A")
        self.git("commit","-qm","fixture","--allow-empty")
        return self.git("rev-parse","HEAD")
    def reports(self):
        b=self.commit()
        return b,identity(self.root,self.a,b),dependencies(self.root,self.a,b)
    def evaluate(self):
        b,i,d=self.reports()
        p=plan(self.root,self.a,b,i,d)
        for k in ("reuse_authorized","skip_authorized","release_authorized","affects_release_authority"):
            self.assertIs(p[k],False)
        self.assertEqual(p["execution_skip_count"],0)
        self.assertTrue(all(r["execution_decision"]=="RUN_NORMALLY" for r in p["rows"]))
        return p
    def test_exact_tree_candidate(self):
        r=self.evaluate()
        self.assertEqual(r["source_match_candidates"],2)
    def test_transitive_change(self):
        self.write("tools/helper.py","x=3")
        r=self.evaluate()
        self.assertEqual(r["reason_counts"],{"OBSERVED_DEPENDENCY_CHANGED":1,"DEPENDENCY_CLOSURE_UNPROVEN":1})
    def test_unobserved_change(self):
        self.write("other.txt","new")
        r=self.evaluate()
        self.assertEqual(r["reason_counts"],{"DEPENDENCY_CLOSURE_UNPROVEN":2})
    def test_incomplete_graph(self):
        b,i,d=self.reports()
        d["rows"].pop()
        d["workflow_count"]=1
        with self.assertRaisesRegex(ValueError,"WORKFLOW_INVENTORY_INCOMPLETE"):
            plan(self.root,self.a,b,i,d)
    def test_duplicate_workflow(self):
        b,i,d=self.reports()
        d["rows"][1]=d["rows"][0]
        with self.assertRaisesRegex(ValueError,"WORKFLOW_INVALID_OR_DUPLICATE"):
            plan(self.root,self.a,b,i,d)
    def test_wrong_candidate(self):
        b,i,d=self.reports()
        d["candidate"]="f"*40
        with self.assertRaisesRegex(ValueError,"OBSERVATION_SOURCE_MISMATCH"):
            plan(self.root,self.a,b,i,d)
    def test_forged_authorization(self):
        b,i,d=self.reports()
        d["skip_authorized"]=True
        with self.assertRaisesRegex(ValueError,"UNEXPECTED_AUTHORIZATION"):
            plan(self.root,self.a,b,i,d)
    def test_scope_only(self):
        b,i,d=self.reports()
        i["scope_roots"]=["tools"]
        with self.assertRaisesRegex(ValueError,"FULL_TREE_OBSERVATION_REQUIRED"):
            plan(self.root,self.a,b,i,d)
    def test_deleted_workflow(self):
        (self.root/W).unlink()
        r=self.evaluate()
        self.assertEqual(r["reason_counts"]["OBSERVED_DEPENDENCY_CHANGED"],1)
    def test_new_workflow(self):
        self.write(".github/workflows/c.yml","run: echo test")
        self.assertEqual(self.evaluate()["workflow_count"],3)
    def test_identical_tree_drift(self):
        b,i,d=self.reports()
        d["rows"][0]["candidate_digest"]="f"*64
        with self.assertRaisesRegex(ValueError,"IDENTICAL_TREE_DEPENDENCY_DRIFT"):
            plan(self.root,self.a,b,i,d)

if __name__=="__main__":
    unittest.main(verbosity=2)
