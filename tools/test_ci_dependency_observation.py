#!/usr/bin/env python3
import tempfile
from pathlib import Path
import subprocess
import unittest
from ci_dependency_observation import observe

W = ".github/workflows/a.yml"
V = ".github/workflows/b.yml"

class DependencyTests(unittest.TestCase):
    def setUp(self):
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        self.root = Path(t.name)
        self.git("init","-q")
        self.git("config","user.name","fixture")
        self.git("config","user.email","fixture@example.invalid")
        self.write(W, "run: python3 tools/main.py\n")
        self.write(V, "run: php plugin/main.php\n")
        self.write("tools/main.py","import helper\n")
        self.write("tools/helper.py","from leaf import value\n")
        self.write("tools/leaf.py","value = 1\n")
        self.write("plugin/main.php","<?php require __DIR__ . '/dep.php';")
        self.write("plugin/dep.php","<?php return 1;")
        self.prior=self.commit()
    def git(self,*args):
        return subprocess.check_output(["git","-C",str(self.root),*args]).decode().strip()
    def write(self,p,s):
        target=self.root/p
        target.parent.mkdir(parents=True,exist_ok=True)
        target.write_text(s)
    def commit(self):
        self.git("add","-A")
        self.git("commit","-q","--allow-empty","-m","fixture")
        return self.git("rev-parse","HEAD")
    def report(self):
        r=observe(self.root,self.prior,self.commit())
        self.assertFalse(r["skip_authorized"])
        self.assertFalse(r["dependency_closure_verified"])
        return {x["workflow"]:x for x in r["rows"]}
    def test_transitive_python(self):
        self.write("tools/leaf.py","value = 2")
        r=self.report()
        self.assertEqual(r[W]["changed_observed_inputs"],["tools/leaf.py"])
        self.assertEqual(r[V]["state"],"NO_OBSERVED_CHANGE_CLOSURE_UNPROVEN")
    def test_php_include(self):
        self.write("plugin/dep.php","<?php return 2;")
        self.assertEqual(self.report()[V]["changed_observed_inputs"],["plugin/dep.php"])
    def test_removed_input(self):
        (self.root/"tools/leaf.py").unlink()
        self.assertIn("tools/leaf.py",self.report()[W]["removed_inputs"])
    def test_new_input(self):
        self.write("tools/main.py","import added")
        self.write("tools/added.py","x=1")
        self.assertIn("tools/added.py",self.report()[W]["added_inputs"])
    def test_workflow_deleted(self):
        (self.root/W).unlink()
        self.assertIn("WORKFLOW_ABSENT",self.report()[W]["warnings"])
    def test_new_workflow(self):
        p=".github/workflows/c.yml"
        self.write(p,"run: python3 tools/leaf.py")
        self.assertEqual(self.report()[p]["state"],"OBSERVED_INPUT_CHANGE")
    def test_cycle(self):
        self.write("tools/leaf.py","import main")
        self.assertEqual(self.report()[W]["candidate_input_count"],4)
    def test_directory_growth(self):
        self.write(W,"run: ls tools")
        # Literal directory with slash is observed, not bare shell words.
        self.write(W,"run: ls ./tools/\n")
        self.write("tools/new.py","x=1")
        self.assertIn("tools/new.py",self.report()[W]["added_inputs"])
    def test_unchanged_blob_reused_new_dependency_discovered(self):
        self.write("tools/main.py","import helper\nimport optional\n")
        prior=self.commit()
        self.write("tools/optional.py","x=2\n")
        candidate=self.commit()
        r=observe(self.root,prior,candidate)
        row=next(x for x in r["rows"] if x["workflow"]==W)
        self.assertIn("tools/optional.py",row["added_inputs"])
        self.assertGreater(r["lexical_blob_reuses"],0)
    def test_shared_blob_resolved_in_separate_directories(self):
        self.write(W,"run: php plugin/main.php; php other/main.php")
        self.write("other/main.php","<?php require __DIR__ . '/dep.php';")
        self.write("other/dep.php","<?php return 2;")
        prior=self.commit()
        self.write("other/dep.php","<?php return 3;")
        r=observe(self.root,prior,self.commit())
        row=next(x for x in r["rows"] if x["workflow"]==W)
        self.assertEqual(row["changed_observed_inputs"],["other/dep.php"])
        self.assertGreater(r["lexical_blob_reuses"],0)
    def test_no_change_not_skip(self):
        r=self.report()
        self.assertEqual(r[W]["state"],"NO_OBSERVED_CHANGE_CLOSURE_UNPROVEN")
        self.assertFalse(r[W]["skip_authorized"])

if __name__=="__main__":
    unittest.main(verbosity=2)
