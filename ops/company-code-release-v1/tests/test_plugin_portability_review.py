import json, subprocess, tempfile, unittest
from pathlib import Path
import sys
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from plugin_portability_review import inspect, CATALOG, ADDONS

class ReviewTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.repo=Path(self.tmp.name)
        self.git("init","-q")
        self.write(CATALOG,{"contract":"mad4b.company-release-components.v1","components":[
            {"id":"mad4b-review","files":["wp-content/plugins/legacy-module/main.php"],"capabilities":["view"]}]})
        self.write(ADDONS,{"contract":"mad4b.wordpress-addon-catalog.v1","addons":[],"pending_addon_candidates":[
            {"addon_id":"company-management","plugin_file":"company-manager/main.php","base_provider_plugin_file":"control-plane/main.php","active_catalog_member":False}]})
        for slug in ["legacy-module","unmapped-module","control-plane","company-manager","other-module"]:
            self.write("wp-content/plugins/"+slug+"/main.php","<?php\n/*\nPlugin Name: Example "+slug+"\nVersion: 1.2.3\nRequires Plugins: external-dependency, control-plane\n*/\n")
        for slug in ["legacy-module","other-module"]:
            self.write("wp-content/plugins/"+slug+"/mad4b-portability.json",
                 {"contract":"mad4b.plugin-portability-profile.v1","plugin":slug,"scope":"tenant-portable","features":["view"],"release_files":["main.php"],"sensitive_central_authority_not_included":True,"financial_or_customer_data_automatic_write":False})
        self.git("add",".")
        self.git("-c","user.name=Test","-c","user.email=test@example.invalid","commit","-qm","fixture")
        self.head=self.git("rev-parse","HEAD").strip()
    def git(self,*args):
        return subprocess.check_output(["git","-C",str(self.repo),*args],text=True)
    def write(self,path,obj):
        p=self.repo/path;p.parent.mkdir(parents=True,exist_ok=True)
        p.write_text(json.dumps(obj) if isinstance(obj,dict) else obj)
    def test_source_classification(self):
        d=inspect(self.repo,self.head)
        self.assertEqual(d["plugin_count"],6)
        self.assertEqual(d["profile_count"],2)
        self.assertEqual(d["counts"],{"ADDON_PAIR_REVIEW":1,"BASE_PROVIDER_REVIEW":1,
             "PORTABLE_COMPONENT_DECLARED":1,"PORTABLE_PROFILE_NO_RELEASE_COMPONENT":1,"PROFILE_REVIEW_REQUIRED":2})
        self.assertFalse(d["execution_authorized"])
        self.assertTrue(all(not r["execution_authorized"] for r in d["rows"]))
    def test_dependency_header_evidence(self):
        r=next(x for x in inspect(self.repo,self.head)["rows"] if x["plugin"]=="legacy-module")
        self.assertEqual(r["entrypoints"][0]["headers"]["Version"],"1.2.3")
        self.assertEqual(r["declared_dependencies"],[{"plugin":"control-plane","present_in_git":True},{"plugin":"external-dependency","present_in_git":False}])
    def test_worktree_not_source(self):
        before=inspect(self.repo,self.head)
        self.write("wp-content/plugins/legacy-module/main.php","<?php /* mutable */")
        self.assertEqual(inspect(self.repo,self.head),before)
    def test_short_commit_rejected(self):
        with self.assertRaisesRegex(ValueError,"EXACT_COMMIT_REQUIRED"):
            inspect(self.repo,self.head[:10])
    def test_profile_identity_mismatch(self):
        self.write("wp-content/plugins/legacy-module/mad4b-portability.json",
           {"contract":"mad4b.plugin-portability-profile.v1","plugin":"foreign","scope":"tenant-portable"})
        self.git("add",".");self.git("-c","user.name=Test","-c","user.email=test@example.invalid","commit","-qm","drift")
        r=next(x for x in inspect(self.repo,self.git("rev-parse","HEAD").strip())["rows"] if x["plugin"]=="legacy-module")
        self.assertEqual(r["review_state"],"PROFILE_INVALID")
        self.assertFalse(r["execution_authorized"])
